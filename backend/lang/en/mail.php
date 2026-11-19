<?php

// Emails sent by SIGRH (the text follows the recipient's preferred language).
return [
    'greeting' => 'Hello :name,',
    'salutation' => "Kind regards,\nThe SIGRH team",
    'reset' => [
        'subject' => 'Reset your SIGRH password',
        'intro' => 'We received a request to reset the password of your account.',
        'action' => 'Choose a new password',
        'expiry' => 'This link is valid for :minutes minutes and can only be used once.',
        'ignore' => 'If you did not make this request, ignore this message: your password stays the same.',
    ],
    'invitation' => [
        'subject' => 'Your SIGRH account (:organization)',
        'intro' => 'A SIGRH account has been created for you at :organization. Choose your password to activate it.',
        'action' => 'Activate my account',
        'expiry' => 'This link is valid for :days day(s). After that, ask your administrator for a new invitation.',
    ],
];
