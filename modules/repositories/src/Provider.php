<?php

declare(strict_types=1);

namespace Vatra\Repositories;

/** A pull request in words that do not depend on where the code lives. */
final readonly class PullRequest
{
    public const array STATES = ['draft', 'open', 'merged', 'closed'];

    /**
     * @param string $state     one of STATES, "closed" means without merging
     * @param string $updatedAt any text that grows with time
     * @param bool   $isForeign comes from a copy of the repository, so its author may be anyone at all
     */
    public function __construct(
        public int $number,
        public string $state,
        public string $title,
        public string $text,
        public string $branch,
        public string $author,
        public string $url,
        public string $updatedAt,
        public bool $isForeign,
    ) {
    }
}

/** A place where code lives. To add one, write a class like GitHub or Bitbucket and name it in open(). */
abstract class Provider
{
    /** How many pull requests it gives at once at most. */
    protected const int PAGE = 50;

    protected readonly string $repository;

    /** @param array<string, mixed> $config */
    public function __construct(#[\SensitiveParameter] protected readonly array $config)
    {
        $repository = $config['repository'] ?? null;
        if (!\is_string($repository) || 1 !== preg_match('#^[\w.-]+/[\w.-]+$#D', $repository)) {
            throw new \InvalidArgumentException('"repository" must look like owner/name.');
        }
        $this->repository = $repository;
    }

    /** @param array<string, mixed> $config */
    final public static function open(#[\SensitiveParameter] array $config): self
    {
        return match ($config['provider'] ?? '') {
            'github' => new GitHub($config),
            'bitbucket' => new Bitbucket($config),
            default => throw new \InvalidArgumentException('"provider" must be github or bitbucket.'),
        };
    }

    /** Never changes: the memory of the module is kept under it. */
    final public function name(): string
    {
        return $this->config['provider'].':'.strtolower($this->repository);
    }

    /** How people write it. */
    final public function repository(): string
    {
        return $this->repository;
    }

    /**
     * @param string|null $since updatedAt of the last one that is known, null to get only the newest one
     *
     * @return list<PullRequest> changed at that time or later, oldest first
     */
    final public function changed(?string $since): array
    {
        $found = [];
        for ($number = 1;; ++$number) {
            $page = $this->page($number, null === $since ? 1 : static::PAGE);
            foreach ($page as $pull) {
                if (null !== $since && $pull->updatedAt < $since) {
                    break 2;
                }
                // Something may change while we read, and then the others move to the next page and come twice.
                $found[$pull->number] ??= $pull;
            }
            if (null === $since || \count($page) < static::PAGE) {
                break;
            }
        }

        return array_reverse(array_values($found));
    }

    /** Everything from changed() has been dealt with. Until then the same must come again. */
    public function finished(): void
    {
    }

    /**
     * Pull requests in every state, the last changed first. Pages begin with 1. Nothing may be returned if nothing has changed at all.
     *
     * @return list<PullRequest>
     */
    abstract protected function page(int $number, int $limit): array;

    /** @param list<string> $headers */
    final protected function get(string $url, array $headers): Answer
    {
        try {
            return Http::send('GET', $url, $headers);
        } catch (Refusal $refusal) {
            throw 404 === $refusal->status
                ? new Refusal(404, 'There is no such repository, or the token may not see it', $refusal->wait)
                : $refusal;
        }
    }

    final protected function token(string $environment): ?string
    {
        return $this->config['token'] ?? (getenv($environment) ?: null);
    }
}
