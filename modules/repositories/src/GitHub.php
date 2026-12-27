<?php

declare(strict_types=1);

namespace Vatra\Repositories;

/** Only reads. A token needs no more than "Pull requests: read" for this one repository. */
final class GitHub extends Provider
{
    private const int PAGE = 100;

    private readonly string $repository;
    private readonly string $address;
    private readonly ?string $token;
    /** GitHub answers "nothing has changed" by it, and such answers do not count against the limit of a token. */
    private string $tag = '';
    private string $nextTag = '';

    /** @param array<string, mixed> $config */
    public function __construct(#[\SensitiveParameter] array $config)
    {
        $repository = $config['repository'] ?? null;
        if (!\is_string($repository) || 1 !== preg_match('#^[\w.-]+/[\w.-]+$#D', $repository)) {
            throw new \InvalidArgumentException('"repository" must look like owner/name.');
        }
        $this->repository = $repository;
        $this->address = rtrim($config['api'] ?? 'https://api.github.com', '/').'/repos/'.$repository.'/pulls';
        $this->token = $config['token'] ?? (getenv('GITHUB_TOKEN') ?: null);
    }

    public function name(): string
    {
        return 'github:'.strtolower($this->repository);
    }

    public function changed(?string $since): array
    {
        $found = [];
        for ($page = 1;; ++$page) {
            $answer = $this->read($page, null === $since ? 1 : self::PAGE);
            if (304 === $answer->status) {
                return [];
            }
            if (1 === $page) {
                $this->nextTag = $answer->headers['etag'] ?? '';
            }
            foreach ($answer->data as $item) {
                if (null !== $since && $item['updated_at'] < $since) {
                    break 2;
                }
                // Something may change while we read, and then it moves to the next page and comes twice.
                $found[$item['number']] ??= $this->pullRequest($item);
            }
            if (null === $since || \count($answer->data) < self::PAGE) {
                break;
            }
        }

        return array_reverse(array_values($found));
    }

    public function finished(): void
    {
        $this->tag = $this->nextTag;
    }

    private function read(int $page, int $limit): Answer
    {
        try {
            return Http::send('GET', $this->address."?state=all&sort=updated&direction=desc&per_page=$limit&page=$page", [
                'Accept: application/vnd.github+json',
                'X-GitHub-Api-Version: 2022-11-28',
                ...(null === $this->token ? [] : ['Authorization: Bearer '.$this->token]),
                ...(1 === $page && '' !== $this->tag ? ['If-None-Match: '.$this->tag] : []),
            ]);
        } catch (Refusal $refusal) {
            throw 404 === $refusal->status
                ? new Refusal(404, 'There is no such repository, or the token may not see it', $refusal->wait)
                : $refusal;
        }
    }

    /** @param array<string, mixed> $item */
    private function pullRequest(array $item): PullRequest
    {
        return new PullRequest(
            $item['number'],
            match (true) {
                null !== $item['merged_at'] => 'merged',
                'closed' === $item['state'] => 'closed',
                true === ($item['draft'] ?? false) => 'draft',
                default => 'open',
            },
            $item['title'],
            $item['body'] ?? '',
            $item['head']['ref'],
            $item['user']['login'] ?? 'ghost',
            $item['html_url'],
            $item['updated_at'],
            ($item['head']['repo']['id'] ?? null) !== $item['base']['repo']['id'],
        );
    }
}
