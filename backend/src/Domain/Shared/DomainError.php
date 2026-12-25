<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** A domain rule was broken. The code is stable: clients rely on it to decide what to do. */
final class DomainError extends \DomainException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
