<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Hands over the built page of the web board. The board itself is an ordinary client of the API. */
final readonly class BoardController
{
    public function __construct(#[Autowire('%kernel.project_dir%/public/app/index.html')] private string $page)
    {
    }

    #[Route('/', methods: ['GET'], defaults: ['_public' => true], options: [IndexController::SUMMARY => 'The web board for people. Programs start from /api/v1.'])]
    public function __invoke(): Response
    {
        $page = @file_get_contents($this->page);
        if (false === $page) {
            return new Response('The board is not built. The API is at /api/v1.', 404, ['Content-Type' => 'text/plain']);
        }

        return new Response($page, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-cache', // The files it refers to have a hash in the name and may be cached.
            // Only our own files. Someone's text in a task can never become a script.
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: blob:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
