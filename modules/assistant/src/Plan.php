<?php

declare(strict_types=1);

namespace Vatra\Assistant;

/** A change that the plan may not have, with a reason the model can understand. */
final class NotAllowed extends \RuntimeException
{
}

/**
 * A list of changes that waits for a yes.
 *
 * Everything that keeps the assistant from becoming a back door is here, in code, because a model can be talked into anything:
 * only known changes, only in this project, and only those that whoever asks could make without the assistant.
 */
final readonly class Plan
{
    private const int MAX = 30;
    private const string ID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    /** What may be changed => the permission it takes. "@2" is the id of what the second change creates. */
    private const array CHANGES = [
        'PATCH ' => 'project.manage',
        'POST /statuses' => 'workflow.manage',
        'PATCH /statuses/{}' => 'workflow.manage',
        'DELETE /statuses/{}' => 'workflow.manage',
        'POST /fields' => 'workflow.manage',
        'PATCH /fields/{}' => 'workflow.manage',
        'DELETE /fields/{}' => 'workflow.manage',
        'POST /rules' => 'rules.manage',
        'PATCH /rules/{}' => 'rules.manage',
        'DELETE /rules/{}' => 'rules.manage',
        // Vatra lets nobody give more than they have, but it would measure the assistant and not whoever asks. So only those who may do everything.
        'POST /roles' => '*',
        'PATCH /roles/{}' => '*',
        'DELETE /roles/{}' => '*',
        'PUT /members/{}' => '*',
        'DELETE /members/{}' => '*',
        'POST /tasks' => 'tasks.create',
        'POST /decisions' => 'decisions.propose',
    ];

    /** For these only what is listed may be sent. The rest could go around a rule that is written for whoever asks. */
    private const array ONLY = [
        'POST /tasks' => ['title', 'description', 'parent_id'],
        'POST /decisions' => ['what', 'why', 'task_id', 'source_comment_ids', 'replaces_id'],
    ];

    /** @param list<array{method: string, path: string, query: string, body: array<string, mixed>}> $changes */
    private function __construct(public array $changes)
    {
    }

    /** @param mixed $wanted what a model has written */
    public static function of(mixed $wanted, Project $project, string $asker): self
    {
        if (!\is_array($wanted) || !array_is_list($wanted) || [] === $wanted || \count($wanted) > self::MAX) {
            throw new NotAllowed('"changes" must be a list of 1 to '.self::MAX.' changes.');
        }
        $changes = [];
        foreach ($wanted as $i => $change) {
            $n = $i + 1;
            if (!\is_array($change) || !\is_string($change['method'] ?? null) || !\is_string($change['path'] ?? null) || !\is_array($change['body'] ?? [])) {
                throw new NotAllowed("Change $n: \"method\" and \"path\" are texts, \"body\" is an object.");
            }
            [$path, $query] = explode('?', $change['path'], 2) + [1 => ''];
            $changes[] = ['method' => $change['method'], 'path' => $path, 'query' => $query, 'body' => $change['body'] ?? []];
        }
        $plan = new self($changes);
        $plan->check($project, $asker);

        return $plan;
    }

    /** @param list<array{method: string, path: string, query: string, body: array<string, mixed>}> $changes */
    public static function restore(array $changes): self
    {
        return new self($changes);
    }

    /** Before the plan is shown, and once more before it is carried out: much may have changed in between. */
    public function check(Project $project, string $asker): void
    {
        $mine = $project->permissionsOf($asker) ?? throw new NotAllowed('Whoever asks is not in the project any more.');
        foreach ($this->changes as $i => $change) {
            $n = $i + 1;
            $kind = self::kind($change);
            $permission = self::CHANGES[$kind] ?? throw new NotAllowed("Change $n: \"$kind\" is not possible. Possible: ".implode(', ', array_map(trim(...), array_keys(self::CHANGES))).'. Paths begin inside the project.');
            if (!\in_array('*', $mine, true) && !\in_array($permission, $mine, true)) {
                throw new NotAllowed("Change $n: whoever asks may not do this themselves, it takes the permission \"$permission\". Tell them so.");
            }
            if (1 !== preg_match('/^(?:(?:replace_with=(?:'.self::ID.'|@\d+))|(?:with_values=true))?$/D', $change['query'])) {
                throw new NotAllowed("Change $n: after ? there may be only replace_with=<status id> or with_values=true.");
            }
            foreach (array_keys($change['body']) as $field) {
                if (isset(self::ONLY[$kind]) && !\in_array($field, self::ONLY[$kind], true)) {
                    throw new NotAllowed("Change $n: only these fields are possible here: ".implode(', ', self::ONLY[$kind]).'.');
                }
            }
            if ('POST /tasks' === $kind && !\in_array('*', $mine, true)) {
                foreach ($project->all('rules') as $rule) {
                    if ([] !== array_intersect($rule['changed'], ['*', 'title', 'description', 'parent_id'])) {
                        throw new NotAllowed("Change $n: the rule \"{$rule['name']}\" is about this. Whoever asks has to create the task themselves.");
                    }
                }
            }
            foreach (['parent_id', 'task_id'] as $field) {
                $task = $change['body'][$field] ?? null;
                if (null !== $task && (!\is_string($task) || (1 !== preg_match('/^@\d+$/D', $task) && !$project->hasTask($task)))) {
                    throw new NotAllowed("Change $n: \"$field\" must be the id of a task of this project.");
                }
            }
            preg_match_all('/@(\d+)/', $change['path'].'?'.$change['query'], $inPath);
            $links = $inPath[1];
            array_walk_recursive($change['body'], static function (mixed $value) use (&$links): void {
                if (\is_string($value) && 1 === preg_match('/^@(\d+)$/D', $value, $m)) {
                    $links[] = $m[1];
                }
            });
            foreach ($links as $to) {
                $to = (int) $to;
                if ($to < 1 || $to > $i || 'POST' !== $this->changes[$to - 1]['method']) {
                    throw new NotAllowed("Change $n: @$to must be an earlier change that creates something.");
                }
            }
        }
    }

    /** @return list<string> for a person who has to say yes. Written by code from what will really be sent, not by the model. */
    public function lines(Project $project, Words $words): array
    {
        $lines = [];
        foreach ($this->changes as $i => $change) {
            $id = explode('/', $change['path'])[2] ?? null;
            $line = ($i + 1).'. '.$words->say(self::kind($change));
            if (null !== $id) {
                $line .= ' '.$this->show($id, $project, $words);
            }
            $values = [];
            foreach ($change['body'] as $field => $value) {
                $values[] = $field.': '.$this->show($value, $project, $words);
            }
            if ('' !== $change['query']) {
                [$name, $value] = explode('=', $change['query']);
                $values[] = $name.': '.$this->show($value, $project, $words);
            }
            $lines[] = $line.([] === $values ? '' : "\n   ".implode("\n   ", $values));
        }

        return $lines;
    }

    /**
     * @param list<string|null> $made ids of what the changes before this one have created
     *
     * @return array{string, string, array<string, mixed>} method, path inside the project and body
     */
    public function request(int $i, array $made): array
    {
        $put = static fn (string $text): string => (string) preg_replace_callback('/@(\d+)/', static fn (array $m): string => (string) $made[(int) $m[1] - 1], $text);
        $change = $this->changes[$i];
        $body = $change['body'];
        array_walk_recursive($body, static function (mixed &$value) use ($put): void {
            if (\is_string($value) && 1 === preg_match('/^@\d+$/D', $value)) {
                $value = $put($value);
            }
        });

        return [$change['method'], $put($change['path']).('' === $change['query'] ? '' : '?'.$put($change['query'])), $body];
    }

    /** @param array{method: string, path: string} $change */
    private static function kind(array $change): string
    {
        return $change['method'].' '.preg_replace('#^(/[a-z]+)/(?:'.self::ID.'|@\d+)$#D', '$1/{}', $change['path']);
    }

    private function show(mixed $value, Project $project, Words $words): string
    {
        if (\is_array($value)) {
            if (array_is_list($value)) {
                return '['.implode(', ', array_map(fn (mixed $v): string => $this->show($v, $project, $words), $value)).']';
            }

            return '{'.implode(', ', array_map(fn (string|int $k, mixed $v): string => $k.': '.$this->show($v, $project, $words), array_keys($value), $value)).'}';
        }
        if (\is_string($value)) {
            if (1 === preg_match('/^@(\d+)$/D', $value, $m)) {
                return '"'.($this->changes[(int) $m[1] - 1]['body']['name'] ?? $value).'" '.$words->say('from step', $m[1]);
            }
            $name = 1 === preg_match('/^'.self::ID.'$/D', $value) ? $project->nameOf($value) : null;

            return null === $name ? '"'.$value.'"' : '"'.$name.'"';
        }

        return json_encode($value, \JSON_THROW_ON_ERROR);
    }
}
