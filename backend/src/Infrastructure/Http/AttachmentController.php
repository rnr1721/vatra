<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Task\Attachments;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Attachment;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1')]
final readonly class AttachmentController
{
    public function __construct(private Attachments $attachments, private ActorRepository $actors)
    {
    }

    #[Route('/tasks/{task}/attachments', methods: ['GET'], options: [IndexController::SUMMARY => 'Files of a task, in the order they were added.'])]
    public function list(Uuid $task, Actor $actor): ApiResponse
    {
        $files = $this->attachments->list($actor->id(), $task);
        $actors = $this->actors->findMany(array_map(static fn (Attachment $a): Uuid => $a->addedBy(), $files));

        return new ApiResponse(View::items(array_map(static fn (Attachment $a): array => View::attachment($a, $actors[$a->addedBy()->value]), $files)));
    }

    /** The file itself is the body, without a form around it: this is the shortest for a program and does not fill the memory. */
    #[Route('/tasks/{task}/attachments', methods: ['POST'], defaults: [IdempotencyListener::FILE => true], options: [IndexController::SUMMARY => 'Attach a file. Its content is the body of the request, its name goes in ?name=plan.png, its kind in the header Content-Type.'])]
    public function add(Uuid $task, Request $request, Actor $actor): ApiResponse
    {
        $name = Query::of($request, ['name'])->string('name') ?? throw new DomainError('field_required', 'Say the name of the file in the address: ?name=plan.png.');
        if (str_starts_with(strtolower((string) $request->headers->get('Content-Type')), 'multipart/')) {
            throw new DomainError('form_not_accepted', 'Send the content of the file itself as the body and not a form, with curl by --data-binary @file and not by -F.');
        }
        if ((int) $request->headers->get('Content-Length', '0') > $this->attachments->maxBytes()) {
            throw new DomainError('file_too_large', \sprintf('A file can have at most %d MB here.', intdiv($this->attachments->maxBytes(), 1024 * 1024)));
        }
        $attachment = $this->attachments->add($actor->id(), $task, $name, $request->headers->get('Content-Type'), $request->getContent(true));

        return new ApiResponse(View::attachment($attachment, $actor), 201);
    }

    #[Route('/attachments/{attachment}', methods: ['GET'], options: [IndexController::SUMMARY => 'What is known about a file.'])]
    public function get(Uuid $attachment, Actor $actor): ApiResponse
    {
        $found = $this->attachments->get($actor->id(), $attachment);

        return new ApiResponse(View::attachment($found, $this->actors->findMany([$found->addedBy()])[$found->addedBy()->value]));
    }

    #[Route('/attachments/{attachment}/content', methods: ['GET'], options: [IndexController::SUMMARY => 'The file itself.'])]
    public function content(Uuid $attachment, Actor $actor): Response
    {
        [$found, $content] = $this->attachments->open($actor->id(), $attachment);
        $ascii = trim((string) preg_replace('/[^\x20-\x7E]|[%"\\\\]/', '_', $found->name()));

        return new StreamedResponse(static function () use ($content): void {
            fpassthru($content);
            fclose($content);
        }, 200, [
            'Content-Type' => $found->mediaType(),
            'Content-Length' => (string) $found->size(),
            // Whatever is inside, a browser must only save it and never run it.
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $found->name(), $ascii),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    #[Route('/attachments/{attachment}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Remove a file for good: my own, or any if I manage the project.'])]
    public function remove(Uuid $attachment, Actor $actor): Response
    {
        $this->attachments->remove($actor->id(), $attachment);

        return new Response(status: 204);
    }
}
