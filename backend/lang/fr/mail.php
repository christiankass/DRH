<?php

// Courriels envoyés par SIGRH (le texte suit la langue préférée du destinataire).
return [
    'greeting' => 'Bonjour :name,',
    'salutation' => "Cordialement,\nL'équipe SIGRH",
    'reset' => [
        'subject' => 'Réinitialisation de votre mot de passe SIGRH',
        'intro' => 'Nous avons reçu une demande de réinitialisation du mot de passe de votre compte.',
        'action' => 'Choisir un nouveau mot de passe',
        'expiry' => 'Ce lien est valable :minutes minutes et ne peut servir qu\'une fois.',
        'ignore' => 'Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message : votre mot de passe reste inchangé.',
    ],
    'invitation' => [
        'subject' => 'Votre compte SIGRH (:organization)',
        'intro' => 'Un compte SIGRH a été créé pour vous au sein de l\'institution :organization. Choisissez votre mot de passe pour l\'activer.',
        'action' => 'Activer mon compte',
        'expiry' => 'Ce lien est valable :days jour(s). Passé ce délai, demandez une nouvelle invitation à votre administrateur.',
    ],
];
