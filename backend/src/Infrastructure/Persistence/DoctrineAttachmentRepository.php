<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\Uuid;
use App\Domain\Task\Attachment;
use App\Domain\Task\AttachmentRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAttachmentRepository implements AttachmentRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function add(Attachment $attachment): void
    {
        $this->em->persist($attachment);
    }

    public function remove(Attachment $attachment): void
    {
        $this->em->remove($attachment);
    }

    public function find(Uuid $id): ?Attachment
    {
        // Always from the database: someone may have removed it a moment ago.
        return $this->em->getRepository(Attachment::class)->findOneBy(['id' => $id]);
    }

    public function ofTask(Uuid $task): array
    {
        return $this->em->getRepository(Attachment::class)->findBy(['taskId' => $task], ['id' => 'ASC']);
    }
}
