<?php

declare(strict_types=1);

namespace Vatra\Importer;

/** The token and what has been begun but not finished. What is already here is asked from Vatra itself, so a lost file does no harm. */
final class State
{
    /** @var array{token?: string, unfinished?: array<string, array{parent: string|null, assignee: string|null}>} */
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

    /** Written before the task is created: if the program stops in between, it still knows what is left to do. */
    public function begin(string $key, ?string $parent, ?string $assignee): void
    {
        $this->data['unfinished'][$key] = ['parent' => $parent, 'assignee' => $assignee];
        $this->write();
    }

    /** @return array{parent: string|null, assignee: string|null}|null */
    public function unfinished(string $key): ?array
    {
        return $this->data['unfinished'][$key] ?? null;
    }

    /** @return array<string, array{parent: string|null, assignee: string|null}> */
    public function allUnfinished(): array
    {
        return $this->data['unfinished'] ?? [];
    }

    public function finish(string $key): void
    {
        unset($this->data['unfinished'][$key]);
        $this->write();
    }

    private function write(): void
    {
        file_put_contents($this->file.'.new', '');
        chmod($this->file.'.new', 0600);
        file_put_contents($this->file.'.new', json_encode($this->data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
        rename($this->file.'.new', $this->file);
    }
}
