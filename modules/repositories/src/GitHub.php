<?php

declare(strict_types=1);

namespace Vatra\Repositories;

/** Only reads. A token needs no more than "Pull requests: read" for this one repository. */
final class GitHub extends Provider
{
    protected const int PAGE = 100;

    /** GitHub answers "nothing has changed" by it, and such answers do not count against the limit of a token. */
    private string $tag = '';
    private string $nextTag = '';

    public function finished(): void
    {
        $this->tag = $this->nextTag;
    }

    protected function page(int $number, int $limit): array
    {
        $token = $this->token('GITHUB_TOKEN');
        $answer = $this->get(rtrim($this->config['api'] ?? 'https://api.github.com', '/')."/repos/$this->repository/pulls?state=all&sort=updated&direction=desc&per_page=$limit&page=$number", [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
            ...(null === $token ? [] : ['Authorization: Bearer '.$token]),
            ...(1 === $number && '' !== $this->tag ? ['If-None-Match: '.$this->tag] : []),
        ]);
        if (1 === $number && 304 !== $answer->status) {
            $this->nextTag = $answer->headers['etag'] ?? '';
        }

        return array_map($this->pullRequest(...), $answer->data);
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
