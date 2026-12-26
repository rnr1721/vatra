<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Task\Comments;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Comment;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1')]
final readonly class CommentController
{
    public function __construct(private Comments $comments, private ActorRepository $actors)
    {
    }

    #[Route('/tasks/{task}/comments', methods: ['GET'], options: [IndexController::SUMMARY => 'Comments on a task, oldest first.'])]
    public function list(Uuid $task, Request $request, Actor $actor): ApiResponse
    {
        $query = Query::of($request, ['limit', 'after']);
        $limit = $query->limit();
        $comments = $this->comments->list($actor->id(), $task, $limit + 1, $query->uuid('after'));
        $authors = $this->actors->findMany(array_map(static fn (Comment $c): Uuid => $c->authorId(), $comments));

        return new ApiResponse(View::page(
            $comments,
            $limit,
            static fn (Comment $c): array => View::comment($c, $authors[$c->authorId()->value]),
            static fn (Comment $c): string => $c->id()->value,
        ));
    }

    #[Route('/tasks/{task}/comments', methods: ['POST'], options: [IndexController::SUMMARY => 'Write a comment. With mentions, a list of member ids, they will notice it for sure.'])]
    public function add(Uuid $task, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['body', 'mentions']);
        $comment = $this->comments->add($actor->id(), $task, $input->string('body'), $input->has('mentions') ? $input->uuids('mentions') : []);

        return new ApiResponse(View::comment($comment, $actor), 201);
    }

    #[Route('/comments/{comment}', methods: ['PATCH'], options: [IndexController::SUMMARY => 'Edit my own comment.'])]
    public function edit(Uuid $comment, Request $request, Actor $actor): ApiResponse
    {
        $body = Input::of($request, ['body'])->string('body');

        return new ApiResponse(View::comment($this->comments->edit($actor->id(), $comment, $body), $actor));
    }
}
