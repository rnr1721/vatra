<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** A domain rule was broken. The code is stable: clients rely on it to decide what to do. */
final class DomainError extends \DomainException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ErrorKind $kind = ErrorKind::Invalid,
        /** Seconds after which the same may work. */
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function forbidden(string $errorCode, string $message): self
    {
        return new self($errorCode, $message, ErrorKind::Forbidden);
    }

    public static function notFound(string $what): self
    {
        return new self('not_found', \sprintf('%s not found.', $what), ErrorKind::NotFound);
    }

    public static function tooMany(string $errorCode, string $message, int $retryAfter): self
    {
        return new self($errorCode, $message, ErrorKind::TooMany, $retryAfter);
    }

    public static function conflict(string $errorCode, string $message): self
    {
        return new self($errorCode, $message, ErrorKind::Conflict);
    }
}
