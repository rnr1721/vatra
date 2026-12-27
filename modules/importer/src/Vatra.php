<?php

declare(strict_types=1);

namespace Vatra\Importer;

/** The module is an ordinary participant and has nothing but its token. It is in no hurry, so it waits when asked to. */
final readonly class Vatra
{
    public function __construct(private string $address, #[\SensitiveParameter] private ?string $token)
    {
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    public function call(string $method, string $path, ?array $body = null, ?string $key = null): array
    {
        return patiently('Vatra', fn (): Answer => Http::send($method, $this->address.'/api/v1'.$path, [
            ...(null === $this->token ? [] : ['Authorization: Bearer '.$this->token]),
            ...(null === $key ? [] : ['Idempotency-Key: '.$key]),
        ], $body))->data;
    }

    public function attach(string $task, File $file, string $content): void
    {
        patiently('Vatra', fn (): Answer => Http::send('POST', $this->address."/api/v1/tasks/$task/attachments?name=".rawurlencode($file->name), [
            'Authorization: Bearer '.$this->token,
            'Content-Type: '.$file->mediaType,
            'Idempotency-Key: import-'.hash('sha256', $task.$file->id.hash('sha256', $content)),
        ], $content));
    }

    /** @return iterable<array<string, mixed>> */
    public function all(string $path): iterable
    {
        $after = '';
        do {
            $page = $this->call('GET', $path.(str_contains($path, '?') ? '&' : '?').'limit=200'.$after);
            yield from $page['items'];
            $after = '&after='.$page['next'];
        } while (null !== $page['next']);
    }

    /**
     * Changes a task, whoever else is changing it at the moment.
     *
     * @param array<string, mixed> $change
     */
    public function change(string $task, array $change): void
    {
        for ($try = 1;; ++$try) {
            $version = $this->call('GET', '/tasks/'.$task)['version'];
            try {
                $this->call('PATCH', '/tasks/'.$task, ['version' => $version] + $change);

                return;
            } catch (Refusal $refusal) {
                if ('version_conflict' !== $refusal->reason || 5 === $try) {
                    throw $refusal;
                }
            }
        }
    }
}
