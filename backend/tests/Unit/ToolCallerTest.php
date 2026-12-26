<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Actor\Actor;
use App\Domain\Shared\Uuid;
use App\Infrastructure\Mcp\ToolCaller;
use App\Infrastructure\Mcp\Toolbox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ToolCallerTest extends TestCase
{
    /** Without its own body Symfony gives the inner request the body of the outer one, the whole JSON-RPC message. */
    #[TestWith(['POST'])]
    #[TestWith(['DELETE'])]
    #[TestWith(['GET'])]
    public function testInnerRequestNeverReadsTheOuterBody(string $method): void
    {
        $kernel = new class implements HttpKernelInterface {
            public ?string $source = null;

            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                $this->source = stream_get_meta_data($request->getContent(true))['uri'];

                return new Response();
            }
        };
        $now = new \DateTimeImmutable();
        $ada = new Actor(Uuid::generate($now), 'Ada', null, $now);
        (new ToolCaller($kernel, new Toolbox()))->call($ada, 'api_request', ['method' => $method, 'path' => '/api/v1/me']);

        self::assertNotNull($kernel->source);
        self::assertNotSame('php://input', $kernel->source);
    }
}
