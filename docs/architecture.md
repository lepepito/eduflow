# Dossier d'architecture

EduFlow est une seule application Laravel, découpée par domaine métier. L'interface est une application monopage en Vue 3 et TypeScript, servie par la même application.

```mermaid
flowchart LR
    N[Navigateur<br>Vue 3 + TypeScript] -- HTTPS --> W[Laravel<br>pages et API]
    N <-- WebSocket --> R[Reverb<br>temps réel]
    N <-- WebRTC --> N2[Autres participants<br>d'une classe]
    W --> D[(MySQL<br>ou MariaDB)]
    W --> C[(Cache, sessions<br>et files)]
    C --> Q[Files d'attente<br>correction, similarité]
    C --> V[File vidéo<br>ffmpeg]
    W --> R
    Q --> D
    V --> F[(Fichiers)]
    W --> F
```

## Les choix et leurs raisons

| Choix                                  | Raison                                                                                                                                 |
| -------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| Une application, pas des microservices | Une équipe réduite, une seule base, des règles qui traversent les modules (une note dépend d'une copie, qui dépend d'une inscription). |
| Un dossier par domaine                 | On trouve une règle d'après son sujet : tout ce qui concerne l'examen est dans `app/Domain/Assessment`.                                |
| Inertia entre Laravel et Vue           | Une vraie SPA, sans écrire deux fois les routes, les droits et la validation. L'API REST reste disponible à côté.                      |
| Reverb pour le WebSocket               | Le serveur officiel de Laravel, en PHP : rien d'autre à installer.                                                                     |
| WebRTC direct entre navigateurs        | Pas de serveur vidéo à payer. Limite : une dizaine de caméras par classe (voir plus bas).                                              |

## Où se trouve quoi

```text
app/Domain/            les règles métier, sans rien savoir du HTTP
  Identity/            établissements, rôles, aménagements, journal
  Catalog/             cursus, cours versionnés, inscriptions, codes d'accès
  Learning/            progression, moteur de prérequis, remédiation, badges
  Content/             fichiers, envoi par morceaux, vidéos adaptatives
  Assessment/          banques, tirage, copies, surveillance, similarité
  Grades/              correction, jury, rectifications, note finale
  Certification/       certificats signés et vérification
  Commerce/            offres, coupons, paiement simulé, factures
  Community/           forum, messagerie, annonces
  Live/                classes en direct, présences
  Analytics/           tableaux de bord
app/Http/              contrôleurs fins, un dossier par espace (Learner, Trainer, Proctor…)
resources/js/          l'interface : pages/, components/, exam/, live/
tests/                 Feature (PHP), Front (Vitest), Browser (Playwright), Load (charge)
```

Une action métier est une classe avec une seule méthode : `StartAttempt`, `SaveAnswers`, `RectifyGrade`. La page, l'API et les commandes appellent la même.

## Le modèle de données

```mermaid
erDiagram
    INSTITUTION ||--o{ USER : regroupe
    INSTITUTION ||--o{ COURSE : possède
    PROGRAM ||--o{ SEMESTER : contient
    SEMESTER }o--o{ COURSE : propose
    COURSE ||--o{ COURSE_VERSION : versionne
    COURSE_VERSION ||--o{ MODULE : contient
    MODULE ||--o{ LESSON : contient
    USER ||--o{ ENROLLMENT : a
    COURSE ||--o{ ENROLLMENT : reçoit
    USER ||--o{ LESSON_PROGRESS : avance
    QUESTION_BANK ||--o{ QUESTION : contient
    COURSE ||--o{ EVALUATION : propose
    EVALUATION ||--o{ EXAM_ROOM : "se passe dans"
    EVALUATION ||--o{ ATTEMPT : reçoit
    ATTEMPT ||--o{ ATTEMPT_QUESTION : "fige le tirage"
    ATTEMPT ||--o{ ANSWER : contient
    ATTEMPT ||--o{ INCIDENT : relève
    ATTEMPT ||--o{ CORRECTION : "est corrigée par"
    ATTEMPT ||--o| GRADE : donne
    GRADE ||--o{ GRADE_RECTIFICATION : trace
    COURSE ||--o{ CERTIFICATE : délivre
```

Deux points à retenir :

- **Une leçon a une clé stable** qui traverse les versions d'un cours. La progression et les prérequis s'y rattachent : publier une version 2 ne remet personne à zéro.
- **Une note publiée ne se modifie jamais** par un simple enregistrement : le modèle le refuse. Seule `RectifyGrade` le peut, et elle garde l'ancienne valeur, la nouvelle, le motif et l'auteur.

## L'examen

C'est la partie la plus exigeante. Trois règles la résument :

1. **Le serveur décide de l'heure.** L'échéance est calculée au début de la copie et ne bouge que si le surveillant ajoute du temps. Le navigateur ne fait qu'afficher, avec une horloge monotone recalée à chaque réponse du serveur.
2. **Une réponse ne quitte l'appareil qu'une fois confirmée.** Elle est d'abord écrite dans IndexedDB, puis envoyée avec un numéro d'ordre. Le serveur garde le plus grand numéro : renvoyer deux fois le même lot ne change rien.
3. **Une coupure ne donne pas de temps.** Après l'échéance, seules les réponses écrites avant elle sont acceptées, pendant deux minutes.

```mermaid
sequenceDiagram
    participant C as Candidat
    participant I as IndexedDB
    participant S as Serveur
    participant P as Surveillant
    C->>S: Commencer l'épreuve
    S-->>C: Copie tirée au sort, échéance, adresses signées
    C->>I: Réponse n° 1
    C->>S: Lot (réponse n° 1)
    S-->>C: Confirmé jusqu'au n° 1, heure du serveur
    S-)P: Progression, en direct
    Note over C,S: Coupure de 90 secondes
    C->>I: Réponses n° 2 à 5
    P--)P: Candidat hors ligne
    C->>S: Lot (réponses n° 2 à 5), au retour du réseau
    S-->>C: Confirmé jusqu'au n° 5, même échéance
    C->>S: Remettre la copie
```

Pendant l'épreuve, la page n'utilise que des **adresses signées**, propres à cette copie. Une session expirée n'interrompt donc personne, et le serveur ne relit ni session, ni compte, ni rôle à chaque sauvegarde.

Les énoncés et les corrigés sont **chiffrés en base** (AES-256). Un candidat ne reçoit jamais le corrigé, même caché dans la page.

## Les prérequis

Une règle est un petit arbre, enregistré en JSON : `ET`, `OU`, `NON`, et trois conditions (leçon terminée, note minimale, date atteinte). `A ET (B OU C)` s'écrit donc telle quelle.

Le même arbre sert à ouvrir une leçon **et** à expliquer pourquoi elle est fermée. Les règles vérifiées par les tests couvrent toutes les combinaisons de A, B et C.

## Les droits

| Barrière      | Où                                                                                                                 |
| ------------- | ------------------------------------------------------------------------------------------------------------------ |
| Établissement | Un filtre global sur chaque requête (`InstitutionScope`). L'objet d'un autre établissement répond « introuvable ». |
| Rôle          | Un groupe de routes par espace (`role:trainer`, `role:proctor`…).                                                  |
| Objet         | Une politique par modèle : un formateur ne voit que ses propres groupes.                                           |

## Les fichiers et les vidéos

- L'envoi se fait par morceaux de 1 Mo. Après une coupure, il reprend au morceau manquant.
- Les fichiers sont sur le serveur, ou dans un **stockage objets compatible S3** : un seul réglage, `FILESYSTEM_DISK`. Dans ce cas, le navigateur les reçoit directement du stockage.
- `ffmpeg` prépare plusieurs qualités dans une file à part. Le lecteur choisit selon le débit (HLS), ou laisse la personne choisir.
- Chaque segment a une adresse signée, valable trois heures.
- Un document protégé s'affiche dans la page avec un filigrane au nom du lecteur. Ouvrir son adresse dans un onglet est refusé.

## Le temps réel

| Canal                  | Qui écoute                 | Ce qui passe                      |
| ---------------------- | -------------------------- | --------------------------------- |
| `proctor.room.{salle}` | le surveillant de la salle | incidents, progression, remises   |
| `exam-room.{salle}`    | les candidats de la salle  | annonces                          |
| `attempt.{copie}`      | le candidat                | temps ajouté, copie ramassée      |
| `live.{classe}`        | les participants           | tableau, discussion, mains levées |
| `forum.{fil}`          | les membres du cours       | « ce fil a changé »               |
| `user.{compte}`        | la personne                | messages privés                   |

Un examen ne dépend jamais du WebSocket. S'il est coupé, les annonces arrivent avec la sauvegarde suivante, et le surveillant relit sa salle toutes les cinq secondes.

## Les certificats

Les données du certificat sont mises dans une forme fixe, puis signées en **Ed25519**. Le QR code mène à une page publique dont l'adresse contient un jeton de 128 bits : on ne peut pas deviner celle d'un autre.

La vérification contrôle la signature, puis l'empreinte du PDF. Changer un seul octet, dans le fichier ou en base, se voit.

## Ce que l'on a laissé de côté

- **Les grandes classes en direct.** Chaque caméra est envoyée à chaque participant. Au-delà d'une dizaine de caméras, il faudrait un serveur vidéo (SFU).
- **Le vrai paiement.** La passerelle est simulée derrière une interface (`PaymentGateway`). En brancher une vraie revient à écrire une classe.
- **SSO, SCORM et sondages**, optionnels dans le cahier des charges.
