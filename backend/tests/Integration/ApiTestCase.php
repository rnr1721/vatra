<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Setup\FirstAccess;
use App\Application\Setup\SetUpInstance;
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
        $connection = $this->service(Connection::class);
        $connection->executeStatement('DELETE FROM credential');
        $connection->executeStatement('DELETE FROM actor');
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

    protected function flush(): void
    {
        $em = $this->service(EntityManagerInterface::class);
        $em->flush();
        $em->clear();
    }

    protected function request(string $method, string $path, ?string $token = null): Response
    {
        $request = Request::create($path, $method);
        if (null !== $token) {
            $request->headers->set('Authorization', 'Bearer '.$token);
        }

        return $this->kernel->handle($request);
    }

    /** @return array<string, mixed> */
    protected static function json(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
