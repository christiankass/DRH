<?php

// Messages de l'API SIGRH (codes d'erreur stables, textes traduits).
return [
    'errors' => [
        'bad_request' => 'La requête est mal formée.',
        'unauthenticated' => 'Vous devez être connecté pour accéder à cette ressource.',
        'invalid_credentials' => 'Adresse e-mail ou mot de passe incorrect.',
        'account_locked' => 'Ce compte est verrouillé après plusieurs tentatives infructueuses. Contactez votre administrateur.',
        'account_disabled' => 'Ce compte est désactivé. Contactez votre administrateur.',
        'mfa_required' => 'Ce compte exige une vérification en deux étapes, qui sera disponible prochainement.',
        'forbidden' => 'Vous n\'avez pas l\'autorisation d\'effectuer cette action.',
        'organization_forbidden' => 'Vous n\'avez pas accès à cette institution.',
        'organization_required' => 'Aucune institution active n\'est rattachée à ce compte.',
        'justification_required' => 'Un motif est obligatoire pour consulter une institution dont vous n\'êtes pas membre.',
        'not_found' => 'La ressource demandée est introuvable.',
        'method_not_allowed' => 'Cette méthode n\'est pas autorisée pour cette ressource.',
        'conflict' => 'L\'opération est en conflit avec l\'état actuel de la ressource.',
        'validation_failed' => 'Les données envoyées sont invalides.',
        'business_rule_violation' => 'L\'opération enfreint une règle de gestion.',
        'too_many_requests' => 'Trop de requêtes. Veuillez réessayer plus tard.',
        'server_error' => 'Une erreur interne est survenue. Communiquez la référence de la requête au support.',
        'service_unavailable' => 'Le service est momentanément indisponible.',
    ],
    'auth' => [
        'logged_out' => 'Vous êtes déconnecté.',
    ],
];
