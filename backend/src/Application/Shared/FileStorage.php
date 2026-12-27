<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/** Where files lie. Every one has a place of its own, so removing one never touches another, even with the same content. */
interface FileStorage
{
    /**
     * @param resource $content
     *
     * @return array{int, string} size and SHA-256 of what was really written
     *
     * @throws DomainError when it is larger than $max or there is no space. Then nothing stays
     */
    public function save(Uuid $id, $content, int $max): array;

    /** @return resource|null null when the file is not there */
    public function open(Uuid $id);

    public function delete(Uuid $id): void;
}
