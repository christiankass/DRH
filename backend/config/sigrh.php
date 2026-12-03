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
        // Vérification en deux étapes obligatoire pour toute permission sensible (§8) : sans elle,
        // les permissions sensibles du compte restent inactives jusqu'à l'activation.
        'mfa_required_for_sensitive' => (bool) env('AUTH_MFA_REQUIRED_FOR_SENSITIVE', true),
        // Durée de validité de l'étape « code » après le mot de passe, en minutes.
        'mfa_challenge_ttl_minutes' => (int) env('AUTH_MFA_CHALLENGE_TTL_MINUTES', 5),
        // Nom de l'émetteur affiché dans l'application d'authentification (Google Authenticator...).
        'mfa_issuer' => env('AUTH_MFA_ISSUER', 'SIGRH'),
        'mfa_recovery_codes' => 10,
        // Liens envoyés par e-mail, en minutes.
        'password_reset_ttl_minutes' => (int) env('AUTH_PASSWORD_RESET_TTL_MINUTES', 60),
        'invitation_ttl_minutes' => (int) env('AUTH_INVITATION_TTL_MINUTES', 60 * 24 * 7),
        // Politique de mot de passe (paramétrable, aucune valeur officielle imposée).
        'password_min_length' => (int) env('AUTH_PASSWORD_MIN_LENGTH', 12),
    ],

    // Requêtes API par minute et par compte connecté.
    'api_rate_per_minute' => (int) env('API_RATE_PER_MINUTE', 300),

    // Adresse de l'interface web, pour les liens envoyés par e-mail ({locale} est remplacé).
    'frontend_url' => env('SIGRH_FRONTEND_URL', 'http://localhost:3000'),

    // Gestion documentaire (M16) : disque privé, taille maximale (Ko), extensions acceptées.
    'documents' => [
        'disk' => env('DOCUMENTS_DISK', env('FILESYSTEM_DISK', 's3')),
        'max_kb' => (int) env('DOCUMENTS_MAX_KB', 20480),
        'extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'odt', 'ods', 'csv', 'txt'],
        // Alerte d'expiration : nombre de jours avant la date d'expiration.
        'expiry_warning_days' => (int) env('DOCUMENTS_EXPIRY_WARNING_DAYS', 60),
    ],

    'tenancy' => [
        'header' => 'X-Organization-Id',
        'justification_header' => 'X-Access-Justification',
    ],
];
