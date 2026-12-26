<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Project\Language;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Order;
use App\Domain\Shared\Uuid;

/** Fields of one project in order. */
final class FieldSet
{
    private const int MAX = 100;

    /** @var list<Field> */
    private array $fields;

    /** @param iterable<Field> $fields in order */
    public function __construct(private readonly Uuid $projectId, iterable $fields)
    {
        $this->fields = [...$fields];
    }

    /** A new project is ready to use. After that the fields belong to the project, and it may drop any of them. */
    public static function standard(Uuid $projectId, Language $language, \DateTimeImmutable $now): self
    {
        $set = new self($projectId, []);
        $add = static fn (string $key, string $name, FieldType $type, ?string $description = null, array $options = []): Field => $set->add(Uuid::generate($now), $key, $language->say($name), $type, null === $description ? null : $language->say($description), array_map($language->say(...), $options), null);
        $add('type', 'Type', FieldType::Choice, null, ['Task', 'Bug', 'Feature']);
        $add('priority', 'Priority', FieldType::Choice, null, ['Low', 'Normal', 'High', 'Urgent']);
        $add('estimate', 'Estimate', FieldType::Number, 'In hours.');
        $add('due_date', 'Due date', FieldType::Date);
        $add('tags', 'Tags', FieldType::Tags);

        return $set;
    }

    /** @return list<Field> */
    public function fields(): array
    {
        return $this->fields;
    }

    public function get(Uuid $id): Field
    {
        foreach ($this->fields as $field) {
            if ($field->id()->equals($id)) {
                return $field;
            }
        }

        throw DomainError::notFound('Field');
    }

    public function byKey(string $key): Field
    {
        foreach ($this->fields as $field) {
            if ($field->key() === $key) {
                return $field;
            }
        }
        $known = implode(', ', array_map(static fn (Field $f): string => $f->key(), $this->fields));

        throw new DomainError('unknown_field', \sprintf('This project has no field "%s". Its fields: %s.', $key, '' === $known ? 'none' : $known));
    }

    /**
     * @param list<string> $options
     * @param int|null     $position null puts the field last
     */
    public function add(Uuid $id, string $key, string $name, FieldType $type, ?string $description, array $options, ?int $position): Field
    {
        foreach ($this->fields as $other) {
            if ($other->key() === $key) {
                throw DomainError::conflict('field_key_taken', 'The project already has a field with this key.');
            }
        }
        if (\count($this->fields) >= self::MAX) {
            throw DomainError::conflict('too_many_fields', \sprintf('A project can have at most %d fields.', self::MAX));
        }
        $field = new Field($id, $this->projectId, $key, $name, $type, $description, $options, \count($this->fields));
        $this->fields[] = $field;
        $this->place($field, $position);

        return $field;
    }

    public function place(Field $field, ?int $position): void
    {
        $this->fields = Order::move($this->fields, $field, $position);
        $this->renumber();
    }

    public function remove(Field $field): void
    {
        $this->fields = array_values(array_filter($this->fields, static fn (Field $f): bool => $f !== $field));
        $this->renumber();
    }

    private function renumber(): void
    {
        foreach ($this->fields as $position => $field) {
            $field->moveTo($position);
        }
    }
}
