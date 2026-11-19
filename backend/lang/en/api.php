<?php

// SIGRH API messages (stable error codes, translated texts).
return [
    'errors' => [
        'bad_request' => 'The request is malformed.',
        'unauthenticated' => 'You must be signed in to access this resource.',
        'invalid_credentials' => 'Incorrect email address or password.',
        'account_locked' => 'This account is locked after several failed attempts. Please contact your administrator.',
        'account_disabled' => 'This account is disabled. Please contact your administrator.',
        'mfa_required' => 'This account requires two-step verification, which will be available soon.',
        'forbidden' => 'You are not allowed to perform this action.',
        'organization_forbidden' => 'You do not have access to this institution.',
        'organization_required' => 'No active institution is linked to this account.',
        'justification_required' => 'A reason is required to access an institution you are not a member of.',
        'not_found' => 'The requested resource could not be found.',
        'method_not_allowed' => 'This method is not allowed for this resource.',
        'conflict' => 'The operation conflicts with the current state of the resource.',
        'validation_failed' => 'The submitted data is invalid.',
        'business_rule_violation' => 'The operation breaks a business rule.',
        'too_many_requests' => 'Too many requests. Please try again later.',
        'server_error' => 'An internal error occurred. Please give the request reference to support.',
        'service_unavailable' => 'The service is temporarily unavailable.',
    ],
    'auth' => [
        'logged_out' => 'You have been signed out.',
    ],
];
