<?php

declare(strict_types=1);

namespace Vatra\Repositories;

/** What must survive a restart. Every change is written at once and in one move, so that a crash cannot spoil the file. */
final class State
{
    /** @var array<string, mixed> */
    private array $data;

    public function __construct(private readonly string $file)
    {
        $this->data = json_decode((string) @file_get_contents($file), true) ?? [];
    }

    public function token(): ?string
    {
        return $this->data['token'] ?? null;
    }

    public function joined(#[\SensitiveParameter] string $token): void
    {
        $this->data['token'] = $token;
        $this->write();
    }

    /** The time of the last change of the repository that has been dealt with, null for one that is new here. */
    public function since(string $repository): ?string
    {
        return $this->data['since'][$repository] ?? null;
    }

    /** What was the last thing said in this task about this pull request. */
    public function said(string $repository, int $number, string $task): ?string
    {
        return $this->data['said'][$repository][$number][$task][0] ?? null;
    }

    /** Several things may happen in one second, so the time alone does not tell what is known. */
    public function isKnown(string $repository, PullRequest $pull): bool
    {
        return $pull->updatedAt === $this->since($repository) && \in_array($pull->number.' '.$pull->state, $this->data['then'][$repository] ?? [], true);
    }

    /** From now on, in a repository without a single pull request. */
    public function begin(string $repository): void
    {
        $this->data['since'][$repository] = '';
        $this->write();
    }

    /** @param array<string, array{string, bool}> $said task => what was said, and whether the pull request does this task or only mentions it */
    public function done(string $repository, PullRequest $pull, array $said = []): void
    {
        if ([] !== $said) {
            $this->data['said'][$repository][$pull->number] = $said + ($this->data['said'][$repository][$pull->number] ?? []);
        }
        if ($pull->updatedAt !== $this->since($repository)) {
            $this->data['since'][$repository] = $pull->updatedAt;
            $this->data['then'][$repository] = [];
        }
        $this->data['then'][$repository][] = $pull->number.' '.$pull->state;
        $this->write();
    }

    /** How many other pull requests that do the same task are still open, in all repositories. */
    public function othersOpen(string $repository, int $number, string $task): int
    {
        $count = 0;
        foreach ($this->data['said'] ?? [] as $name => $numbers) {
            foreach ($numbers as $other => $tasks) {
                [$state, $doesIt] = $tasks[$task] ?? ['', false];
                $count += (int) ($doesIt && \in_array($state, ['draft', 'open'], true) && ($name !== $repository || $other !== $number));
            }
        }

        return $count;
    }

    private function write(): void
    {
        file_put_contents($this->file.'.new', '');
        chmod($this->file.'.new', 0600);
        file_put_contents($this->file.'.new', json_encode($this->data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
        rename($this->file.'.new', $this->file);
    }
}
