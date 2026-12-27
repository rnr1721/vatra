<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\Uuid;

/** What is known about files. The files themselves are in the FileStorage. */
interface AttachmentRepository
{
    public function add(Attachment $attachment): void;

    public function remove(Attachment $attachment): void;

    public function find(Uuid $id): ?Attachment;

    /** @return list<Attachment> ordered by id */
    public function ofTask(Uuid $task): array;
}
