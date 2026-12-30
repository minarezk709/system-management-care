<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exceptions;

use RuntimeException;

class DomainException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'DOMAIN_RULE_VIOLATION',
        public readonly int $httpStatus = 422,
    ) {
        parent::__construct($message);
    }
}
