<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Release;
use Doctrine\DBAL\Connection;
use Symfony\Component\Routing\Attribute\Route;

final readonly class HealthController
{
    public function __construct(private Connection $connection)
    {
    }

    #[Route('/api/v1/health', methods: ['GET'], defaults: ['_public' => true], options: [IndexController::SUMMARY => 'State of the server and its version. No token needed.'])]
    public function __invoke(): ApiResponse
    {
        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (\Throwable) {
            return new ApiResponse(['status' => 'unavailable', 'database' => 'unavailable', 'version' => Release::VERSION], 503);
        }

        return new ApiResponse(['status' => 'ok', 'database' => 'ok', 'version' => Release::VERSION]);
    }
}
