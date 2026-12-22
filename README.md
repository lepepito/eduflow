# EduFlow

Une plateforme d'apprentissage en ligne : cours, examens surveillés, correction, jury et certificats vérifiables. Écrite en PHP avec Laravel 13, l'interface en Vue 3 et TypeScript.

![La salle d'examen, vue par le surveillant](docs/captures/surveillant-salle.png)

|                                                                                  |                                                                   |
| -------------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| ![L'accueil d'une apprenante](docs/captures/apprenant-accueil.png)               | ![Une copie d'examen](docs/captures/apprenant-examen.png)         |
| ![Une leçon vidéo, reprise à la seconde près](docs/captures/apprenant-lecon.png) | ![Une règle « A et (B ou C) »](docs/captures/formateur-regle.png) |

## Installer sous Windows, avec XAMPP

**1. Les outils**, une seule fois :

- [Git](https://git-scm.com/download/win) et [Node.js 24 LTS](https://nodejs.org) ;
- PHP 8.4 et Composer. Le PHP de XAMPP est trop ancien pour Laravel 13. Dans PowerShell, ouvert en administrateur :

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.4'))
```

**2. La base.** Dans le panneau de XAMPP, démarrez **MySQL**. Apache n'est pas nécessaire.

**3. Le projet**, dans un nouveau terminal :

```bash
git clone https://github.com/lepepito/eduflow.git
cd eduflow
composer run setup     # dépendances, fichier .env, interface
composer run demo      # crée la base et les données de démonstration
composer run start     # lance l'application : http://localhost:8000
```

`composer run demo` remet tout à zéro : à relancer avant chaque présentation.

Facultatif : avec [ffmpeg](https://www.gyan.dev/ffmpeg/builds/) dans le PATH, les vidéos envoyées sont préparées en plusieurs qualités.

> Avec Docker : voir le [guide d'exploitation](docs/guide-exploitation.md#avec-docker).

## Les comptes de démonstration

Mot de passe : `password`. Sur la page de connexion, un clic sur un nom suffit.

| Rôle                    | Compte                                              |
| ----------------------- | --------------------------------------------------- |
| Apprenante              | `apprenant@eduflow.test`                            |
| Formateurs              | `formateur@eduflow.test`, `formatrice@eduflow.test` |
| Surveillant             | `surveillant@eduflow.test`                          |
| Responsable pédagogique | `responsable@eduflow.test`                          |
| Administrateur          | `admin@eduflow.test`                                |

Le [scénario de démonstration](docs/demonstration.md) parcourt l'essentiel en 8 minutes.

## Ce que fait EduFlow

| Module          | Contenu                                                                                                                                                                                                                                            |
| --------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **A. Parcours** | Cursus, semestres et cours en plusieurs versions ; règles « A et (B ou C) » ; inscriptions par liste CSV, code ou achat, avec liste d'attente ; reprise d'une vidéo à la seconde près ; révisions proposées selon les erreurs.                     |
| **B. Contenus** | Éditeur riche avec formules et code ; envoi de grosses vidéos par morceaux, puis plusieurs qualités (HLS) ; documents protégés par un filigrane au nom du lecteur ; sous-titres, chapitres, notes ; bibliothèque partagée.                         |
| **C. Examens**  | Huit types de questions, tirage au sort par candidat, minuterie tenue par le serveur, reprise après coupure, mode sécurisé, salle de surveillance en direct, double correction avec arbitrage, copies similaires, jury, recours et rectifications. |
| **D. Classe**   | Classe en direct : caméras, écran, tableau blanc, sous-groupes, enregistrement avec accord ; présences ; forum ; messages chiffrés ; annonces.                                                                                                     |
| **E. Pilotage** | Vente à l'unité, en pack ou par abonnement, coupons et factures ; certificats signés avec QR code ; badges ; tableaux de bord ; exports CSV et PDF ; journal d'activité.                                                                           |

En français, anglais et arabe (de droite à gauche), en clair et en sombre, au clavier, et sans réseau pour lire un cours.

## Les critères de recette

| Critère                                                  | Preuve                                                                                                             |
| -------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| 8 000 candidats pendant 60 minutes, sans perte           | Partiel : 8 000 pendant 11 minutes, et aucune perte à 1 500. Voir le [rapport de performance](docs/performance.md) |
| Coupure de 90 secondes, reprise exacte, sans temps gagné | `tests/Browser/exam.spec.ts`                                                                                       |
| A et (B ou C), dans tous les cas                         | `tests/Feature/Learning/`, `tests/Browser/journeys.spec.ts`                                                        |
| Certificat vérifiable, copie modifiée détectée           | `tests/Feature/Certification/`, `tests/Browser/journeys.spec.ts`                                                   |
| Rectification de note entièrement tracée                 | `tests/Feature/Grades/`, `tests/Browser/journeys.spec.ts`                                                          |

## Vérifier le code

```bash
composer run check     # style, types et tests (PHP et interface)
composer run e2e       # parcours complets dans Chrome, dont la coupure de 90 s
php artisan load:exam --candidates=100 --minutes=2   # simulateur de charge d'examen
```

## La documentation

- [Architecture](docs/architecture.md)
- [Guide du formateur](docs/guide-formateur.md)
- [Guide du surveillant](docs/guide-surveillant.md)
- [Guide d'exploitation](docs/guide-exploitation.md)
- [Rapport de performance](docs/performance.md)
- API : [`docs/openapi.json`](docs/openapi.json), ou la page `/api/docs` de l'application

## Les limites connues

- Le **paiement est simulé** : aucune banque n'est contactée.
- Une **classe en direct** relie les navigateurs entre eux : elle convient à une dizaine de caméras. Au-delà, il faudrait un serveur vidéo.
- Le mode examen **signale** les sorties d'écran ; aucun navigateur ne permet de les empêcher.
- L'essai à **8 000 candidats** n'a pas duré l'heure complète.
- Les quatre options du cahier des charges (recommandations personnalisées, sondages, SSO, SCORM) ne sont pas faites.
