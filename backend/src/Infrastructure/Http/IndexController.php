<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Task\Attachments;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;

/** Where everything is. Built from the routes themselves, so it cannot differ from what really works. */
final readonly class IndexController
{
    /** Route option with one sentence about what the path does. */
    public const string SUMMARY = 'summary';

    public function __construct(private RouterInterface $router, private Attachments $attachments)
    {
    }

    #[Route('/api/v1', methods: ['GET'], defaults: ['_public' => true], options: [self::SUMMARY => 'This list. No token needed.'])]
    public function __invoke(): ApiResponse
    {
        $paths = [];
        foreach ($this->router->getRouteCollection() as $route) {
            foreach ($route->getMethods() as $method) {
                $paths[] = ['method' => $method, 'path' => $route->getPath(), 'summary' => $route->getOption(self::SUMMARY)];
            }
        }
        usort($paths, static fn (array $a, array $b): int => [$a['path'], $a['method']] <=> [$b['path'], $b['method']]);

        return new ApiResponse([
            'name' => 'Vatra',
            'authorization' => 'Authorization: Bearer <token>',
            'start_with' => ['/api/v1/me', '/api/v1/inbox', '/api/v1/projects', '/api/v1/tasks?assignee=me', '/api/v1/approvals?waiting_for=me', '/api/v1/decisions?waiting_for=me'],
            'limits' => ['file_bytes' => $this->attachments->maxBytes()],
            'paths' => $paths,
        ]);
    }
}
