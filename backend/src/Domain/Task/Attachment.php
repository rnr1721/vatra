<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/** A file that belongs to a task. It never changes: a new version is a new file, and the old one may be removed. */
class Attachment
{
    private const int MAX_NAME = 255;
    private const string UNKNOWN = 'application/octet-stream';
    /** For those who send a file without saying what it is, as curl does. */
    private const array BY_ENDING = [
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'pdf' => 'application/pdf',
        'txt' => 'text/plain', 'log' => 'text/plain', 'md' => 'text/markdown', 'csv' => 'text/csv', 'json' => 'application/json', 'zip' => 'application/zip',
    ];

    private string $name;
    private string $mediaType;

    public function __construct(
        private Uuid $id,
        private Uuid $taskId,
        private Uuid $addedBy,
        string $name,
        ?string $mediaType,
        private int $size,
        private string $sha256,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->name = self::cleanName($name);
        $this->mediaType = self::typeOf($this->name, $mediaType);
        if (0 === $size) {
            throw new DomainError('empty_file', 'The file is empty. Send its content as the body of the request, with curl by --data-binary @file.');
        }
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function taskId(): Uuid
    {
        return $this->taskId;
    }

    public function addedBy(): Uuid
    {
        return $this->addedBy;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** What whoever sent it says it is. Nobody has checked this, so it must never decide what a browser does with it. */
    public function mediaType(): string
    {
        return $this->mediaType;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function sha256(): string
    {
        return $this->sha256;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** Only the last part of a path, and nothing invisible. */
    public static function cleanName(string $name): string
    {
        if (!mb_check_encoding($name, 'UTF-8')) {
            throw new DomainError('invalid_file_name', 'The name of the file must be in UTF-8.');
        }
        $name = trim((string) preg_replace('/[\p{C}]+/u', '', (string) preg_replace('#^.*[/\\\\]#su', '', $name)));
        if (\in_array($name, ['', '.', '..'], true) || mb_strlen($name) > self::MAX_NAME) {
            throw new DomainError('invalid_file_name', \sprintf('The name of the file must be 1 to %d characters long.', self::MAX_NAME));
        }

        return $name;
    }

    private static function typeOf(string $name, ?string $said): string
    {
        $said = strtolower(trim(explode(';', $said ?? '')[0]));
        // A form is what curl calls everything when nobody tells it otherwise.
        if (\strlen($said) <= 100 && 1 === preg_match('#^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*$#D', $said) && !\in_array($said, [self::UNKNOWN, 'application/x-www-form-urlencoded'], true)) {
            return $said;
        }

        return self::BY_ENDING[strtolower(pathinfo($name, \PATHINFO_EXTENSION))] ?? self::UNKNOWN;
    }
}
