<?php

use App\Domain\Assessment\Enums\QuestionType;
use Database\Seeders\Demo\QuestionBuilder as Q;

/** Banques de questions de démonstration, dont une partie est générée par calcul. */
$binary = $hosts = $networks = $loops = $logs = [];

foreach ([19, 27, 38, 45, 53, 77, 90, 109] as $n) {
    $binary[] = Q::gap('Numération', 1, 'Écrivez '.decbin($n).' (binaire) en décimal : [[1]]', [1 => [(string) $n]]);
}
foreach ([24, 25, 26, 27, 28, 29, 30, 22, 23] as $mask) {
    $count = 2 ** (32 - $mask) - 2;
    $hosts[] = Q::one('Sous-réseaux', $mask > 24 ? 2 : 3, "Combien de machines peut-on adresser dans un réseau en /{$mask} ?", [(string) $count, (string) ($count + 2), (string) ($count + 1), (string) intdiv($count, 2)], 'Il reste '.(32 - $mask).' bits pour les machines, soit 2^'.(32 - $mask).' adresses, moins celle du réseau et celle de diffusion.');
}
foreach ([[37, 26], [130, 25], [200, 27], [77, 28], [99, 27], [14, 29], [222, 26], [161, 28]] as [$host, $mask]) {
    $size = 2 ** (32 - $mask);
    $net = intdiv($host, $size) * $size;
    $networks[] = Q::one('Sous-réseaux', 3, "Quelle est l'adresse du réseau de 192.168.10.{$host}/{$mask} ?", ["192.168.10.{$net}", '192.168.10.'.($net + $size - 1), '192.168.10.'.($net + 1), '192.168.10.'.(($net + $size) % 256)], "Un /{$mask} découpe le dernier octet par blocs de {$size} : {$host} tombe dans le bloc qui commence à {$net}.");
}
foreach (['n' => 'O(n)', 'n * n' => 'O(n²)', 'n // 2' => 'O(n)', '10' => 'O(1)', 'n * n * n' => 'O(n³)'] as $bound => $cost) {
    $loops[] = Q::one('Complexité', 2, "Quel est le coût de cette boucle, si faire() est en temps constant ?\n```\nfor i in range({$bound}):\n    faire(i)\n```", [$cost, ...array_slice(array_values(array_diff(['O(n)', 'O(n²)', 'O(1)', 'O(n³)', 'O(log n)'], [$cost])), 0, 3)]);
}
foreach ([16 => 4, 128 => 7, 1024 => 10, 65536 => 16, 1048576 => 20] as $n => $log) {
    $logs[] = Q::gap('Complexité', 2, "Une recherche dichotomique dans un tableau trié de {$n} éléments fait au plus environ [[1]] comparaisons.", [1 => [(string) $log, (string) ($log + 1)]], "2^{$log} = {$n}.");
}

return [
    'bdd' => ['title' => 'SQL et modélisation', 'questions' => [
        // Modélisation
        Q::one('Modélisation', 1, 'Dans un modèle entité-association, que représente une association ?', ['Un lien entre des entités', 'Un attribut calculé', 'Une clé primaire', 'Un index']),
        Q::one('Modélisation', 2, 'Un étudiant suit plusieurs modules, un module accueille plusieurs étudiants. Comment traduire ce lien en tables ?', ['Une table de jointure avec deux clés étrangères', 'Une clé étrangère dans la table module', 'Une clé étrangère dans la table étudiant', 'Une colonne contenant la liste des modules'], 'Une association plusieurs à plusieurs devient toujours une table.'),
        Q::one('Modélisation', 2, 'La date d\'emprunt d\'un livre appartient à…', ['l\'association « emprunte »', 'l\'entité Adhérent', 'l\'entité Livre', 'l\'entité Bibliothèque']),
        Q::one('Modélisation', 1, 'Quelle cardinalité traduit « une commande contient au moins un article » ?', ['1,n', '0,n', '0,1', '1,1']),
        Q::truth('Modélisation', 1, 'Une entité faible ne peut pas être identifiée sans l\'entité dont elle dépend.', true),
        Q::truth('Modélisation', 2, 'Une clé étrangère peut accepter la valeur NULL.', true, 'Oui, quand le lien est facultatif.'),
        Q::many('Modélisation', 2, 'Quels éléments sont de bonnes clés primaires pour une table de clients ?', ['Un identifiant entier généré', 'Un UUID'], ['Le nom de famille', 'La ville'], 'Une clé doit être unique, stable et toujours renseignée.'),
        Q::pairs('Modélisation', 2, 'Associez chaque notion à sa traduction en base.', ['Entité' => 'Table', 'Attribut' => 'Colonne', 'Occurrence' => 'Ligne', 'Identifiant' => 'Clé primaire']),
        Q::gap('Modélisation', 1, 'La contrainte qui oblige une valeur à exister dans une autre table s\'appelle une clé [[1]].', [1 => ['étrangère', 'foreign key', 'foreign']]),
        Q::one('Modélisation', 3, 'Un employé dirige d\'autres employés. Comment modéliser ce lien ?', ['Une clé étrangère de la table employé vers elle-même', 'Une table par niveau hiérarchique', 'Une colonne « est_chef » de type booléen', 'Une vue']),
        // Normalisation
        Q::one('Normalisation', 2, 'Une table respecte la première forme normale quand…', ['chaque case contient une seule valeur', 'elle a une clé étrangère', 'elle n\'a aucune valeur NULL', 'elle a au plus trois colonnes']),
        Q::one('Normalisation', 3, 'Commande(id, client_id, code_postal, ville) viole quelle forme normale ?', ['La troisième', 'La première', 'La deuxième', 'Aucune'], 'ville dépend de code_postal, qui n\'est pas une clé.'),
        Q::one('Normalisation', 3, 'Inscription(num_etudiant, code_module, nom, note) viole quelle forme normale ?', ['La deuxième', 'La première', 'La troisième seulement', 'Aucune'], 'nom ne dépend que d\'une partie de la clé.'),
        Q::truth('Normalisation', 2, 'Une table dont la clé est formée d\'une seule colonne et qui respecte la 1FN respecte aussi la 2FN.', true, 'Sans clé composée, aucun attribut ne peut dépendre d\'une partie de la clé.'),
        Q::truth('Normalisation', 2, 'Normaliser rend toujours les requêtes de lecture plus rapides.', false, 'Au contraire, il faut souvent plus de jointures.'),
        Q::many('Normalisation', 3, 'Quels problèmes la normalisation évite-t-elle ?', ['Les anomalies de mise à jour', 'Les données contradictoires'], ['Les requêtes mal écrites', 'Les pannes du serveur']),
        Q::gap('Normalisation', 3, 'Si A → B et B → C, alors A → C. Cette règle d\'Armstrong s\'appelle la [[1]].', [1 => ['transitivité']]),
        Q::one('Normalisation', 2, 'Dans R(A, B, C) avec A → B et B → C, quelle est la clé ?', ['A', 'B', 'C', 'BC']),
        Q::pairs('Normalisation', 3, 'Associez chaque forme normale à ce qu\'elle interdit.', ['1FN' => 'Une liste de valeurs dans une case', '2FN' => 'Une dépendance à une partie de la clé', '3FN' => 'Une dépendance entre attributs non clés']),
        Q::one('Normalisation', 2, 'Que risque-t-on à écrire la ville du client dans chaque commande ?', ['Des villes différentes pour un même client', 'Une perte de la clé primaire', 'Une erreur de syntaxe', 'Rien du tout']),
        // SQL
        Q::one('SQL', 1, 'Quelle clause filtre les lignes avant tout regroupement ?', ['WHERE', 'HAVING', 'ORDER BY', 'LIMIT']),
        Q::one('SQL', 2, 'Quelle clause filtre des groupes ?', ['HAVING', 'WHERE', 'GROUP BY', 'DISTINCT']),
        Q::one('SQL', 2, 'Que renvoie SELECT COUNT(telephone) FROM client ?', ['Le nombre de clients dont le téléphone est renseigné', 'Le nombre total de clients', 'Le nombre de téléphones différents', 'Une erreur']),
        Q::one('SQL', 2, 'Quelle jointure garde les étudiants sans inscription ?', ['etudiant LEFT JOIN inscription', 'etudiant INNER JOIN inscription', 'etudiant CROSS JOIN inscription', 'inscription LEFT JOIN etudiant']),
        Q::one('SQL', 3, 'Que vaut l\'expression NULL = NULL ?', ['NULL', 'Vrai', 'Faux', 'Une erreur'], 'Comparer avec NULL donne toujours « inconnu ».'),
        Q::one('SQL', 3, 'Dans quel ordre la base exécute-t-elle ces clauses ?', ['FROM, WHERE, GROUP BY, SELECT', 'SELECT, FROM, WHERE, GROUP BY', 'FROM, SELECT, WHERE, GROUP BY', 'WHERE, FROM, GROUP BY, SELECT']),
        Q::truth('SQL', 1, 'DISTINCT supprime les lignes en double du résultat.', true),
        Q::truth('SQL', 2, 'Un alias défini dans SELECT peut servir dans la clause WHERE de la même requête.', false, 'WHERE est évalué avant SELECT.'),
        Q::gap('SQL', 1, "Complétez : [[1]] nom FROM etudiant [[2]] ville = 'Safi';", [1 => ['SELECT'], 2 => ['WHERE']]),
        Q::gap('SQL', 2, 'Pour compter les étudiants par ville : SELECT ville, [[1]](*) FROM etudiant [[2]] BY ville;', [1 => ['COUNT'], 2 => ['GROUP']]),
        Q::many('SQL', 2, 'Quelles fonctions sont des agrégats ?', ['SUM', 'AVG', 'MAX'], ['UPPER', 'CONCAT']),
        Q::pairs('SQL', 1, 'Associez chaque instruction à son rôle.', ['INSERT' => 'Ajouter des lignes', 'UPDATE' => 'Modifier des lignes', 'DELETE' => 'Supprimer des lignes', 'SELECT' => 'Lire des lignes']),
        Q::one('SQL', 3, 'Une sous-requête est dite corrélée quand…', ['elle utilise une valeur de la requête principale', 'elle renvoie une seule ligne', 'elle contient un agrégat', 'elle est placée dans FROM']),
        Q::one('SQL', 1, 'Quel mot-clé trie un résultat du plus grand au plus petit ?', ['DESC', 'ASC', 'SORT', 'TOP']),
        // Transactions
        Q::one('Transactions', 2, 'Que signifie le A de ACID ?', ['Atomicité', 'Autorisation', 'Asynchronisme', 'Archivage']),
        Q::one('Transactions', 3, 'Deux transactions s\'attendent l\'une l\'autre indéfiniment. C\'est…', ['un interblocage', 'une lecture sale', 'une fuite mémoire', 'un index manquant']),
        Q::one('Transactions', 2, 'Quelle instruction annule la transaction en cours ?', ['ROLLBACK', 'COMMIT', 'SAVEPOINT', 'REVOKE']),
        Q::truth('Transactions', 2, 'Après un COMMIT réussi, une coupure de courant ne fait pas perdre les données validées.', true, 'C\'est la durabilité.'),
        Q::truth('Transactions', 3, 'Verrouiller les tables toujours dans le même ordre évite les interblocages.', true),
        Q::many('Transactions', 3, 'Que garantit SELECT … FOR UPDATE ?', ['Les lignes lues ne changeront pas avant la fin de la transaction', 'Une autre transaction qui veut les modifier attendra'], ['La requête sera plus rapide', 'Les lignes seront supprimées ensuite']),
        Q::one('Transactions', 2, 'Un index accélère surtout…', ['les recherches et les jointures', 'les insertions', 'les sauvegardes', 'la connexion au serveur']),
        Q::gap('Transactions', 2, 'Pour valider définitivement une transaction, on exécute [[1]].', [1 => ['COMMIT', 'COMMIT;']]),
        // Questions rédigées
        Q::manual(QuestionType::Open, 'Rédaction', 3, 'Expliquez, avec un exemple de votre choix, pourquoi une table en deuxième forme normale peut encore contenir des redondances.', ['Définition correcte de la 2FN' => 1.5, 'Exemple pertinent' => 2, 'Lien avec la dépendance transitive' => 1.5]),
        Q::manual(QuestionType::Open, 'Rédaction', 3, 'Un collègue propose de supprimer toutes les clés étrangères « pour aller plus vite ». Que lui répondez-vous ?', ['Rôle de l\'intégrité référentielle' => 2, 'Coût réel à l\'écriture' => 1.5, 'Position nuancée et argumentée' => 1.5]),
        Q::manual(QuestionType::Code, 'Requête', 3, 'Écrivez la requête qui affiche, pour chaque module, le nom du meilleur étudiant et sa note. Tables : etudiant(id, nom), module(id, titre), inscription(etudiant_id, module_id, note).', ['Jointures correctes' => 2, 'Meilleure note par module' => 2, 'Lisibilité' => 1], ['language' => 'sql', 'starter' => "SELECT \nFROM   inscription i"]),
        Q::manual(QuestionType::File, 'Conception', 3, 'Déposez votre schéma entité-association au format PDF ou image.', ['Entités et attributs' => 4, 'Associations et cardinalités' => 4, 'Clarté du schéma' => 2], ['accept' => 'pdf, png, jpg']),
    ]],
    'algo' => ['title' => 'Algorithmique', 'questions' => [
        ...$loops, ...$logs, ...$binary,
        Q::one('Complexité', 2, 'Quel est le coût du tri fusion dans le pire des cas ?', ['O(n log n)', 'O(n²)', 'O(n)', 'O(log n)']),
        Q::one('Complexité', 3, 'Quand le tri rapide devient-il quadratique ?', ['Quand le pivot est toujours un extrême', 'Quand le tableau contient des doublons', 'Quand le tableau est de taille impaire', 'Jamais']),
        Q::one('Structures', 1, 'Quelle structure suit la règle « dernier entré, premier sorti » ?', ['La pile', 'La file', 'Le tableau', 'Le graphe']),
        Q::one('Structures', 2, 'Quel est le coût moyen d\'une recherche dans une table de hachage ?', ['O(1)', 'O(log n)', 'O(n)', 'O(n log n)']),
        Q::one('Structures', 2, 'Dans un arbre binaire de recherche, où se trouve la plus petite valeur ?', ['Tout à gauche', 'À la racine', 'Tout à droite', 'Dans une feuille quelconque']),
        Q::one('Structures', 3, 'Quelle structure convient à une file d\'attente avec priorités ?', ['Le tas', 'La pile', 'La liste chaînée simple', 'La table de hachage']),
        Q::truth('Structures', 2, 'Un arbre binaire de recherche non équilibré peut devenir aussi lent qu\'une liste.', true),
        Q::truth('Complexité', 1, 'O(2n) et O(n) désignent le même ordre de grandeur.', true),
        Q::truth('Complexité', 2, 'Un algorithme en O(n²) est toujours plus lent qu\'un algorithme en O(n log n), quelle que soit la taille des données.', false, 'Sur de petites tailles, les constantes comptent davantage.'),
        Q::many('Structures', 2, 'Quelles opérations sont en temps constant sur une pile ?', ['Empiler', 'Dépiler'], ['Chercher une valeur', 'Trier']),
        Q::many('Complexité', 3, 'Quels tris sont en O(n log n) dans le pire des cas ?', ['Tri fusion', 'Tri par tas'], ['Tri rapide', 'Tri par insertion']),
        Q::pairs('Structures', 2, 'Associez chaque problème à la structure adaptée.', ['Annuler la dernière action' => 'Pile', 'Servir des clients dans l\'ordre' => 'File', 'Compter des mots' => 'Table de hachage', 'Représenter des routes' => 'Graphe']),
        Q::gap('Structures', 1, 'Le premier nœud d\'un arbre s\'appelle la [[1]].', [1 => ['racine']]),
        Q::manual(QuestionType::Open, 'Rédaction', 3, 'Comparez le tri par insertion et le tri fusion : dans quelle situation choisiriez-vous le premier ?', ['Coûts exacts des deux tris' => 2, 'Cas favorable identifié' => 2, 'Usage de la mémoire' => 1]),
        Q::manual(QuestionType::Code, 'Rédaction', 3, 'Écrivez une fonction qui indique si un mot est un palindrome, en O(n).', ['Résultat correct' => 3, 'Coût linéaire' => 1, 'Cas limites' => 1], ['language' => 'python', 'starter' => "def est_palindrome(mot):\n    "]),
    ]],
    'res' => ['title' => 'Réseaux', 'questions' => [
        ...$hosts, ...$networks,
        Q::one('Transport', 1, 'Quel protocole garantit l\'arrivée des données dans l\'ordre ?', ['TCP', 'UDP', 'IP', 'ARP']),
        Q::one('Transport', 2, 'Combien d\'étapes compte l\'ouverture d\'une connexion TCP ?', ['3', '2', '4', '1']),
        Q::one('Web', 1, 'Que signifie le code HTTP 404 ?', ['La ressource n\'existe pas', 'L\'accès est interdit', 'Le serveur est en panne', 'La page a déménagé']),
        Q::one('Web', 2, 'Quelle méthode HTTP sert à remplacer une ressource ?', ['PUT', 'GET', 'POST', 'HEAD']),
        Q::truth('Transport', 2, 'UDP renvoie automatiquement les paquets perdus.', false),
        Q::truth('Web', 2, 'HTTPS chiffre aussi le chemin de la page demandée, pas seulement son contenu.', true),
        Q::pairs('Web', 2, 'Associez chaque service à son port habituel.', ['HTTP' => '80', 'HTTPS' => '443', 'SSH' => '22', 'DNS' => '53']),
        Q::pairs('Transport', 2, 'Associez chaque couche à son rôle.', ['Physique' => 'Transmettre des bits', 'Réseau' => 'Router les paquets', 'Transport' => 'Relier deux programmes', 'Application' => 'Donner un sens aux données']),
        Q::gap('Web', 1, 'Le service qui traduit un nom de domaine en adresse IP s\'appelle le [[1]].', [1 => ['DNS']]),
        Q::many('Transport', 3, 'Pour quels usages préfère-t-on UDP ?', ['Un appel vidéo', 'Un jeu en ligne'], ['Un virement bancaire', 'Un envoi de fichier']),
    ]],
    'secu' => ['title' => 'Sécurité web', 'questions' => [
        Q::one('Entrées', 1, 'Quelle est la meilleure protection contre l\'injection SQL ?', ['Les requêtes préparées', 'Limiter la longueur des champs', 'Un pare-feu', 'Masquer les messages d\'erreur']),
        Q::one('Entrées', 2, 'Une faille XSS permet à un attaquant…', ['d\'exécuter du script dans le navigateur d\'un autre', 'de lire directement la base', 'd\'éteindre le serveur', 'de deviner un mot de passe']),
        Q::one('Sessions', 2, 'À quoi sert un jeton CSRF ?', ['À prouver que la requête vient bien de votre page', 'À chiffrer le mot de passe', 'À accélérer la connexion', 'À identifier le navigateur']),
        Q::one('Sessions', 2, 'Quel attribut empêche JavaScript de lire un cookie ?', ['HttpOnly', 'Secure', 'SameSite', 'Path']),
        Q::one('Mots de passe', 2, 'Comment stocker un mot de passe ?', ['Avec une fonction de hachage lente comme bcrypt', 'En clair', 'Chiffré avec AES', 'Haché avec MD5']),
        Q::truth('Mots de passe', 1, 'Deux utilisateurs qui ont le même mot de passe doivent avoir la même empreinte en base.', false, 'Le sel rend chaque empreinte différente.'),
        Q::truth('Entrées', 2, 'Valider les données dans le navigateur suffit à protéger le serveur.', false),
        Q::truth('Sessions', 2, 'Il faut renouveler l\'identifiant de session après la connexion.', true),
        Q::many('Entrées', 2, 'Quelles données viennent de l\'extérieur et doivent être vérifiées ?', ['Les paramètres d\'URL', 'Les cookies', 'Les en-têtes HTTP'], ['Les constantes du code']),
        Q::pairs('Entrées', 2, 'Associez chaque attaque à sa parade.', ['Injection SQL' => 'Requête préparée', 'XSS' => 'Échappement à l\'affichage', 'CSRF' => 'Jeton de formulaire', 'Force brute' => 'Limitation des tentatives']),
        Q::gap('Mots de passe', 2, 'La valeur aléatoire ajoutée à un mot de passe avant de le hacher s\'appelle le [[1]].', [1 => ['sel', 'salt']]),
        Q::one('Mots de passe', 1, 'Que demande l\'authentification à deux facteurs ?', ['Deux preuves de nature différente', 'Deux mots de passe', 'Deux adresses e-mail', 'Deux navigateurs']),
    ]],
];
