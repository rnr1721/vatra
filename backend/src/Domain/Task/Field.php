<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/**
 * A field that the project adds to its tasks. The key and the type never change: clients and history rely on them.
 *
 * A value that is not set is null, whatever the type. It is never replaced with zero, an empty text or an empty list.
 */
class Field
{
    private const int MAX_OPTIONS = 100;
    private const int MAX_TAGS = 30;

    private string $key;
    private string $name;
    private ?string $description;

    /** @var list<string> */
    private array $options = [];

    /** @param list<string> $options */
    public function __construct(
        private Uuid $id,
        private Uuid $projectId,
        string $key,
        string $name,
        private FieldType $type,
        ?string $description,
        array $options,
        private int $position,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $key)) {
            throw new DomainError('invalid_field_key', 'The key must be 1 to 40 small letters, digits and underscores and start with a letter, for example due_date.');
        }
        $this->key = $key;
        $this->change($name, $description);
        $this->setOptions($options);
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function projectId(): Uuid
    {
        return $this->projectId;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function type(): FieldType
    {
        return $this->type;
    }

    /** What the value means, for example the unit of a number. */
    public function description(): ?string
    {
        return $this->description;
    }

    /** @return list<string> */
    public function options(): array
    {
        return $this->options;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function moveTo(int $position): void
    {
        $this->position = $position;
    }

    public function change(string $name, ?string $description): void
    {
        $this->name = Text::required($name, 60, 'invalid_field_name', 'The field name');
        $this->description = Text::optional($description, 500, 'invalid_field_description', 'The description');
    }

    /** @param list<string> $options */
    public function setOptions(array $options): void
    {
        if (FieldType::Choice !== $this->type) {
            if ([] !== $options) {
                throw new DomainError('invalid_options', 'Only a field of the type "choice" has options.');
            }

            return;
        }
        $clean = self::words($options, 60, 'invalid_options', 'An option');
        if ([] === $clean || \count($clean) !== \count($options) || \count($clean) > self::MAX_OPTIONS) {
            throw new DomainError('invalid_options', \sprintf('A choice needs 1 to %d different options.', self::MAX_OPTIONS));
        }
        $this->options = $clean;
    }

    /**
     * Checks a value and brings it to one form.
     *
     * @return string|int|float|list<string>|null null when the value is not set
     */
    public function accept(mixed $value): string|int|float|array|null
    {
        if (null === $value) {
            return null;
        }

        return match ($this->type) {
            FieldType::Text => \is_string($value) ? Text::optional($value, 500, 'invalid_value', $this->label()) : throw $this->wrong('a text'),
            FieldType::Number => (\is_int($value) || \is_float($value)) && abs($value) <= 1e12 ? self::number($value) : throw $this->wrong('a number'),
            FieldType::Date => \is_string($value) && self::isDate($value) ? $value : throw $this->wrong('a date like 2026-12-31'),
            FieldType::Choice => \is_string($value) ? $this->option($value) : throw $this->wrong('one of: '.implode(', ', $this->options)),
            FieldType::Tags => $this->tags($value),
        };
    }

    /**
     * The same for a filter, where everything arrives as a text and a single tag is looked for.
     */
    public function acceptText(string $value): string|int|float
    {
        $value = match ($this->type) {
            FieldType::Number => is_numeric($value) ? (float) $value : $value,
            FieldType::Tags => [$value],
            default => $value,
        };
        $accepted = $this->accept($value);

        return (\is_array($accepted) ? $accepted[0] : $accepted) ?? throw $this->wrong('not empty');
    }

    /** 3.0 and 3 are the same number, and reports should not see two. */
    public static function number(int|float $value): int|float
    {
        return (float) (int) $value === (float) $value ? (int) $value : $value;
    }

    private function option(string $value): string
    {
        $value = trim($value);
        foreach ($this->options as $option) {
            if (mb_strtolower($option) === mb_strtolower($value)) {
                return $option;
            }
        }

        throw $this->wrong('one of: '.implode(', ', $this->options));
    }

    /** @return list<string>|null */
    private function tags(mixed $value): ?array
    {
        if (!\is_array($value) || !array_is_list($value) || $value !== array_filter($value, \is_string(...))) {
            throw $this->wrong('a list of texts');
        }
        // In small letters, so that "Backend" and "backend" are one tag.
        $tags = array_map(mb_strtolower(...), self::words($value, 60, 'invalid_value', 'A tag'));
        if (\count($tags) > self::MAX_TAGS) {
            throw $this->wrong(\sprintf('at most %d tags', self::MAX_TAGS));
        }

        return [] === $tags ? null : $tags;
    }

    /**
     * Cleans words and drops repeated ones, whatever their case.
     *
     * @param list<string> $words
     *
     * @return list<string>
     */
    private static function words(array $words, int $max, string $errorCode, string $what): array
    {
        $clean = [];
        foreach ($words as $word) {
            $word = Text::required($word, $max, $errorCode, $what);
            $clean[mb_strtolower($word)] ??= $word;
        }

        return array_values($clean);
    }

    private static function isDate(string $value): bool
    {
        return 1 === preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function label(): string
    {
        return \sprintf('The value of "%s"', $this->key);
    }

    private function wrong(string $expected): DomainError
    {
        return new DomainError('invalid_value', \sprintf('%s must be %s.', $this->label(), $expected));
    }
}
