<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Setup\SetUpInstance;
use App\Domain\Access\AccessToken;
use App\Domain\Access\CredentialRepository;
use App\Domain\Actor\ActorRepository;
use Doctrine\DBAL\Connection;

final class AccessTest extends ApiTestCase
{
    public function testFirstTokenOpensApi(): void
    {
        $access = $this->firstAccess();
        $response = $this->request('GET', '/api/v1/me', $access->token->plain);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Zoë', (string) $response->getContent());
        $body = self::json($response);
        self::assertSame($access->actor->id()->value, $body['id']);
        self::assertSame('Zoë', $body['name']);
    }

    public function testSetupHappensOnce(): void
    {
        $this->firstAccess();

        self::assertNull(($this->service(SetUpInstance::class))('Someone else', null));
    }

    public function testWithoutValidTokenAccessIsClosed(): void
    {
        $this->firstAccess();

        foreach ([null, 'vatra_wrong'] as $token) {
            $response = $this->request('GET', '/api/v1/me', $token);
            self::assertSame(401, $response->getStatusCode());
            self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
            self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
            self::assertSame('unauthorized', self::json($response)['code']);
        }
    }

    public function testRevokedTokenStopsWorking(): void
    {
        $access = $this->firstAccess();
        $credential = $this->service(CredentialRepository::class)->findByTokenHash(AccessToken::hash($access->token->plain));
        $credential?->revoke(new \DateTimeImmutable());
        $this->flush();

        self::assertSame(401, $this->request('GET', '/api/v1/me', $access->token->plain)->getStatusCode());
    }

    public function testDisabledActorHasNoAccess(): void
    {
        $access = $this->firstAccess();
        $this->service(ActorRepository::class)->find($access->actor->id())?->disable();
        $this->flush();

        self::assertSame(401, $this->request('GET', '/api/v1/me', $access->token->plain)->getStatusCode());
    }

    public function testTokenIsNotStored(): void
    {
        $access = $this->firstAccess();
        $rows = $this->service(Connection::class)->fetchAllAssociative('SELECT * FROM credential');

        self::assertCount(1, $rows);
        self::assertStringNotContainsString($access->token->plain, json_encode($rows, \JSON_THROW_ON_ERROR));
    }

    public function testHealthIsOpenAndUnknownPathIsReadable(): void
    {
        self::assertSame(['status' => 'ok', 'database' => 'ok', 'version' => \App\Release::VERSION], self::json($this->request('GET', '/api/v1/health')));
        self::assertSame('unknown_path', self::json($this->request('GET', '/api/v1/nothing'))['code']);
    }
}
