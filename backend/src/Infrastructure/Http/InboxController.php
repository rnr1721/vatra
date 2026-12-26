<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Inbox\Inbox;
use App\Application\Inbox\InboxItem;
use App\Domain\Actor\Actor;
use App\Domain\Shared\DomainError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/inbox')]
final readonly class InboxController
{
    private const int MAX_AT_ONCE = 200;

    public function __construct(private Inbox $inbox)
    {
    }

    #[Route('', methods: ['GET'], options: [IndexController::SUMMARY => 'What is new and concerns me, oldest first: I was assigned, mentioned, my word is needed, my request is answered and so on. It stays here until I mark it as read. Filter: project. Pages: limit, after.'])]
    public function unread(Request $request, Actor $actor): ApiResponse
    {
        $query = Query::of($request, ['project', 'limit', 'after']);
        $limit = $query->limit();
        $project = $query->uuid('project');
        $items = $this->inbox->unread($actor->id(), $project, $limit + 1, $query->uuid('after'));

        return new ApiResponse(View::page($items, $limit, View::inboxItem(...), static fn (InboxItem $i): string => $i->notice->id()->value)
            + ['unread' => $this->inbox->count($actor->id(), $project)]);
    }

    /** By ids and not "everything", because something new may come between looking and marking. */
    #[Route('/read', methods: ['POST'], options: [IndexController::SUMMARY => 'Mark as read what I have dealt with: ids from the inbox. Safe to repeat.'])]
    public function read(Request $request, Actor $actor): ApiResponse
    {
        $ids = Input::of($request, ['ids'])->uuids('ids');
        if ([] === $ids || \count($ids) > self::MAX_AT_ONCE) {
            throw new DomainError('invalid_field', \sprintf('Send from 1 to %d ids.', self::MAX_AT_ONCE));
        }
        $this->inbox->read($actor->id(), $ids);

        return new ApiResponse(['unread' => $this->inbox->count($actor->id(), null)]);
    }
}
