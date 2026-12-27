<?php

declare(strict_types=1);

namespace Vatra\Importer;

/** Jira Cloud, one project. */
final class Jira implements Source
{
    private const int PAGE = 50;
    /** Fields that everyone has and that have either their place or no meaning outside of Jira. */
    private const array SILENT = [
        'summary', 'description', 'status', 'statuscategorychangedate', 'statusCategory', 'issuetype', 'priority', 'labels', 'duedate', 'parent', 'subtasks', 'assignee', 'reporter', 'creator',
        'created', 'updated', 'resolutiondate', 'resolution', 'project', 'components', 'fixVersions', 'versions', 'issuelinks', 'attachment', 'comment', 'security', 'environment', 'lastViewed', 'workratio',
        'watches', 'votes', 'progress', 'aggregateprogress', 'timetracking', 'timeoriginalestimate', 'aggregatetimeoriginalestimate', 'timeestimate', 'aggregatetimeestimate', 'issuerestriction', 'thumbnail',
    ];
    /** The same for fields that come with Jira Software. */
    private const array SILENT_KINDS = ['gh-lexo-rank', 'gh-epic-color', 'gh-epic-label', 'gh-epic-status', 'devsummary', 'devsummarycf', 'jsw-issue-color', 'jsw-epic-color', 'vulnerabilitycf', 'jwm-category'];

    private readonly string $site;
    private readonly string $project;
    /** @var array<string, array{name: string, kind: string}>|null id => what kind of a custom field it is */
    private ?array $custom = null;

    /** @param array<string, mixed> $config */
    public function __construct(#[\SensitiveParameter] private readonly array $config)
    {
        if (!\is_string($config['site'] ?? null) || 1 !== preg_match('#^https?://[^/]+$#D', rtrim($config['site'], '/'))) {
            throw new \InvalidArgumentException('"site" must be the address of your Jira, like https://company.atlassian.net.');
        }
        if (!\is_string($config['project'] ?? null) || 1 !== preg_match('/^[A-Z][A-Z0-9_]+$/D', $config['project'])) {
            throw new \InvalidArgumentException('"project" must be the key of a project, like SHOP.');
        }
        foreach (['email', 'token'] as $field) {
            if (!\is_string($config[$field] ?? null) && !('token' === $field && false !== getenv('JIRA_TOKEN'))) {
                throw new \InvalidArgumentException("\"$field\" is missing.");
            }
        }
        $this->site = rtrim($config['site'], '/');
        $this->project = $config['project'];
    }

    public function name(): string
    {
        return 'jira';
    }

    public function title(): string
    {
        return "Jira, project $this->project of $this->site";
    }

    public function projectKey(): string
    {
        return $this->project;
    }

    public function never(): array
    {
        return ['the history of changes', 'watchers and votes'];
    }

    public function issues(): iterable
    {
        $jql = "project = \"$this->project\"".(isset($this->config['only']) ? " AND ({$this->config['only']})" : '').' ORDER BY key ASC';
        $next = '';
        do {
            $page = $this->read('/search/jql?'.http_build_query(['jql' => $jql, 'maxResults' => self::PAGE, 'fields' => '*all,comment,attachment'] + ('' === $next ? [] : ['nextPageToken' => $next])));
            foreach ($page['issues'] ?? throw new \RuntimeException('Jira gave an answer without issues.') as $item) {
                yield $this->issue($item);
            }
            $next = ($page['isLast'] ?? false) ? '' : (string) ($page['nextPageToken'] ?? '');
        } while ('' !== $next);
    }

    public function remarks(Issue $issue): array
    {
        $comments = $this->allComments($issue->key, $issue->origin, $issue->remarks);
        $remarks = [];
        foreach ($comments as $comment) {
            if ($this->isClosed($comment)) {
                continue;
            }
            $remarks[] = new Remark(
                (string) $comment['id'],
                $comment['author']['displayName'] ?? '?',
                self::time($comment['created']),
                (new Adf())->markdown($comment['body'] ?? null),
                "$issue->url?focusedCommentId={$comment['id']}",
            );
        }

        return $remarks;
    }

    /**
     * A search gives only the first twenty.
     *
     * @param list<array<string, mixed>> $comments
     *
     * @return list<array<string, mixed>>
     */
    private function allComments(string $key, array $comments, int $total): array
    {
        if ($total > \count($comments)) {
            $comments = [];
            do {
                $page = $this->read("/issue/$key/comment?orderBy=created&maxResults=100&startAt=".\count($comments));
                array_push($comments, ...$page['comments']);
            } while ([] !== $page['comments'] && \count($comments) < $page['total']);
        }

        return $comments;
    }

    public function download(File $file, $into): void
    {
        // Without this Jira sends to another address, and a token must not travel there.
        Http::download($this->site."/rest/api/3/attachment/content/$file->id?redirect=false", [$this->authorization()], $into);
    }

    public function idsIn(string $comment): array
    {
        preg_match_all('#'.preg_quote($this->site, '#').'/browse/[^?\s]+\?focusedCommentId=(\d+)\) *$#m', $comment, $found);

        return $found[1];
    }

    public function order(string $field, array $used): array
    {
        if ('priority' !== $field) {
            return $used;
        }
        try {
            // Jira begins with the most urgent one.
            $known = array_reverse(array_column($this->read('/priority/search?maxResults=100')['values'] ?? [], 'name'));
        } catch (Refusal) {
            $known = ['Lowest', 'Low', 'Medium', 'High', 'Highest'];
        }

        return [...array_values(array_intersect($known, $used)), ...array_values(array_diff($used, $known))];
    }

    /** @param array<string, mixed> $item */
    private function issue(array $item): Issue
    {
        $fields = $item['fields'];
        $key = $item['key'];
        $left = [];
        $files = array_map(static fn (array $f): File => new File(
            (string) $f['id'],
            $f['filename'],
            (int) $f['size'],
            1 === preg_match('#^[\w.+-]+/[\w.+-]+$#D', $f['mimeType'] ?? '') ? $f['mimeType'] : 'application/octet-stream',
            strtr($f['content'], [' ' => '%20', '(' => '%28', ')' => '%29']),
        ), $fields['attachment'] ?? []);
        $adf = new Adf();
        $text = $adf->markdown($fields['description'] ?? null);
        $environment = $adf->markdown($fields['environment'] ?? null);
        foreach ($adf->unknown() as $kind) {
            $left[] = "the look of \"$kind\" in texts, the words are kept";
        }
        $values = [
            'type' => $fields['issuetype']['name'] ?? null,
            'priority' => $fields['priority']['name'] ?? null,
            'estimate' => isset($fields['timeoriginalestimate']) ? round($fields['timeoriginalestimate'] / 3600, 2) : null,
            'due_date' => $fields['duedate'] ?? null,
            'tags' => $fields['labels'] ?? [],
        ];
        $names = static fn (mixed $list): string => implode(', ', array_map(static fn (array $one): string => Adf::escape($one['name'] ?? ''), \is_array($list) ? $list : []));
        $facts = [
            'reporter' => Adf::escape($fields['reporter']['displayName'] ?? $fields['creator']['displayName'] ?? '?').', '.self::time($fields['created']),
            'components' => $names($fields['components'] ?? []),
            'versions' => $names($fields['fixVersions'] ?? []),
            'resolution' => Adf::escape($fields['resolution']['name'] ?? ''),
            'environment' => $environment,
            'links' => implode(', ', array_map(static function (array $link): string {
                $isOutward = isset($link['outwardIssue']);

                return Adf::escape($link['type'][$isOutward ? 'outward' : 'inward'] ?? '').' '.($link[$isOutward ? 'outwardIssue' : 'inwardIssue']['key'] ?? '?');
            }, $fields['issuelinks'] ?? [])),
        ];
        $custom = $this->custom();
        foreach ($fields as $id => $value) {
            if (null === $value || [] === $value || '' === $value || \in_array($id, self::SILENT, true)) {
                continue;
            }
            $kind = $custom[$id]['kind'] ?? '';
            $name = $custom[$id]['name'] ?? $id;
            if ('gh-sprint' === $kind && \is_array($value)) {
                $facts['sprint'] = $names([end($value)]);
            } elseif ((str_contains($kind, 'story-points') || \in_array($name, ['Story Points', 'Story point estimate'], true)) && is_numeric($value)) {
                $values['story_points'] ??= $value + 0;
            } elseif ('worklog' === $id || 'timespent' === $id || 'aggregatetimespent' === $id) {
                if ('timespent' === $id) {
                    $left[] = 'time spent';
                }
            } elseif (!\in_array($kind, self::SILENT_KINDS, true) && '{}' !== $value) {
                $left[] = "the field \"$name\"";
            }
        }
        $comments = $fields['comment']['comments'] ?? [];
        // If a search does not speak of comments at all, they must not get lost in silence.
        $total = (int) ($fields['comment']['total'] ?? $this->read("/issue/$key/comment?maxResults=1")['total']);
        if ([] !== $files) {
            // Files of closed comments lie among all the others, and only the comments know which ones they are.
            $comments = $this->allComments($key, $comments, $total);
            $closed = [];
            foreach (array_filter($comments, $this->isClosed(...)) as $comment) {
                array_walk_recursive($comment['body'], static function (mixed $value, string|int $name) use (&$closed): void {
                    'alt' === $name && $closed[] = $value;
                });
            }
            $open = array_values(array_filter($files, static fn (File $f): bool => !\in_array($f->name, $closed, true)));
            if (\count($open) < \count($files)) {
                $left[] = 'files of comments that only some may see';
                $files = $open;
            }
        }
        foreach (array_filter($comments, $this->isClosed(...)) as $_) {
            $left[] = 'comments that only some may see';
        }

        return new Issue(
            $key,
            (int) substr($key, strrpos($key, '-') + 1),
            $fields['summary'] ?? $key,
            $text,
            $fields['status']['name'],
            ['new' => 'not_started', 'done' => 'done'][$fields['status']['statusCategory']['key'] ?? ''] ?? 'in_progress',
            array_filter($values, static fn (mixed $v): bool => null !== $v && [] !== $v),
            $fields['parent']['key'] ?? null,
            $fields['assignee']['displayName'] ?? null,
            array_filter($facts, static fn (string $f): bool => '' !== $f),
            $files,
            $total,
            $left,
            "$this->site/browse/$key",
            null !== ($fields['security'] ?? null) && !$this->isEverythingWanted(),
            $comments,
        );
    }

    /**
     * What only a few could read there would be open to the whole project here.
     *
     * @param array<string, mixed> $comment
     */
    private function isClosed(array $comment): bool
    {
        return isset($comment['visibility']) && !$this->isEverythingWanted();
    }

    private function isEverythingWanted(): bool
    {
        return true === ($this->config['restricted_too'] ?? false);
    }

    /** @return array<string, array{name: string, kind: string}> */
    private function custom(): array
    {
        if (null === $this->custom) {
            $this->custom = [];
            foreach ($this->read('/field') as $field) {
                $this->custom[$field['id']] = ['name' => $field['name'], 'kind' => substr(strrchr($field['schema']['custom'] ?? '', ':') ?: '', 1)];
            }
        }

        return $this->custom;
    }

    /** 2024-05-03T14:05:00.000+0300, in the time of whoever the token belongs to. */
    private static function time(string $time): string
    {
        return substr($time, 0, 10).' '.substr($time, 11, 5);
    }

    /** @return array<mixed> */
    private function read(string $path): array
    {
        return patiently('Jira', fn (): Answer => Http::send('GET', $this->site.'/rest/api/3'.$path, ['Accept: application/json', $this->authorization()]))->data;
    }

    private function authorization(): string
    {
        return 'Authorization: Basic '.base64_encode($this->config['email'].':'.($this->config['token'] ?? getenv('JIRA_TOKEN')));
    }
}
