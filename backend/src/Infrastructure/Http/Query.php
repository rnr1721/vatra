<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Symfony\Component\HttpFoundation\Request;

/** Query string with the same strictness as the body: a misspelled filter must not silently return everything. */
final readonly class Query
{
    /** The only parameter with a structure: fields[priority]=High, fields[due_date][to]=2026-12-31. */
    public const string FIELDS = 'fields';

    private const int DEFAULT_LIMIT = 50;
    private const int MAX_LIMIT = 200;

    /** @param array<string, mixed> $data */
    private function __construct(private array $data)
    {
    }

    /** @param list<string> $allowed */
    public static function of(Request $request, array $allowed): self
    {
        $data = $request->query->all();
        foreach ($data as $name => $value) {
            if (!\in_array((string) $name, $allowed, true)) {
                throw new DomainError('unknown_parameter', \sprintf('Unknown parameter "%s". Allowed: %s.', $name, implode(', ', $allowed)));
            }
            if (self::FIELDS === $name && \is_array($value)) {
                continue;
            }
            if (!\is_string($value) || '' === $value) {
                throw self::wrong((string) $name, 'one non-empty value');
            }
        }

        return new self($data);
    }

    public function string(string $name): ?string
    {
        return $this->data[$name] ?? null;
    }

    public function uuid(string $name): ?Uuid
    {
        $value = $this->string($name);

        return null === $value ? null : Uuid::fromString($value);
    }

    public function int(string $name, int $min, int $max = 2147483647): ?int
    {
        $value = $this->string($name);
        if (null === $value) {
            return null;
        }
        $int = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return false === $int ? throw self::wrong($name, \sprintf('a number from %d to %d', $min, $max)) : $int;
    }

    public function bool(string $name): ?bool
    {
        $value = $this->string($name);

        return match ($value) {
            null => null,
            'true' => true,
            'false' => false,
            default => throw self::wrong($name, 'true or false'),
        };
    }

    /** @return array<string, array{is?: string, from?: string, to?: string, set?: bool}> field key => what is wanted */
    public function fields(): array
    {
        $wanted = $this->data[self::FIELDS] ?? [];
        if (!\is_array($wanted)) {
            throw self::wrong(self::FIELDS, 'written like fields[priority]=High');
        }
        $fields = [];
        foreach ($wanted as $key => $value) {
            $parameter = \sprintf('%s[%s]', self::FIELDS, $key);
            $value = \is_array($value) ? $value : ['is' => $value];
            if ([] === $value || [] !== array_diff(array_keys($value), ['is', 'from', 'to', 'set']) || $value !== array_filter($value, static fn (mixed $v): bool => \is_string($v) && '' !== $v)) {
                throw self::wrong($parameter, 'a value, or have [from], [to] or [set]');
            }
            if (isset($value['set'])) {
                if (1 !== \count($value) || !\in_array($value['set'], ['true', 'false'], true)) {
                    throw self::wrong($parameter.'[set]', 'true or false, without other conditions on the same field');
                }
                $value['set'] = 'true' === $value['set'];
            }
            $fields[(string) $key] = $value;
        }

        return $fields;
    }

    public function limit(): int
    {
        return $this->int('limit', 1, self::MAX_LIMIT) ?? self::DEFAULT_LIMIT;
    }

    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T|null
     */
    public function enum(string $name, string $enum): ?\BackedEnum
    {
        $value = $this->string($name);

        return null === $value ? null : $enum::tryFrom($value) ?? throw self::wrong($name, 'one of: '.implode(', ', array_column($enum::cases(), 'value')));
    }

    private static function wrong(string $name, string $expected): DomainError
    {
        return new DomainError('invalid_parameter', \sprintf('The parameter "%s" must be %s.', $name, $expected));
    }
}
