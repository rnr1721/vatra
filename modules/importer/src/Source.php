<?php

declare(strict_types=1);

namespace Vatra\Importer;

/** Something that was said, in words that do not depend on where it comes from. */
final readonly class Remark
{
    /** @param string $text Markdown */
    public function __construct(public string $id, public string $author, public string $at, public string $text, public string $url)
    {
    }
}

/** A file of a task. */
final readonly class File
{
    public function __construct(public string $id, public string $name, public int $size, public string $mediaType, public string $url)
    {
    }
}

/** A task as it was somewhere else. */
final readonly class Issue
{
    /**
     * @param int|null              $number   the number people know it by, if there is one
     * @param string                $text     Markdown
     * @param string                $class    not_started, in_progress or done
     * @param array<string, mixed>  $values   key of a field in Vatra => value: type, priority, estimate, story_points, due_date, tags
     * @param array<string, string> $facts    what has no field here and still must not be lost: name of the fact in Words => Markdown
     * @param list<File>            $files
     * @param int                   $remarks  how many comments there are
     * @param list<string>          $left     kinds of things that stay behind, for the report
     * @param bool                  $isClosed only some may see it there, so it stays there
     * @param mixed                 $origin   whatever the source needs to give the comments later
     */
    public function __construct(
        public string $key,
        public ?int $number,
        public string $title,
        public string $text,
        public string $status,
        public string $class,
        public array $values,
        public ?string $parent,
        public ?string $assignee,
        public array $facts,
        public array $files,
        public int $remarks,
        public array $left,
        public string $url,
        public bool $isClosed,
        public mixed $origin,
    ) {
    }
}

/** A place where tasks lived before. To add one, write a class like Jira and name it in open(). It only reads. */
interface Source
{
    /** The key of the field in which every task keeps where it comes from. Never changes. */
    public function name(): string;

    /** What people call it and what will be read. */
    public function title(): string;

    /** The key all tasks have in front of their numbers, null if there is no such thing. */
    public function projectKey(): ?string;

    /** @return iterable<Issue> in the order of numbers. It is read twice: to look and to import */
    public function issues(): iterable;

    /** @return list<Remark> comments of one issue, oldest first */
    public function remarks(Issue $issue): array;

    /** @param resource $into gets the content of a file */
    public function download(File $file, $into): void;

    /**
     * Options of a field in the order they should have, the most urgent priority last.
     *
     * @param list<string> $used
     *
     * @return list<string>
     */
    public function order(string $field, array $used): array;

    /** Finds in a comment that is already here which ones of the source it holds. @return list<string> ids */
    public function idsIn(string $comment): array;

    /** @return list<string> what never comes along, for the report */
    public function never(): array;
}

/** @param array<string, mixed> $config */
function open(#[\SensitiveParameter] array $config): Source
{
    return match ($config['provider'] ?? '') {
        'jira' => new Jira($config),
        default => throw new \InvalidArgumentException('"provider" must be jira.'),
    };
}
