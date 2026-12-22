<?php

return [
    // Propose les comptes de démonstration sur la page de connexion. À laisser éteint en production.
    'demo' => (bool) env('EDUFLOW_DEMO', false),

    // Fuseau utilisé dans les documents PDF ; les écrans suivent celui du navigateur.
    'timezone' => env('EDUFLOW_TIMEZONE', 'Africa/Casablanca'),

    // Secrets propres à la signature. Vides, ils sont dérivés de APP_KEY.
    'certificates' => ['secret' => env('EDUFLOW_CERTIFICATE_SECRET')],
    'payments' => ['secret' => env('EDUFLOW_PAYMENT_SECRET')],

    // Un navigateur en examen donne signe de vie à ce rythme. À 30 s, un serveur tient trois fois plus de candidats ;
    // le surveillant voit alors une coupure au bout d'une minute, au lieu de 25 secondes.
    'exam_heartbeat_s' => (int) env('EDUFLOW_EXAM_HEARTBEAT', 10),

    // Taille d'un morceau de vidéo envoyé (B2) : sous la limite par défaut de PHP (2 Mo).
    'upload_chunk_bytes' => 1024 * 1024,

    // Dossier de ffmpeg et ffprobe, s'ils ne sont pas dans le PATH. Sans eux, les vidéos gardent une seule qualité.
    'ffmpeg_path' => env('EDUFLOW_FFMPEG_PATH'),

    // Adresses des proxys placés devant l'application (nginx, répartiteur de charge), séparées par des virgules, ou « * ».
    'trusted_proxies' => env('EDUFLOW_TRUSTED_PROXIES'),

    'locales' => ['fr', 'ar', 'en'],

    // Serveurs STUN et TURN des classes en direct. Un serveur TURN est nécessaire derrière un pare-feu strict.
    'ice_servers' => array_values(array_filter([
        ['urls' => env('EDUFLOW_STUN_URL', 'stun:stun.l.google.com:19302')],
        ['urls' => env('EDUFLOW_TURN_URL'), 'username' => env('EDUFLOW_TURN_USER'), 'credential' => env('EDUFLOW_TURN_PASSWORD')],
    ], fn (array $server) => ! empty($server['urls']))),
];
