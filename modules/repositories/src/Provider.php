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

/** A place where code lives. To add one, write a class like GitHub and name it in open(). */
abstract class Provider
{
    /** @param array<string, mixed> $config */
    final public static function open(array $config): self
    {
        return match ($config['provider'] ?? '') {
            'github' => new GitHub($config),
            default => throw new \InvalidArgumentException('"provider" must be github.'),
        };
    }

    /** Never changes: the memory of the module is kept under it. */
    abstract public function name(): string;

    /**
     * @param string|null $since updatedAt of the last one that is known, null to get only the newest one
     *
     * @return list<PullRequest> changed at that time or later, oldest first
     */
    abstract public function changed(?string $since): array;

    /** Everything from changed() has been dealt with. Until then the same must come again. */
    public function finished(): void
    {
    }
}
