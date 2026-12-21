<?php

return [
    // Propose les comptes de démonstration sur la page de connexion. À laisser éteint en production.
    'demo' => (bool) env('EDUFLOW_DEMO', false),

    // Fuseau utilisé dans les documents PDF ; les écrans suivent celui du navigateur.
    'timezone' => env('EDUFLOW_TIMEZONE', 'Africa/Casablanca'),

    // Secrets propres à la signature. Vides, ils sont dérivés de APP_KEY.
    'certificates' => ['secret' => env('EDUFLOW_CERTIFICATE_SECRET')],
    'payments' => ['secret' => env('EDUFLOW_PAYMENT_SECRET')],

    // Taille d'un morceau de vidéo envoyé (B2) : sous la limite par défaut de PHP (2 Mo).
    'upload_chunk_bytes' => 1024 * 1024,

    'locales' => ['fr', 'ar', 'en'],
];
