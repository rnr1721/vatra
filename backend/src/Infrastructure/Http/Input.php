<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Symfony\Component\HttpFoundation\Request;

/** Request body with strict types. A misspelled field is an error, not something to ignore silently. */
final readonly class Input
{
    /** @param array<string, mixed> $data */
    private function __construct(private array $data)
    {
    }

    /** @param list<string> $allowed */
    public static function of(Request $request, array $allowed): self
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            throw new DomainError('invalid_json', 'The request body must be a JSON object.');
        }
        foreach (array_keys($data) as $field) {
            if (!\in_array((string) $field, $allowed, true)) {
                throw new DomainError('unknown_field', \sprintf('Unknown field "%s". Allowed: %s.', $field, implode(', ', $allowed)));
            }
        }

        return new self($data);
    }

    public function has(string $field): bool
    {
        return \array_key_exists($field, $this->data);
    }

    public function string(string $field): string
    {
        return $this->optionalString($field) ?? throw new DomainError('field_required', \sprintf('The field "%s" is required.', $field));
    }

    public function optionalString(string $field): ?string
    {
        $value = $this->data[$field] ?? null;
        if (null !== $value && !\is_string($value)) {
            throw $this->wrongType($field, 'a string');
        }

        return $value;
    }

    public function bool(string $field, ?bool $default = null): bool
    {
        $value = $this->data[$field] ?? $default ?? throw new DomainError('field_required', \sprintf('The field "%s" is required.', $field));

        return \is_bool($value) ? $value : throw $this->wrongType($field, 'true or false');
    }

    public function int(string $field): int
    {
        return $this->optionalInt($field) ?? throw new DomainError('field_required', \sprintf('The field "%s" is required.', $field));
    }

    public function optionalInt(string $field): ?int
    {
        $value = $this->data[$field] ?? null;

        return null === $value || \is_int($value) ? $value : throw $this->wrongType($field, 'a whole number');
    }

    public function optionalUuid(string $field): ?Uuid
    {
        $value = $this->optionalString($field);

        return null === $value ? null : Uuid::fromString($value);
    }

    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T
     */
    public function enum(string $field, string $enum): \BackedEnum
    {
        return $enum::tryFrom($this->string($field)) ?? throw $this->wrongType($field, 'one of: '.implode(', ', array_column($enum::cases(), 'value')));
    }

    /** @return list<string> */
    public function strings(string $field): array
    {
        $value = $this->data[$field] ?? throw new DomainError('field_required', \sprintf('The field "%s" is required.', $field));
        if (!\is_array($value) || !array_is_list($value) || $value !== array_filter($value, \is_string(...))) {
            throw $this->wrongType($field, 'a list of strings');
        }

        return $value;
    }

    /** @return array<string, mixed> empty when the field is not sent */
    public function object(string $field): array
    {
        $value = $this->data[$field] ?? [];

        return \is_array($value) && ([] === $value || !array_is_list($value)) ? $value : throw $this->wrongType($field, 'an object');
    }

    /** @return array<string, string> empty when the field is not sent */
    public function stringMap(string $field): array
    {
        $value = $this->object($field);

        return $value === array_filter($value, \is_string(...)) ? $value : throw $this->wrongType($field, 'an object with texts');
    }

    /** @return list<Uuid> */
    public function uuids(string $field): array
    {
        return array_map(Uuid::fromString(...), $this->strings($field));
    }

    private function wrongType(string $field, string $expected): DomainError
    {
        return new DomainError('invalid_field', \sprintf('The field "%s" must be %s.', $field, $expected));
    }
}
