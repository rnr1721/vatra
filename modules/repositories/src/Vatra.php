<?php

declare(strict_types=1);

namespace Vatra\Repositories;

/** The module is an ordinary participant and has nothing but its token. */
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
        return Http::send($method, $this->address.'/api/v1'.$path, [
            ...(null === $this->token ? [] : ['Authorization: Bearer '.$this->token]),
            ...(null === $key ? [] : ['Idempotency-Key: '.$key]),
        ], $body)->data;
    }
}
