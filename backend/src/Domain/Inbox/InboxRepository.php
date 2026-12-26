<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

use App\Domain\Shared\Uuid;

interface InboxRepository
{
    public function add(Notice $notice): void;

    /** @return list<Notice> oldest first, only from projects where the actor still is */
    public function unread(Uuid $actor, ?Uuid $project, int $limit, ?Uuid $after): array;

    public function count(Uuid $actor, ?Uuid $project): int;

    /**
     * Notices of other actors are not touched.
     *
     * @param list<Uuid> $ids
     */
    public function read(Uuid $actor, array $ids): void;

    /**
     * Nobody has to act on this subject any more.
     *
     * @param Uuid|null $actor only this one has nothing more to do
     */
    public function settle(Uuid $subject, Reason $reason, ?Uuid $actor = null): void;

    public function forget(Uuid $actor, Uuid $project): void;
}
