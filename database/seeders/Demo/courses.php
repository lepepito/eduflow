<?php

/**
 * Contenu des cours de démonstration.
 * Leçons : [titre, type, minutes, texte ou référence]. « quiz:x » renvoie à un quiz du DemoSeeder.
 */
return [
    'bdd' => [
        'title' => 'Bases de données relationnelles',
        'code' => 'BDD-301', 'cover' => 'bleu', 'subject' => 'Informatique', 'hours' => 36,
        'summary' => 'Concevoir un schéma solide, le normaliser, puis l\'interroger en SQL sans perdre une ligne ni une transaction.',
        'modules' => [
            'Modéliser avant de coder' => [
                'besoin' => ['Du besoin au schéma', 'text', 12, <<<'MD'
Une base de données commence par une conversation, pas par un `CREATE TABLE`. On écoute les gens qui feront le travail, et on relève les **noms** qu'ils répètent : ce sont souvent des entités. Les **verbes** qui relient ces noms sont des associations.

## Un exemple : la bibliothèque

« Un adhérent emprunte des ouvrages. Chaque ouvrage existe en plusieurs exemplaires. On veut savoir qui a quoi, et depuis quand. »

- **Entités** : adhérent, ouvrage, exemplaire.
- **Associations** : un adhérent *emprunte* un exemplaire ; un exemplaire *correspond à* un ouvrage.
- **Piège** : la date d'emprunt n'appartient ni à l'adhérent ni à l'exemplaire. Elle appartient à l'emprunt.

## Trois questions à poser à chaque attribut

1. De quoi dépend-il vraiment ?
2. Peut-il manquer, et que signifie alors son absence ?
3. Change-t-il avec le temps, et faut-il garder l'historique ?

> Un attribut qu'on ne sait pas rattacher à une seule entité est le signe d'une association oubliée.
MD],
                'mcd' => ['Le modèle entité-association', 'video', 8, <<<'MD'
Regardez la construction du schéma pas à pas, puis refaites-la sur une feuille sans la vidéo. Notez vos questions au bon moment de la vidéo : elles resteront accrochées à cet instant.
MD],
                'quiz-mcd' => ['Quiz : lire un schéma', 'quiz', 10, 'quiz:mcd'],
            ],
            'Normaliser' => [
                'df' => ['Dépendances fonctionnelles', 'text', 15, <<<'MD'
On dit que $B$ **dépend fonctionnellement** de $A$, et on écrit $A \rightarrow B$, quand deux lignes qui ont la même valeur de $A$ ont forcément la même valeur de $B$.

$$\forall t_1, t_2 \in R : t_1[A] = t_2[A] \Rightarrow t_1[B] = t_2[B]$$

## Les règles d'Armstrong

- **Réflexivité** : si $Y \subseteq X$, alors $X \rightarrow Y$.
- **Augmentation** : si $X \rightarrow Y$, alors $XZ \rightarrow YZ$.
- **Transitivité** : si $X \rightarrow Y$ et $Y \rightarrow Z$, alors $X \rightarrow Z$.

Ces trois règles suffisent à déduire toutes les autres. En pratique, on s'en sert pour calculer la **fermeture** d'un ensemble d'attributs, et donc pour trouver les clés.

## À vous

Dans `Inscription(num_etudiant, code_module, nom, note)`, le nom ne dépend que du numéro d'étudiant. La note dépend des deux. Que faut-il en conclure ? La réponse est dans la leçon suivante.
MD],
                'nf' => ['Les trois premières formes normales', 'text', 18, <<<'MD'
Normaliser, c'est faire en sorte que **chaque fait ne soit écrit qu'une fois**. Un fait écrit deux fois finit toujours par exister en deux versions.

## Première forme normale

Chaque case contient une seule valeur. Pas de liste de téléphones séparés par des virgules.

## Deuxième forme normale

Aucun attribut ne dépend d'une **partie** de la clé. Dans `Inscription(num_etudiant, code_module, nom, note)`, le nom ne dépend que de `num_etudiant` : on le sort dans une table `Etudiant`.

## Troisième forme normale

Aucun attribut ne dépend d'un attribut **qui n'est pas une clé**. Si une table `Commande` contient `code_postal` et `ville`, la ville dépend du code postal, pas de la commande.

> « Rien que la clé, toute la clé, et rien d'autre que la clé. »

Il arrive qu'on dénormalise volontairement, pour aller plus vite en lecture. C'est un choix qui se justifie par une mesure, jamais par une habitude.
MD],
                'quiz-nf' => ['Quiz : normalisation', 'quiz', 10, 'quiz:nf'],
            ],
            'Interroger en SQL' => [
                'select' => ['Sélectionner et filtrer', 'text', 14, <<<'MD'
Une requête se lit dans un ordre et s'exécute dans un autre. On écrit `SELECT` en premier, mais la base commence par `FROM`.

```sql
SELECT   nom, ville
FROM     etudiant
WHERE    ville = 'Safi'
ORDER BY nom;
```

L'ordre d'exécution : `FROM`, `WHERE`, `GROUP BY`, `HAVING`, `SELECT`, `ORDER BY`. C'est pour cela qu'un alias défini dans `SELECT` n'existe pas encore dans `WHERE`.

## Le piège de NULL

`NULL` n'est pas une valeur, c'est l'absence de valeur. Rien n'est égal à `NULL`, pas même `NULL` :

```sql
WHERE telephone = NULL    -- ne renvoie jamais rien
WHERE telephone IS NULL   -- ce qu'on voulait dire
```
MD],
                'join' => ['Les jointures', 'text', 16, <<<'MD'
Une jointure recolle ce que la normalisation a séparé.

```sql
SELECT e.nom, m.titre, i.note
FROM   inscription i
JOIN   etudiant e ON e.id = i.etudiant_id
JOIN   module   m ON m.id = i.module_id;
```

## INNER ou LEFT ?

- `INNER JOIN` ne garde que les lignes qui ont un correspondant des deux côtés.
- `LEFT JOIN` garde toutes les lignes de gauche, et complète avec des `NULL`.

Pour trouver les étudiants **sans** aucune inscription :

```sql
SELECT e.nom
FROM   etudiant e
LEFT JOIN inscription i ON i.etudiant_id = e.id
WHERE  i.id IS NULL;
```

> Si un nombre de lignes vous surprend, cherchez d'abord la jointure qui multiplie.
MD],
                'agg' => ['Sous-requêtes et agrégats', 'text', 16, <<<'MD'
Un agrégat résume plusieurs lignes en une seule : `COUNT`, `SUM`, `AVG`, `MIN`, `MAX`.

```sql
SELECT   module_id, AVG(note) AS moyenne
FROM     inscription
GROUP BY module_id
HAVING   AVG(note) < 10;
```

`WHERE` filtre des lignes, `HAVING` filtre des groupes. On ne peut pas les échanger.

## Une question dans la question

Qui a fait mieux que la moyenne de son module ?

```sql
SELECT i.etudiant_id, i.note
FROM   inscription i
WHERE  i.note > (SELECT AVG(j.note)
                 FROM   inscription j
                 WHERE  j.module_id = i.module_id);
```

La sous-requête est **corrélée** : elle dépend de la ligne en cours.
MD],
                'fiche' => ['Aide-mémoire SQL', 'document', 5, <<<'MD'
Deux pages à relire avant le quiz : l'ordre de calcul d'une requête, les jointures, les agrégats et `NULL`.
MD],
                'quiz-sql' => ['Quiz : SQL', 'quiz', 12, 'quiz:sql'],
            ],
            'Garantir la cohérence' => [
                'tx' => ['Transactions et verrous', 'text', 20, <<<'MD'
Un virement, c'est deux écritures : retirer ici, ajouter là. Si le serveur s'arrête entre les deux, l'argent a disparu. Une **transaction** rend les deux écritures inséparables.

```sql
START TRANSACTION;
UPDATE compte SET solde = solde - 500 WHERE id = 1;
UPDATE compte SET solde = solde + 500 WHERE id = 2;
COMMIT;
```

## ACID

- **Atomicité** : tout ou rien.
- **Cohérence** : on passe d'un état valide à un autre.
- **Isolation** : deux transactions simultanées ne se marchent pas dessus.
- **Durabilité** : ce qui est validé survit à une panne.

## Verrouiller sans se bloquer

`SELECT … FOR UPDATE` réserve les lignes lues jusqu'à la fin de la transaction. Deux transactions qui réservent les mêmes lignes dans un ordre différent s'attendent l'une l'autre : c'est un **interblocage**. La parade est simple : toujours verrouiller dans le même ordre.
MD],
                'idx' => ['Index et plans d\'exécution', 'text', 14, <<<'MD'
Sans index, chercher une ligne oblige à lire toute la table. Avec un index en arbre B, le nombre de pages lues grandit comme $\log_b(n)$.

```sql
EXPLAIN SELECT * FROM inscription WHERE etudiant_id = 42;
```

- `type: ALL` : la table entière est lue. À éviter sur une grande table.
- `type: ref` : l'index sert, seules les lignes utiles sont lues.

Un index accélère la lecture et ralentit l'écriture. On indexe ce qu'on cherche, ce qu'on trie et ce qu'on joint, pas tout le reste.
MD],
            ],
        ],
    ],
    'algo' => [
        'title' => 'Algorithmique et structures de données',
        'code' => 'ALG-201', 'cover' => 'vert', 'subject' => 'Informatique', 'hours' => 42,
        'summary' => 'Choisir la bonne structure, mesurer un coût, et savoir expliquer pourquoi un tri est plus rapide qu\'un autre.',
        'modules' => [
            'Mesurer' => [
                'cx' => ['La notation grand O', 'text', 15, <<<'MD'
Le temps d'un programme dépend de la machine. Son **ordre de grandeur**, lui, dépend de l'algorithme. On écrit $f(n) = O(g(n))$ quand, à partir d'un certain rang, $f$ ne dépasse plus une constante fois $g$ :

$$\exists\, c > 0,\ \exists\, n_0,\ \forall n \ge n_0 : f(n) \le c \cdot g(n)$$

- $O(1)$ : lire une case d'un tableau.
- $O(\log n)$ : chercher un mot dans un dictionnaire trié.
- $O(n)$ : compter les pages d'un livre une par une.
- $O(n^2)$ : comparer chaque élève à tous les autres.

> Doubler la taille des données ne coûte presque rien en $O(\log n)$, double le temps en $O(n)$, et le quadruple en $O(n^2)$.
MD],
                'rec' => ['Penser récursif', 'text', 14, <<<'MD'
Une fonction récursive se résout en deux phrases : **quand est-ce que je m'arrête ?** et **comment je me ramène à un problème plus petit ?**

```python
def puissance(x, n):
    if n == 0:
        return 1
    moitie = puissance(x, n // 2)
    return moitie * moitie * (x if n % 2 else 1)
```

Ici, l'exposant est divisé par deux à chaque appel : le coût est en $O(\log n)$, contre $O(n)$ pour la boucle naïve.
MD],
            ],
            'Trier et chercher' => [
                'tri' => ['Trois tris à connaître', 'text', 18, <<<'MD'
## Tri par insertion

On prend chaque carte et on la glisse à sa place parmi les précédentes, comme une main de belote. $O(n^2)$ au pire, mais $O(n)$ si la liste est presque triée.

## Tri fusion

On coupe en deux, on trie chaque moitié, on fusionne. $O(n \log n)$ dans tous les cas, au prix d'une copie en mémoire.

## Tri rapide

On choisit un pivot, on range les petits à gauche et les grands à droite, on recommence. $O(n \log n)$ en moyenne, $O(n^2)$ si le pivot est toujours mal choisi.

```python
def tri_rapide(t):
    if len(t) <= 1:
        return t
    pivot = t[len(t) // 2]
    return (tri_rapide([x for x in t if x < pivot])
            + [x for x in t if x == pivot]
            + tri_rapide([x for x in t if x > pivot]))
```
MD],
                'quiz-algo' => ['Quiz : complexité', 'quiz', 10, 'quiz:algo'],
            ],
            'Organiser' => [
                'arb' => ['Arbres binaires de recherche', 'text', 16, <<<'MD'
Dans un arbre binaire de recherche, tout ce qui est à gauche d'un nœud est plus petit, tout ce qui est à droite est plus grand. Chercher revient à descendre : à chaque pas, on élimine une moitié.

La descente coûte la **hauteur** de l'arbre : $O(\log n)$ s'il est équilibré, $O(n)$ s'il a dégénéré en liste. Les arbres AVL et rouge-noir se rééquilibrent pour que cela n'arrive pas.
MD],
                'hash' => ['Tables de hachage', 'text', 12, <<<'MD'
Une table de hachage transforme une clé en numéro de case. Quand deux clés tombent dans la même case, c'est une **collision**, qu'on règle par une liste chaînée ou en cherchant la case libre suivante.

Tant que le taux de remplissage reste raisonnable, l'accès est en $O(1)$ en moyenne.
MD],
            ],
        ],
    ],
    'res' => [
        'title' => 'Réseaux : du câble à HTTP',
        'code' => 'RES-210', 'cover' => 'turquoise', 'subject' => 'Informatique', 'hours' => 30,
        'summary' => 'Suivre un paquet depuis la carte réseau jusqu\'à la page web, et savoir où il s\'est perdu.',
        'modules' => [
            'Adresser' => [
                'ip' => ['Adresses et masques', 'text', 15, <<<'MD'
Une adresse IPv4 fait 32 bits. Le **masque** dit combien de ces bits désignent le réseau ; les autres désignent la machine.

Dans `192.168.10.37/26`, 26 bits pour le réseau, il en reste 6 pour les machines : $2^6 - 2 = 62$ adresses utilisables. On retire l'adresse du réseau et celle de diffusion.
MD],
                'quiz-ip' => ['Quiz : sous-réseaux', 'quiz', 10, 'quiz:res'],
            ],
            'Transporter' => [
                'tcp' => ['TCP ou UDP ?', 'text', 12, <<<'MD'
**TCP** numérote, accuse réception et renvoie ce qui s'est perdu. **UDP** envoie et n'attend rien. Un virement bancaire passe par TCP ; un appel vidéo préfère UDP, parce qu'une image en retard ne sert plus à rien.

## La poignée de main

1. `SYN` : « On se parle ? »
2. `SYN-ACK` : « Oui, et toi, tu m'entends ? »
3. `ACK` : « Je t'entends. »
MD],
                'http' => ['Anatomie d\'une requête HTTP', 'text', 14, <<<'MD'
```http
GET /catalog HTTP/1.1
Host: eduflow.test
Accept: text/html
```

- **2xx** : c'est fait.
- **3xx** : c'est ailleurs.
- **4xx** : vous vous êtes trompé.
- **5xx** : le serveur s'est trompé.
MD],
            ],
        ],
    ],
    'web' => [
        'title' => 'Développement web avec Laravel',
        'code' => 'WEB-320', 'cover' => 'rouge', 'subject' => 'Informatique', 'hours' => 40,
        'summary' => 'Routes, modèles, validation et tests : construire une application web qu\'on ose modifier six mois plus tard.',
        'modules' => [
            'Le chemin d\'une requête' => [
                'mvc' => ['Routes et contrôleurs', 'text', 14, <<<'MD'
Une route relie une adresse à une action. Le contrôleur reçoit la requête, délègue le travail et choisit la réponse. S'il dépasse une vingtaine de lignes, il fait probablement le travail de quelqu'un d'autre.

```php
Route::get('courses/{course}', [CourseController::class, 'show'])->name('courses.show');
```
MD],
                'elo' => ['Eloquent sans surprise', 'text', 16, <<<'MD'
Le problème le plus courant d'Eloquent s'appelle **N+1** : une requête pour la liste, puis une par ligne. On le règle en chargeant la relation d'avance.

```php
$courses = Course::with('owner')->get();
```
MD],
            ],
            'Fiabiliser' => [
                'val' => ['Valider et autoriser', 'text', 12, <<<'MD'
Ne faites jamais confiance à ce qui arrive du navigateur. Une **Form Request** vérifie la forme des données, une **Policy** vérifie que l'utilisateur a le droit d'agir.
MD],
            ],
        ],
    ],
    'secu' => [
        'title' => 'Sécurité web : penser comme un attaquant',
        'code' => 'SEC-110', 'cover' => 'violet', 'subject' => 'Cybersécurité', 'hours' => 12, 'price_cents' => 49000, 'mode' => 'automatic',
        'summary' => 'Les failles les plus courantes, comment elles s\'exploitent sur un site d\'entraînement, et surtout comment les fermer.',
        'modules' => [
            'Les entrées' => [
                'sqli' => ['Injection SQL', 'text', 12, <<<'MD'
Tout part d'une phrase construite par collage :

```php
$sql = "SELECT * FROM users WHERE email = '$email'";
```

Si l'utilisateur saisit `' OR 1=1 --`, il change le sens de la requête. La parade tient en une règle : **séparer le code et les données**, avec des requêtes préparées.

```php
$stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
$stmt->execute([$email]);
```
MD],
                'xss' => ['Scripts intersites (XSS)', 'text', 10, <<<'MD'
Afficher un texte reçu sans l'échapper, c'est laisser un inconnu écrire dans votre page. Un moteur de gabarits échappe par défaut : ne désactivez ce comportement que pour du contenu que vous avez vous-même nettoyé.
MD],
            ],
            'Les sessions' => [
                'csrf' => ['Requêtes forgées (CSRF)', 'text', 10, <<<'MD'
Votre navigateur joint vos cookies à chaque requête, même si elle part d'un autre site. Un **jeton** unique dans le formulaire prouve que la demande vient bien de votre page.
MD],
                'quiz-secu' => ['Quiz final : sécurité web', 'quiz', 10, 'quiz:secu'],
            ],
        ],
    ],
    'xls' => [
        'title' => 'Excel pour décider',
        'code' => 'XLS-101', 'cover' => 'jaune', 'subject' => 'Bureautique', 'hours' => 8, 'price_cents' => 29000, 'mode' => 'automatic',
        'summary' => 'Tableaux croisés, fonctions de recherche et graphiques honnêtes, à partir des chiffres d\'un vrai magasin.',
        'modules' => [
            'Des données propres' => [
                'tab' => ['Une ligne, un fait', 'text', 10, <<<'MD'
Un bon tableau a une ligne par fait et une colonne par question. Pas de cellules fusionnées, pas de total au milieu, pas de couleur qui porte une information à elle seule.
MD],
                'tcd' => ['Le tableau croisé dynamique', 'text', 14, <<<'MD'
Glissez une dimension en ligne, une autre en colonne, une mesure au centre. En trois gestes, dix mille ventes deviennent un tableau lisible.
MD],
            ],
        ],
    ],
    'oral' => [
        'title' => 'Prendre la parole en public',
        'code' => 'COM-120', 'cover' => 'orange', 'subject' => 'Communication', 'hours' => 10, 'mode' => 'automatic',
        'summary' => 'Structurer un exposé, capter l\'attention dès la première phrase et répondre aux questions sans se crisper.',
        'modules' => [
            'Construire' => [
                'plan' => ['Une idée, trois arguments', 'text', 10, <<<'MD'
Votre auditoire retiendra une phrase. Choisissez-la avant d'ouvrir votre logiciel de diapositives, puis gardez les trois arguments qui la servent le mieux. Le reste est du bruit.
MD],
                'trac' => ['Apprivoiser le trac', 'text', 8, <<<'MD'
Le trac ne disparaît pas, il s'utilise. Apprenez par cœur la première minute, et elle seule : une fois lancé, le corps suit.
MD],
            ],
        ],
    ],
    'compta' => [
        'title' => 'Comptabilité générale',
        'code' => 'CPT-101', 'cover' => 'rose', 'subject' => 'Gestion', 'hours' => 30,
        'summary' => 'Du journal au bilan : enregistrer une opération, équilibrer un compte et lire un résultat.',
        'modules' => [
            'Les bases' => [
                'db' => ['Débit et crédit', 'text', 12, <<<'MD'
Chaque opération s'écrit deux fois : d'où vient la ressource, et à quoi elle sert. Le total des débits est toujours égal au total des crédits.
MD],
            ],
        ],
    ],
];
