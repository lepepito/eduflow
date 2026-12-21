<?php

/**
 * Réponses rédigées des candidats fictifs, de la plus faible à la plus solide, avec le commentaire
 * du correcteur. La clé est un extrait de l'énoncé.
 */
return [
    'deuxième forme normale' => [
        ['La 2FN c\'est quand il n\'y a plus de doublons dans la table, donc normalement il n\'y a plus de redondance.', 'La 2FN interdit les dépendances partielles, pas toutes les redondances.'],
        ['En 2FN, tous les attributs dépendent de toute la clé. Mais il peut rester des attributs qui dépendent d\'un autre attribut, par exemple la ville et le code postal.', 'Idée juste. Montrez les lignes répétées pour convaincre.'],
        ["La 2FN interdit seulement de dépendre d'une partie de la clé.\n\nCommande(id, client, code_postal, ville) est en 2FN, pourtant ville dépend de code_postal : « 46000, Safi » est réécrit à chaque commande.\n\nCette dépendance est transitive : id → code_postal → ville. La 3FN la supprime avec une table CodePostal(code_postal, ville).", 'Très clair, et l\'exemple est bien choisi.'],
    ],
    'supprimer toutes les clés étrangères' => [
        ['Je lui dis que non parce que les clés étrangères sont obligatoires dans une base de données relationnelle.', 'Elles ne sont pas obligatoires : dites plutôt ce qu\'elles protègent.'],
        ['Sans clé étrangère, on peut avoir une commande avec un client qui n\'existe pas. On gagne un peu de temps à l\'insertion mais on perd la sécurité des données.', 'Bon début. Où se situe le coût, exactement ?'],
        ["Je lui demande d'abord une mesure.\n\nLa vérification à l'écriture porte sur une colonne indexée : elle coûte peu. En échange, la base refuse une commande sans client, même si l'application a un bug.\n\nPour un import massif, on peut suspendre les contrôles puis revérifier. Pas en permanence : réparer des lignes orphelines coûte bien plus cher.", 'Argument solide et nuancé.'],
    ],
    'nom du meilleur étudiant' => [
        ["SELECT module.titre, etudiant.nom, MAX(note)\nFROM inscription, etudiant, module\nGROUP BY module.titre", 'Il manque les conditions de jointure, et le nom ne correspond pas à la note maximale.'],
        ["SELECT m.titre, e.nom, MAX(i.note)\nFROM   inscription i\nJOIN   etudiant e ON e.id = i.etudiant_id\nJOIN   module m ON m.id = i.module_id\nGROUP  BY m.titre, e.nom", 'Jointures justes. Mais vous obtenez la meilleure note de chaque étudiant, pas celle du module.'],
        ["SELECT m.titre, e.nom, i.note\nFROM   inscription i\nJOIN   etudiant e ON e.id = i.etudiant_id\nJOIN   module m ON m.id = i.module_id\nWHERE  i.note = (\n    SELECT MAX(j.note)\n    FROM   inscription j\n    WHERE  j.module_id = i.module_id\n);", 'Parfait : les ex æquo sont gérés.'],
    ],
    'tri par insertion et le tri fusion' => [
        ['Le tri fusion est plus rapide que le tri par insertion donc je choisis toujours le tri fusion.', 'La question demande un cas où l\'insertion est préférable.'],
        ['Le tri par insertion est en O(n²) et le tri fusion en O(n log n). Je prends l\'insertion pour les petits tableaux.', 'Correct mais trop court : pourquoi, sur de petits tableaux ?'],
        ["Fusion : O(n log n) dans tous les cas, avec un tableau annexe de taille n. Insertion : O(n²) au pire, mais O(n) si les données sont presque triées, et sans mémoire en plus.\n\nJe choisis l'insertion pour quelques dizaines d'éléments, ou pour compléter une liste déjà triée. Les bibliothèques font d'ailleurs pareil sur les petits morceaux.", 'Excellent, la remarque sur les bibliothèques est très juste.'],
    ],
    'palindrome' => [
        ["def est_palindrome(mot):\n    for i in range(len(mot)):\n        if mot[i] == mot[-i]:\n            return True\n    return False", 'mot[-i] vaut mot[0] quand i = 0, et la fonction répond dès la première lettre.'],
        ["def est_palindrome(mot):\n    return mot == mot[::-1]", 'Juste et linéaire. Qu\'en est-il des majuscules et des accents ?'],
        ["def est_palindrome(mot):\n    mot = mot.lower()\n    gauche, droite = 0, len(mot) - 1\n    while gauche < droite:\n        if mot[gauche] != mot[droite]:\n            return False\n        gauche += 1\n        droite -= 1\n    return True  # vrai aussi pour un mot vide ou d'une lettre", 'Très bien : arrêt dès la première différence, cas limites traités.'],
    ],
];
