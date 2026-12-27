<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Shared\FileStorage;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Infrastructure\Mcp\ToolCaller;
use App\Domain\Actor\ActorRepository;
use App\Infrastructure\Persistence\Transfer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class AttachmentTest extends ProjectApiTestCase
{
    public function testAFileComesBackAsItWas(): void
    {
        $task = $this->task('Look', ['assignee_id' => $this->bobId]);
        $this->clear($this->bob);
        $content = random_bytes(700000);

        $file = $this->attach($task, 'План (1).png', $content, 'image/png');

        self::assertSame(['План (1).png', 'image/png', 700000, hash('sha256', $content), 'Zoë'], [$file['name'], $file['media_type'], $file['size'], $file['sha256'], $file['added_by']['name']]);
        $answer = $this->request('GET', $file['links']['content'], $this->bob);
        self::assertSame($content, self::streamed($answer));
        self::assertSame(['image/png', 'nosniff', "default-src 'none'; sandbox"], array_map($answer->headers->get(...), ['Content-Type', 'X-Content-Type-Options', 'Content-Security-Policy']));
        self::assertStringStartsWith('attachment;', (string) $answer->headers->get('Content-Disposition'), 'A browser saves it and never runs it.');
        self::assertSame([$file], $this->call(200, 'GET', '/tasks/'.$task['id'].'/attachments', $this->bob)['items']);
        self::assertSame([$file], $this->call(200, 'GET', '/tasks/'.$task['id'].'/context', $this->bob)['attachments']);
        self::assertSame(['attached'], $this->reasons($this->bob));
        self::assertSame(1, $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob)['version'], 'The task itself has not changed, so nobody gets a conflict.');
    }

    public function testWhatItIsAndHowItIsCalled(): void
    {
        $task = $this->task('Names');
        self::assertSame('passwd', $this->attach($task, '../../etc/passwd', 'x')['name']);
        self::assertSame('a.md', $this->attach($task, "C:\\docs\\a\u{202E}.md", 'x')['name'], 'Nothing invisible.');
        foreach ([['a.pdf', 'application/x-www-form-urlencoded', 'application/pdf'], ['a.bin', null, 'application/octet-stream'], ['a.txt', 'Text/HTML; charset=utf-8', 'text/html'], ['a.csv', "x\ny", 'text/csv']] as [$name, $said, $type]) {
            self::assertSame($type, $this->attach($task, $name, 'x', $said)['media_type']);
        }
        foreach (['..' => 'invalid_file_name', str_repeat('a', 256) => 'invalid_file_name'] as $name => $code) {
            self::assertSame($code, self::json($this->upload($task, $name, 'x'))['code']);
        }
        self::assertSame('form_not_accepted', self::json($this->upload($task, 'a.txt', '--x', 'multipart/form-data; boundary=x'))['code'], 'Otherwise the form itself would be saved as the file.');
        self::assertSame('empty_file', self::json($this->upload($task, 'a.txt', ''))['code']);
        self::assertSame('file_too_large', self::json($this->upload($task, 'a.txt', str_repeat('x', 1024 * 1024 + 1)))['code']);
        self::assertSame('field_required', $this->call(422, 'POST', '/tasks/'.$task['id'].'/attachments', $this->owner, [])['code']);
        self::assertSame(1024 * 1024, $this->call(200, 'GET', '', $this->owner)['limits']['file_bytes']);
    }

    public function testOnlyMembersAndOnlyTheOwnerOfAFile(): void
    {
        $task = $this->task('Whose');
        $mine = $this->attach($task, 'owner.txt', 'x');
        $bobs = $this->attach($task, 'bob.txt', 'x', token: $this->bob);
        [$stranger] = $this->join('Stranger', null);
        foreach (['', '/content'] as $path) {
            $real = $this->call(404, 'GET', '/attachments/'.$mine['id'].$path, $stranger);
            self::assertSame($real, $this->call(404, 'GET', '/attachments/01900000-0000-7000-8000-000000000001'.$path, $stranger));
        }
        $before = $this->filesOnDisk();
        self::assertSame(404, $this->upload($task, 'a.txt', 'x', token: $stranger)->getStatusCode());
        self::assertSame($before, $this->filesOnDisk(), 'A stranger does not fill the disk.');

        self::assertSame('permission_required', $this->call(403, 'DELETE', '/attachments/'.$mine['id'], $this->bob)['code']);
        $this->call(204, 'DELETE', '/attachments/'.$bobs['id'], $this->bob);
        $second = $this->attach($task, 'bob2.txt', 'x', token: $this->bob);
        $this->call(204, 'DELETE', '/attachments/'.$second['id'], $this->owner);
        $this->call(404, 'GET', '/attachments/'.$second['id'].'/content', $this->owner);
        self::assertSame($before - 1, $this->filesOnDisk(), 'What is removed is gone for good.');
        $last = \array_slice($this->events('/tasks/'.$task['id']), -1)[0];
        self::assertSame(['attachment.removed', 'project.manage', 'bob2.txt'], [$last['action'], $last['permission'], $last['changes']['name']['from']], 'And the journal knows that it was here.');
    }

    public function testSentTwiceItIsThereOnce(): void
    {
        $task = $this->task('Twice');
        $first = $this->upload($task, 'a.txt', 'same', headers: ['HTTP_IDEMPOTENCY_KEY' => 'k1']);
        $again = $this->upload($task, 'a.txt', 'same', headers: ['HTTP_IDEMPOTENCY_KEY' => 'k1']);
        self::assertSame(self::json($first), self::json($again));
        self::assertSame(409, $this->upload($task, 'a.txt', 'other', headers: ['HTTP_IDEMPOTENCY_KEY' => 'k1'])->getStatusCode());
        self::assertCount(1, $this->call(200, 'GET', '/tasks/'.$task['id'].'/attachments', $this->owner)['items']);
        self::assertSame(1, $this->filesOnDisk());
    }

    public function testALostFileIsNamedAndBreaksNothing(): void
    {
        $file = $this->attach($this->task('Lost'), 'a.txt', 'x');
        $this->service(FileStorage::class)->delete(Uuid::fromString($file['id']));

        self::assertSame('file_lost', $this->call(409, 'GET', '/attachments/'.$file['id'].'/content', $this->owner)['code']);
        self::assertSame(['a.txt'], $this->service(Transfer::class)->export(static function (): void {}));
    }

    public function testAModelReadsTextsAndSeesPictures(): void
    {
        $task = $this->task('For a model');
        $see = function (string $name, string $content, string $type) use ($task): array {
            $file = $this->attach($task, $name, $content, $type);
            $actor = $this->service(ActorRepository::class)->find(Uuid::fromString($this->bobId));

            return $this->service(ToolCaller::class)->call($actor, 'api_request', ['method' => 'GET', 'path' => $file['links']['content']]);
        };
        self::assertSame(['content' => [['type' => 'text', 'text' => 'Привет']], 'isError' => false], $see('a.log', 'Привет', 'text/plain'));
        self::assertSame(['type' => 'image', 'data' => base64_encode("\x89PNG"), 'mimeType' => 'image/png'], $see('a.png', "\x89PNG", 'image/png')['content'][0]);
        self::assertTrue($see('a.zip', "PK\0\1", 'application/zip')['isError']);
        self::assertTrue($see('a.txt', str_repeat('x', 300000), 'text/plain')['isError']);
    }

    public function testFilesMoveWithEverythingElse(): void
    {
        $content = random_bytes(1000000);
        $file = $this->attach($this->task('Moves'), 'big.bin', $content);
        $lines = [];
        self::assertSame([], $this->service(Transfer::class)->export(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        }));
        $bob = $this->bob;

        $this->clean();
        $spoiled = array_map(static fn (string $l): string => str_starts_with($l, '{"file"') ? str_replace('"data":"', '"data":"AAAA', $l) : $l, $lines);
        try {
            $this->service(Transfer::class)->import($spoiled);
            self::fail('A spoiled file must not come in.');
        } catch (DomainError $error) {
            self::assertSame('not_the_same', $error->errorCode);
        }
        self::assertSame(0, $this->filesOnDisk(), 'Nothing is left of it.');

        $this->service(Transfer::class)->import($lines);
        self::assertSame($content, self::streamed($this->request('GET', $file['links']['content'], $bob)));
    }

    protected function clean(): void
    {
        parent::clean();
        foreach ($this->paths() as $path) {
            unlink($path);
        }
    }

    /**
     * @param array<string, mixed> $task
     *
     * @return array<string, mixed>
     */
    private function attach(array $task, string $name, string $content, ?string $type = null, ?string $token = null): array
    {
        $answer = $this->upload($task, $name, $content, $type, $token);
        self::assertSame(201, $answer->getStatusCode(), (string) $answer->getContent());

        return self::json($answer);
    }

    /**
     * @param array<string, mixed>  $task
     * @param array<string, string> $headers
     */
    private function upload(array $task, string $name, string $content, ?string $type = null, ?string $token = null, array $headers = []): Response
    {
        $request = Request::create('/api/v1/tasks/'.$task['id'].'/attachments?name='.rawurlencode($name), 'POST', server: $headers + ['HTTP_AUTHORIZATION' => 'Bearer '.($token ?? $this->owner)], content: $content);
        $request->headers->set('Content-Type', $type);

        return $this->handle($request);
    }

    private static function streamed(Response $answer): string
    {
        self::assertSame(200, $answer->getStatusCode());
        ob_start();
        $answer->sendContent();

        return (string) ob_get_clean();
    }

    private function filesOnDisk(): int
    {
        return \count($this->paths());
    }

    /** @return list<string> */
    private function paths(): array
    {
        return glob(\dirname(__DIR__, 2).'/var/files-test/*/*') ?: [];
    }
}
