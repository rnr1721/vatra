<?php

declare(strict_types=1);

namespace Vatra\Repositories;

/** Bitbucket Cloud. Only reads. An access token of the repository needs no more than "Pull requests: Read". */
final class Bitbucket extends Provider
{
    /** Without it only open ones come. */
    private const string STATES = 'state=OPEN&state=MERGED&state=DECLINED&state=SUPERSEDED';

    protected function page(int $number, int $limit): array
    {
        $token = $this->token('BITBUCKET_TOKEN');
        $email = $this->config['email'] ?? null;
        $answer = $this->get(rtrim($this->config['api'] ?? 'https://api.bitbucket.org/2.0', '/')."/repositories/$this->repository/pullrequests?".self::STATES."&sort=-updated_on&pagelen=$limit&page=$number", [
            'Accept: application/json',
            // A token of a person goes together with their email, a token of a repository goes alone.
            ...(null === $token ? [] : ['Authorization: '.(null === $email ? 'Bearer '.$token : 'Basic '.base64_encode($email.':'.$token))]),
        ]);

        return array_map($this->pullRequest(...), $answer->data['values'] ?? throw new Refusal(0, 'gave an answer without pull requests'));
    }

    /** @param array<string, mixed> $item */
    private function pullRequest(array $item): PullRequest
    {
        $source = $item['source']['repository']['full_name'] ?? null;

        return new PullRequest(
            $item['id'],
            match (true) {
                'MERGED' === $item['state'] => 'merged',
                'OPEN' !== $item['state'] => 'closed',
                true === ($item['draft'] ?? false) => 'draft',
                default => 'open',
            },
            $item['title'],
            $item['description'] ?? $item['summary']['raw'] ?? '',
            $item['source']['branch']['name'] ?? '',
            $item['author']['display_name'] ?? $item['author']['nickname'] ?? '?',
            $item['links']['html']['href'],
            $item['updated_on'],
            null === $source || $source !== $item['destination']['repository']['full_name'],
        );
    }
}
