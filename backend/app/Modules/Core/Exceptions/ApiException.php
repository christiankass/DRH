<?php

namespace App\Modules\Core\Exceptions;

use RuntimeException;

/**
 * Erreur d'API avec un code stable et un message traduit (lang/{fr,en}/api.php, clé errors.<code>).
 */
class ApiException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        public readonly array $errors = [],
    ) {
        parent::__construct($errorCode);
    }

    public static function make(string $code, int $status, array $errors = []): self
    {
        return new self($code, $status, $errors);
    }
}
