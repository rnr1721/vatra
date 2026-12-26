<?php

declare(strict_types=1);

namespace Vatra\Assistant;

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

    public function me(): string
    {
        return $this->data['me'];
    }

    public function name(): string
    {
        return $this->data['name'];
    }

    public function joined(#[\SensitiveParameter] string $token, string $me, string $name): void
    {
        $this->data = ['token' => $token, 'me' => $me, 'name' => $name];
        $this->write();
    }

    public function get(string $kind, string $id): mixed
    {
        return $this->data[$kind][$id] ?? null;
    }

    public function put(string $kind, string $id, mixed $value): void
    {
        $this->data[$kind][$id] = $value;
        $this->write();
    }

    public function forget(string $kind, string $id): void
    {
        if (isset($this->data[$kind][$id])) {
            unset($this->data[$kind][$id]);
            $this->write();
        }
    }

    private function write(): void
    {
        file_put_contents($this->file.'.new', '');
        chmod($this->file.'.new', 0600);
        file_put_contents($this->file.'.new', json_encode($this->data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION));
        rename($this->file.'.new', $this->file);
    }
}
