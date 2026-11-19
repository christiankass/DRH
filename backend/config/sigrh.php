<?php

return [
    // Dossier des fichiers SQL du MPD exécutés par les migrations (source de vérité).
    'schema_path' => env('SIGRH_SCHEMA_PATH', base_path('../database/schema')),

    // Langues supportées ; la première est la langue par défaut et de repli.
    'locales' => ['fr', 'en'],
    'default_locale' => 'fr',

    'auth' => [
        // Verrouillage du compte après N échecs consécutifs (RG sécurité §8).
        'max_failed_attempts' => (int) env('AUTH_MAX_FAILED_ATTEMPTS', 5),
        // Durée de vie d'un jeton d'accès, en minutes (déconnexion automatique §8.10).
        'token_ttl_minutes' => (int) env('AUTH_TOKEN_TTL_MINUTES', 480),
    ],

    'tenancy' => [
        'header' => 'X-Organization-Id',
        'justification_header' => 'X-Access-Justification',
    ],
];
