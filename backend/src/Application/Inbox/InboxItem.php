<?php

declare(strict_types=1);

namespace App\Application\Inbox;

use App\Domain\Actor\Actor;
use App\Domain\Inbox\Notice;
use App\Domain\Journal\Event;

final readonly class InboxItem
{
    /** @param array{id: string, key: string, title: string}|null $task */
    public function __construct(
        public Notice $notice,
        public Event $event,
        public Actor $actor,
        public string $projectKey,
        public ?array $task,
    ) {
    }
}
