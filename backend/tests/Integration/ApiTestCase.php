<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Setup\FirstAccess;
use App\Application\Setup\SetUpInstance;
use App\Application\Setup\WorkspaceCreation;
use App\Domain\Shared\Uuid;
use App\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class ApiTestCase extends TestCase
{
    private Kernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = new Kernel('test', false);
        $this->kernel->boot();
        $this->clean();
    }

    protected function clean(): void
    {
        $connection = $this->service(Connection::class);
        // Children first, foreign keys are on.
        foreach (['idempotency_key', 'inbox', 'event', 'approval', 'project_rule', 'decision', 'task_attachment', 'task_comment', 'task_field_value', 'task', 'project_field', 'project_status', 'project_member', 'project_role', 'invitation', 'project', 'workspace_event', 'workspace_member', 'workspace', 'credential', 'actor'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }

    protected function tearDown(): void
    {
        $this->service(Connection::class)->close();
        $this->kernel->shutdown();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    protected function service(string $id): object
    {
        /** @var ContainerInterface $container */
        $container = $this->kernel->getContainer()->get('test.service_container');

        return $container->get($id);
    }

    protected function firstAccess(): FirstAccess
    {
        return ($this->service(SetUpInstance::class))('Zoë', 'agent') ?? throw new \LogicException('The system is already set up.');
    }

    protected function allowCreatingWorkspaces(string $actor): void
    {
        ($this->service(WorkspaceCreation::class))->set(Uuid::fromString($actor), true);
    }

    protected function flush(): void
    {
        $em = $this->service(EntityManagerInterface::class);
        $em->flush();
        $em->clear();
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $headers
     */
    protected function request(string $method, string $path, ?string $token = null, ?array $body = null, array $headers = []): Response
    {
        $request = Request::create($path, $method, content: null === $body ? null : json_encode((object) $body, \JSON_THROW_ON_ERROR));
        $request->headers->add($headers);
        if (null !== $token) {
            $request->headers->set('Authorization', 'Bearer '.$token);
        }

        return $this->handle($request);
    }

    protected function handle(Request $request): Response
    {
        return $this->kernel->handle($request);
    }

    /**
     * Sends a request, checks the status and returns the body.
     *
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    protected function call(int $status, string $method, string $path, string $token, ?array $body = null): array
    {
        $response = $this->request($method, '/api/v1'.$path, $token, $body);
        self::assertSame($status, $response->getStatusCode(), $method.' '.$path.': '.$response->getContent());

        return 204 === $status ? [] : self::json($response);
    }

    /** @return array<string, mixed> */
    protected static function json(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
