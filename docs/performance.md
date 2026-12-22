# Rapport de performance

Mesures faites le 22 décembre 2026 avec le simulateur du projet, `php artisan load:exam`.

> **L'essai de recette n'a pas été mené jusqu'au bout.** Les 8 000 candidats ont bien composé en même temps, mais pendant 11 minutes sur les 60 demandées.

| Exigence du cahier des charges                             | Résultat                                                                                | État            |
| ---------------------------------------------------------- | --------------------------------------------------------------------------------------- | --------------- |
| 8 000 candidats pendant 60 minutes, sans perte             | 8 000 en même temps pendant 11 minutes, essai arrêté avant la vérification des réponses | Partiel         |
| Aucune réponse perdue                                      | 0 perdue sur 60 000, avec 1 500 candidats                                               | Vérifié à 1 500 |
| Écrire une réponse en moins de 200 ms (95e centile)        | 207,6 ms avec 1 500 candidats                                                           | Dépassé de peu  |
| Reprise exacte après 90 secondes de coupure                | aucune réponse perdue, heure de fin inchangée                                           | Vérifié         |
| Mise à l'échelle sur plusieurs serveurs                    | prévue par l'architecture                                                               | Non mesuré      |
| Vidéo en moins de 3 s et certificat en moins de 5 s, en 4G |                                                                                         | Non mesuré      |

« 95e centile » : 95 appels sur 100 sont plus rapides que cette valeur.

## La machine

Deux cœurs et 8 Go de mémoire pour tout à la fois : l'application (Octane et Swoole), MariaDB, Redis et le simulateur lui-même. En production, chacun aurait sa machine.

## Essai 1 : 1 500 candidats, 10 minutes

C'est l'essai complet : le simulateur a relu la base à la fin.

|                                        |                                                  |
| -------------------------------------- | ------------------------------------------------ |
| Questions par copie                    | 40                                               |
| Réponses vérifiées dans la base        | 60 000                                           |
| Réponses perdues                       | **0**                                            |
| Écriture, 95e centile sur tout l'essai | **207,6 ms**                                     |
| Écriture, une fois tout le monde entré | 60 à 100 ms, pour environ 135 appels par seconde |

Le dépassement vient de l'entrée en salle, quand les sujets sont tirés au sort. Le début d'une copie a été allégé après cet essai, qui n'a pas été refait.

## Essai 2 : 8 000 candidats

Entrée étalée sur 15 minutes, 30 questions par copie, un signe de vie par minute.

|                                        |                                                                    |
| -------------------------------------- | ------------------------------------------------------------------ |
| Candidats en même temps                | **8 000**, pendant 11 minutes                                      |
| Appels envoyés                         | 227 000 en 26 minutes                                              |
| Écriture, 95e centile en régime établi | le plus souvent entre 45 et 120 ms                                 |
| Pointes                                | quelques-unes entre 250 et 500 ms, une à 1,8 s                     |
| Processeur                             | 53 à 73 % dans les relevés pris une fois tous les candidats entrés |

Le 95e centile est ici calculé en continu, sur les 2 000 dernières écritures. L'essai s'est arrêté avant les remises de copies : **il montre que le serveur tient la charge, pas qu'aucune réponse n'est perdue à 8 000.**

Une partie des pointes coïncide avec le redémarrage périodique des processus d'Octane. L'option `--max-requests` permet de l'espacer.

## Ce qu'une machine peut écrire

Débit maximal, processeur à fond :

| Serveur PHP | Réponses écrites par seconde |
| ----------- | ---------------------------- |
| PHP-FPM     | 149                          |
| Octane      | 280                          |

Deux choix ont compté :

- pendant l'épreuve, une adresse signée propre à chaque copie remplace la session et les rôles : de 102 à 149 écritures par seconde avec PHP-FPM ;
- Octane garde l'application en mémoire : de 149 à 280.

## Ce que fait le simulateur

Chaque candidat passe les mêmes appels que la page d'examen : il commence, répond au fil de l'épreuve, change parfois d'avis, puis remet sa copie. En plus :

- **un sur vingt perd le réseau pendant 90 secondes** ;
- une confirmation sur cent n'arrive jamais : la réponse est renvoyée, sans être comptée deux fois.

À la fin, il relit chaque réponse et chaque heure de fin dans la base. S'il en manque une seule, la commande échoue.

La coupure de 90 secondes est aussi jouée dans un vrai navigateur : `tests/Browser/exam.spec.ts`.

## Les limites de ces mesures

- **Le signe de vie était réglé à 60 secondes** pour l'essai à 8 000, au lieu de 10 par défaut. Les réponses partent toujours dès qu'elles changent, mais une coupure se voit au bout de deux minutes environ dans la salle de surveillance. Garder 10 secondes demanderait près de 870 appels par seconde, donc plusieurs serveurs.
- Tout était sur la même machine : le temps du réseau n'est pas compté.
- Les connexions WebSocket des 8 000 candidats n'ont pas été simulées. L'examen n'en dépend pas.
- Les fichiers de résultats détaillés de ces deux essais n'ont pas été conservés : les chiffres viennent des relevés notés pendant les mesures.

## Refaire les mesures

```bash
# Un petit essai, sur n'importe quel poste
php artisan load:exam --candidates=100 --minutes=2

# L'essai de recette complet : environ 1 h 15
php artisan load:exam --url=http://127.0.0.1:8081 --candidates=8000 --minutes=60 --arrival=15 --questions=30 --written=0
```

Le second vise un serveur déjà lancé, dont la base porte un nom finissant par `_charge` : elle est vidée à chaque essai. Le résultat est écrit dans `storage/app/private/charge/rapport.json`.
