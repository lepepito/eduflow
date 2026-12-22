# Démonstration en 8 minutes

Un scénario complet, dans l'ordre du cahier des charges. Chaque étape montre une exigence.

## Avant de commencer

1. `composer run demo` remet les données à zéro. L'examen est alors ouvert pour douze heures.
2. `composer run start` lance l'application. Laissez cette fenêtre ouverte.
3. Dans une seconde fenêtre, `composer run live` fait composer quinze candidats fictifs.
4. Ouvrez **trois navigateurs séparés**, par exemple Chrome, Edge et une fenêtre privée. Un navigateur ne garde qu'une personne connectée à la fois.

| Navigateur | Personne                                                  | Compte                                               |
| ---------- | --------------------------------------------------------- | ---------------------------------------------------- |
| 1          | Salma Bennani, apprenante                                 | `apprenant@eduflow.test`                             |
| 2          | Hamid Ouazzani, surveillant                               | `surveillant@eduflow.test`                           |
| 3          | Karim Berrada, formateur, puis Nadia Chraibi, responsable | `formateur@eduflow.test`, `responsable@eduflow.test` |

Le mot de passe est toujours `password`. Sur la page de connexion, un clic sur un nom suffit.

## Le scénario

### 1. Le formateur prépare (1 min)

**Navigateur 3, Karim.** Mes cours, « Bases de données relationnelles », **Modifier le cours**, puis la leçon « Transactions et verrous ». Descendez aux **Conditions d'accès**.

La règle est un A et (B ou C) : avoir 12 au quiz de normalisation, **et** avoir terminé l'une des deux leçons de SQL. L'éditeur la récrit en toutes lettres.

### 2. L'apprenante apprend (1 min)

**Navigateur 1, Salma.** Sur l'accueil, **Reprendre à 00:43** : la vidéo repart là où Salma s'était arrêtée. Ouvrez ensuite « Transactions et verrous » : la leçon est fermée, le quiz est déjà coché, et la page dit ce qu'il reste à faire.

### 3. L'examen commence (1 min)

**Navigateur 1.** Évaluations, « Examen final : SQL et transactions », **Commencer l'épreuve**. Plein écran, minuterie, sujet tiré au sort.

**Navigateur 2, Hamid.** Salles d'examen, **Entrer dans la salle**. La case de Salma avance avec celles des autres.

### 4. La triche se voit (30 s)

**Navigateur 1.** Quittez le plein écran avec Échap. La case de Salma clignote aussitôt chez Hamid, et le journal garde l'heure.

### 5. Le réseau coupe (1 min 30)

**Navigateur 1.** Coupez le Wi-Fi, ou dans Chrome : F12, onglet Réseau, « Hors connexion ». Continuez à répondre : l'écran compte les réponses gardées sur l'appareil. Chez Hamid, la case passe « Hors ligne ».

Rétablissez le réseau. Tout part en une seconde, et **l'heure de fin n'a pas bougé**.

### 6. Le surveillant ajoute du temps (30 s)

**Navigateur 2.** Cliquez sur la case de Salma, **Ajouter du temps**, écrivez le motif. Sa minuterie change sous vos yeux.

### 7. La correction (1 min)

**Navigateur 1.** Remettez la copie.

**Navigateur 3, Karim.** Corrections : une copie anonyme, la grille, **Valider et passer à la suivante**.

### 8. Le jury et la rectification (1 min)

**Navigateur 3, connecté comme Nadia.** Jury, « Contrôle : complexité et structures » : **Valider en jury**, puis **Publier**. Ensuite, **Rectifier** une note : le motif est obligatoire, et l'ancienne note reste dans l'historique.

### 9. Le certificat (30 s)

**Navigateur 1.** Certificats, **Télécharger le PDF**. Déposez le fichier sur `/verify` : « Certificat valide ». Ouvrez-en une copie dans le Bloc-notes, changez un caractère, enregistrez et déposez-la : « Certificat invalide ». Une fois le site en ligne, le QR code du PDF mène à la même page.

## S'il reste du temps

| À montrer                                                | Où                                                          |
| -------------------------------------------------------- | ----------------------------------------------------------- |
| Une classe en direct : tableau, caméras, sous-groupes    | Classes en direct, avec deux navigateurs                    |
| L'interface en arabe, de droite à gauche                 | Menu du compte, Langue                                      |
| Un cours lu sans réseau                                  | Page du cours, **Garder hors ligne**, puis couper le réseau |
| Un document protégé, avec le nom du lecteur en filigrane | Une leçon « document »                                      |
| Un achat et sa facture                                   | Catalogue, un cours payant, paiement simulé                 |
| La documentation de l'API                                | `/api/docs`                                                 |

## Si quelque chose coince

| Problème                     | Solution                                                                          |
| ---------------------------- | --------------------------------------------------------------------------------- |
| Rien ne bouge en direct      | Vérifiez que `composer run start` tourne toujours, sans message d'erreur en rose. |
| L'examen n'est plus ouvert   | `composer run demo`, puis reconnectez-vous.                                       |
| Salma a déjà remis sa copie  | `composer run demo`, ou utilisez un autre apprenant.                              |
| Pas de caméra dans la classe | Le navigateur n'autorise la caméra que sur `localhost` ou en HTTPS.               |
