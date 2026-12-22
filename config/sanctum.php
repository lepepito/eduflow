<?php

return [
    // L'API n'accepte que des jetons : la session du site n'y donne pas accès, et le CSRF n'y a donc pas prise.
    'stateful' => [],
    'guard' => [],

    // Chaque jeton porte sa propre date de fin (voir TokenController).
    'expiration' => null,

    // Un jeton publié par erreur se reconnaît à ce préfixe.
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'edu_'),
];
