<?php

declare(strict_types=1);

namespace Vatra\Importer;

/** Moves tasks from a source into one project. What is already there is found by the field with the name of the source, so it can be run again and again. */
final class Import
{
    private const array CLASSES = ['not_started' => 'Not started', 'in_progress' => 'In progress', 'done' => 'Done'];
    private const array NEEDED = ['project.manage', 'workflow.manage', 'tasks.create', 'tasks.change', 'tasks.comment'];
    /** Nobody may do more than 60 things in one task within an hour, so long discussions come in thicker pieces. */
    private const int THINGS_AT_MOST = 40;
    private const int LONGEST_COMMENT = 48000;
    private const int LONGEST_TEXT = 90000;

    /** @var array<string, mixed> */
    private array $project;
    /** @var array<string, array{id: string, parent_id: string|null}> key in the source => task */
    private array $here = [];
    private int $lastNumber = 0;
    private int $maxFile = 0;
    private bool $isEmpty;
    /** @var array<string, array<string, mixed>> name in small letters => status */
    private array $statuses = [];
    /** @var array<string, array<string, mixed>> key => field */
    private array $fields = [];
    /** @var array<string, array{id: string, name: string}> name in small letters => who can do tasks here */
    private array $members = [];

    /**
     * @param array<string, string> $people name in the source => name in Vatra
     */
    public function __construct(
        private readonly Source $source,
        private readonly Vatra $vatra,
        private readonly State $state,
        private readonly Words $words,
        private readonly ?string $key,
        private readonly array $people,
    ) {
    }

    /** @return bool whether there is something to import */
    public function look(): bool
    {
        $this->readProject();
        $seen = $this->survey();
        $new = $seen['issues'] - $seen['known'];
        $lines = [
            $this->source->title(),
            "→ Vatra, project {$this->project['key']} \"{$this->project['name']}\"",
            '',
            "Tasks: {$seen['issues']}, of them already here: {$seen['known']}. Comments: {$seen['comments']}. Files: {$seen['files']}, ".self::megabytes($seen['bytes']).'.',
        ];
        if (null !== $this->source->projectKey() && $this->source->projectKey() !== $this->project['key']) {
            $lines[] = "The keys will change: {$this->source->projectKey()}-7 becomes {$this->project['key']}-7. Commits and texts that name the old ones will not lead here. To keep them, import into a project with the key {$this->source->projectKey()}.";
        }
        if ($seen['renumbered'] > 0) {
            $lines[] = "$seen[renumbered] of the new ones cannot keep their numbers: numbers up to {$this->project['key']}-$this->lastNumber are taken here. They will get the next ones.";
        } elseif ($new > 0) {
            $lines[] = 'Numbers stay as they are.';
        }
        $lines[] = '';
        foreach ($seen['statuses'] as $name => [$class, $count]) {
            $there = $this->statuses[mb_strtolower($name)] ?? null;
            $lines[] = "Status \"$name\" ($count): ".(null === $there ? 'will be added as "'.self::CLASSES[$class].'"' : 'is here'.($there['class'] === $class ? '' : ', but as "'.self::CLASSES[$there['class']].'"'));
        }
        foreach ($this->newOptions($seen['options']) as $field => $options) {
            $lines[] = "Options of \"$field\" will be: ".implode(', ', $options);
        }
        $lines[] = '';
        foreach ($seen['people'] as $name => $count) {
            $member = $this->member((string) $name);
            $lines[] = "\"$name\" does $count unfinished: ".(null === $member ? 'nobody here has this name. Add them to the project or name them in "people", otherwise they will stand only in the text' : "\"$member[name]\" here");
        }
        $lines[] = '';
        $lines[] = 'What stays there:';
        foreach ($seen['left'] as $what => $count) {
            $lines[] = "- $what, in $count tasks";
        }
        if ([] !== $seen['large']) {
            $lines[] = '- files larger than '.self::megabytes($this->maxFile).' (links to them are kept): '.implode(', ', $seen['large']).'. To take them too, raise FILE_LIMIT_MB on the server of Vatra';
        }
        if ($seen['closed'] > 0) {
            $lines[] = "- $seen[closed] whole tasks that only some may see there: here everyone in the project would. To take them and such comments too, add \"restricted_too\": true";
        }
        foreach ($this->source->never() as $what) {
            $lines[] = "- $what, always";
        }
        echo preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines))."\n";

        return $seen['issues'] > 0;
    }

    public function go(): void
    {
        $this->readProject();
        $seen = $this->survey();
        $this->prepare($seen);
        $count = ['tasks' => 0, 'comments' => 0, 'files' => 0, 'renumbered' => 0];
        $done = 0;
        foreach ($this->source->issues() as $issue) {
            if ($issue->isClosed) {
                continue;
            }
            $isNew = !isset($this->here[$issue->key]);
            if ($isNew) {
                $count['renumbered'] += (int) !$this->create($issue);
                ++$count['tasks'];
            }
            $count['files'] += $this->files($issue, $isNew);
            $count['comments'] += $this->comment($issue, $isNew);
            // A parent with a greater number is not here yet.
            if (null === ($this->state->unfinished($issue->key)['parent'] ?? null)) {
                $this->finish($issue->key);
            }
            if (0 === ++$done % 50) {
                say("$done of $seen[issues]");
            }
        }
        foreach (array_keys($this->state->allUnfinished()) as $key) {
            $this->finish((string) $key);
        }
        echo "Done. New tasks: $count[tasks]. New comments: $count[comments]. New files: $count[files].".($count['renumbered'] > 0 ? " Numbers that had to change: $count[renumbered]." : '')."\n";
    }

    private function readProject(): void
    {
        $projects = array_values(array_filter($this->vatra->call('GET', '/projects')['items'], fn (array $p): bool => null === $this->key || $p['key'] === $this->key));
        if (1 !== \count($projects)) {
            stop([] === $projects ? 'The module is not in '.(null === $this->key ? 'any project' : "the project $this->key").' of Vatra.' : 'The module is in several projects. Say in the config which one: "project": "SHOP".');
        }
        $this->project = $projects[0];
        $may = $this->project['my_permissions'];
        $missing = \in_array('*', $may, true) ? [] : array_diff(self::NEEDED, $may);
        if ([] !== $missing) {
            stop("In the project {$this->project['key']} the module needs a role that may do everything, at least while it imports. It lacks: ".implode(', ', $missing).'.');
        }
        $this->maxFile = $this->vatra->call('GET', '')['limits']['file_bytes'] ?? stop('This Vatra is too old for the import. Update it first.');
        $path = '/projects/'.$this->project['id'];
        $this->statuses = $this->fields = $this->members = $this->here = [];
        foreach ($this->vatra->call('GET', $path.'/statuses')['items'] as $status) {
            $this->statuses[mb_strtolower($status['name'])] = $status;
        }
        foreach ($this->vatra->call('GET', $path.'/fields')['items'] as $field) {
            $this->fields[$field['key']] = $field;
        }
        $twice = [];
        foreach ($this->vatra->call('GET', $path.'/members')['items'] as $member) {
            if (!$member['suspended']) {
                $name = mb_strtolower($member['actor']['name']);
                isset($this->members[$name]) ? $twice[$name] = $member['actor']['name'] : $this->members[$name] = $member['actor'];
            }
        }
        foreach ($twice as $name => $shown) {
            say("Several members here are called \"$shown\", so nothing is assigned to them.");
            unset($this->members[$name]);
        }
        foreach ($this->people as $name => $wanted) {
            if (!isset($this->members[mb_strtolower($wanted)])) {
                stop("\"people\" says that \"$name\" is \"$wanted\", but nobody in the project has this name.");
            }
        }
        $newest = $this->vatra->call('GET', $path.'/tasks?order=newest&limit=1')['items'][0] ?? null;
        $this->isEmpty = null === $newest;
        $this->lastNumber = $newest['number'] ?? 0;
        $origin = $this->source->name();
        if (isset($this->fields[$origin])) {
            foreach ($this->vatra->all($path."/tasks?fields[$origin][set]=true") as $task) {
                $this->here[$task['fields'][$origin]] = ['id' => $task['id'], 'parent_id' => $task['parent_id']];
            }
        }
    }

    /** @return array<string, mixed> what there is, without keeping the issues themselves in memory */
    private function survey(): array
    {
        $seen = ['issues' => 0, 'known' => 0, 'comments' => 0, 'files' => 0, 'bytes' => 0, 'large' => [], 'closed' => 0, 'renumbered' => 0, 'statuses' => [], 'options' => ['type' => [], 'priority' => []], 'fields' => [], 'people' => [], 'left' => []];
        foreach ($this->source->issues() as $issue) {
            if ($issue->isClosed) {
                ++$seen['closed'];
                continue;
            }
            ++$seen['issues'];
            $isKnown = isset($this->here[$issue->key]);
            $seen['known'] += (int) $isKnown;
            $seen['renumbered'] += (int) (!$isKnown && null !== $issue->number && $issue->number <= $this->lastNumber);
            $seen['comments'] += $issue->remarks;
            foreach ($issue->files as $file) {
                ++$seen['files'];
                $seen['bytes'] += $file->size;
                if ($file->size > $this->maxFile) {
                    $seen['large'][] = "$issue->key $file->name";
                }
            }
            $seen['statuses'][$issue->status] ??= [$issue->class, 0];
            ++$seen['statuses'][$issue->status][1];
            foreach ($issue->values as $field => $value) {
                $seen['fields'][$field] = true;
                if (isset($seen['options'][$field])) {
                    $seen['options'][$field][$value] = true;
                }
            }
            if (null !== $issue->assignee && 'done' !== $issue->class) {
                $seen['people'][$issue->assignee] = ($seen['people'][$issue->assignee] ?? 0) + 1;
            }
            foreach (array_unique($issue->left) as $what) {
                $seen['left'][$what] = ($seen['left'][$what] ?? 0) + 1;
            }
        }
        $seen['options'] = array_map(static fn (array $used): array => array_map(strval(...), array_keys($used)), $seen['options']);
        arsort($seen['people']);
        arsort($seen['left']);

        return $seen;
    }

    /**
     * An empty project takes the words of the source. In one that is in use only missing ones are added.
     *
     * @param array<string, list<string>> $used
     *
     * @return array<string, list<string>> field => all its options, only for fields that change
     */
    private function newOptions(array $used): array
    {
        $new = [];
        foreach ($used as $field => $names) {
            if ([] === $names || (isset($this->fields[$field]) && 'choice' !== $this->fields[$field]['type'])) {
                continue;
            }
            // Two kinds of projects in one Jira may have "Bug" and "bug".
            $unique = [];
            foreach ($this->source->order($field, $names) as $name) {
                $unique[mb_strtolower($name)] ??= $name;
            }
            $names = array_values($unique);
            $there = $this->isEmpty ? [] : ($this->fields[$field]['options'] ?? []);
            $known = array_map(mb_strtolower(...), $there);
            $all = [...$there, ...array_filter($names, static fn (string $n): bool => !\in_array(mb_strtolower($n), $known, true))];
            if ($all !== ($this->fields[$field]['options'] ?? [])) {
                $new[$field] = $all;
            }
        }

        return $new;
    }

    /** @param array<string, mixed> $seen */
    private function prepare(array $seen): void
    {
        $path = '/projects/'.$this->project['id'];
        foreach ($seen['statuses'] as $name => [$class]) {
            $name = (string) $name;
            if (!isset($this->statuses[mb_strtolower($name)])) {
                // Before the first status of a later kind, so that the board still reads from left to right.
                $order = array_keys(self::CLASSES);
                $all = array_values($this->statuses);
                usort($all, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);
                $position = \count(array_filter($all, static fn (array $s): bool => array_search($s['class'], $order, true) <= array_search($class, $order, true)));
                $this->vatra->call('POST', $path.'/statuses', ['name' => $name, 'class' => $class, 'position' => $position]);
                $this->statuses = [];
                foreach ($this->vatra->call('GET', $path.'/statuses')['items'] as $status) {
                    $this->statuses[mb_strtolower($status['name'])] = $status;
                }
            }
        }
        foreach ($this->newOptions($seen['options']) as $field => $options) {
            if (isset($this->fields[$field])) {
                $this->fields[$field] = $this->vatra->call('PATCH', "$path/fields/{$this->fields[$field]['id']}", ['options' => $options]);
            } else {
                $this->addField($field, ucfirst($field), 'choice', ['options' => $options]);
            }
        }
        foreach (['estimate' => ['Estimate', 'number', ['description' => 'In hours.']], 'story_points' => ['Story points', 'number', []], 'due_date' => ['Due date', 'date', []], 'tags' => ['Tags', 'tags', []]] as $field => [$name, $type, $more]) {
            if (isset($seen['fields'][$field]) && !isset($this->fields[$field])) {
                $this->addField($field, $name, $type, $more);
            }
        }
        $origin = $this->source->name();
        if (!isset($this->fields[$origin])) {
            $this->addField($origin, ucfirst($origin), 'text', ['description' => 'Where the task comes from. The import finds by it what is already here.']);
        }
    }

    /** @param array<string, mixed> $more */
    private function addField(string $key, string $name, string $type, array $more): void
    {
        $this->fields[$key] = $this->vatra->call('POST', "/projects/{$this->project['id']}/fields", ['key' => $key, 'name' => $name, 'type' => $type] + $more);
    }

    /** @return bool whether the number has stayed */
    private function create(Issue $issue): bool
    {
        $member = null === $issue->assignee ? null : $this->member($issue->assignee);
        $assignee = 'done' === $issue->class ? null : $member['id'] ?? null;
        $parent = null === $issue->parent ? null : $this->here[$issue->parent]['id'] ?? null;
        $facts = $issue->facts;
        if (null !== $issue->assignee && null === $assignee) {
            $facts['assignee'] = Adf::escape($issue->assignee);
        }
        $large = array_filter($issue->files, fn (File $f): bool => $f->size > $this->maxFile);
        if ([] !== $large) {
            $facts['files'] = implode(', ', array_map(static fn (File $f): string => '['.Adf::escape(strtr($f->name, '[]', '()'))."]($f->url)", $large));
        }
        // The parent may come later or live in another project, and then it stands in the text.
        $isParentLater = null !== $issue->parent && null === $parent;
        if ($isParentLater && !str_starts_with($issue->parent, $this->source->projectKey().'-')) {
            $facts['parent'] = $issue->parent;
            $isParentLater = false;
        }
        $body = [
            'title' => mb_substr($issue->title, 0, 255),
            'description' => $this->description($issue, $facts),
            'status_id' => $this->statuses[mb_strtolower($issue->status)]['id'],
            'parent_id' => $parent,
            'fields' => $this->values($issue) + [$this->source->name() => $issue->key],
        ];
        $this->state->begin($issue->key, $isParentLater ? $issue->parent : null, $assignee);
        $path = "/projects/{$this->project['id']}/tasks";
        $isKept = null !== $issue->number && $issue->number > $this->lastNumber;
        $body += $isKept ? ['number' => $issue->number] : [];
        $task = $this->vatra->call('POST', $path, $body, 'import-'.hash('sha256', $issue->key.json_encode($body, \JSON_THROW_ON_ERROR)));
        $this->lastNumber = $task['number'];
        $this->here[$issue->key] = ['id' => $task['id'], 'parent_id' => $task['parent_id']];

        return $isKept;
    }

    /** @return array<string, mixed> */
    private function values(Issue $issue): array
    {
        $values = $issue->values;
        if (isset($values['tags'])) {
            $values['tags'] = \array_slice(array_values(array_filter($values['tags'], static fn (string $t): bool => mb_strlen($t) <= 60)), 0, 30);
        }

        return $values;
    }

    /** @param array<string, string> $facts */
    private function description(Issue $issue, array $facts): string
    {
        $link = "[$issue->key]($issue->url)";
        $end = '---'."\n".$this->words->say('from', $link)."\n";
        foreach ($facts as $name => $fact) {
            $end .= "\n- ".$this->words->say($name).': '.str_replace("\n", "\n  ", $fact);
        }
        $text = $issue->text;
        if (mb_strlen($text.$end) > self::LONGEST_TEXT) {
            $text = mb_substr($text, 0, max(0, self::LONGEST_TEXT - mb_strlen($end)))."\n\n".$this->words->say('cut', $link);
        }

        return ('' === $text ? '' : $text."\n\n").$end;
    }

    /** @return int how many have come. A file is known by its name and size, so what has failed once comes the next time */
    private function files(Issue $issue, bool $isNew): int
    {
        $task = $this->here[$issue->key]['id'];
        $known = [];
        if (!$isNew && [] !== $issue->files) {
            foreach ($this->vatra->call('GET', "/tasks/$task/attachments")['items'] as $file) {
                $known[] = $file['name'].' '.$file['size'];
            }
        }
        $come = 0;
        foreach ($issue->files as $file) {
            if ($file->size > $this->maxFile || 0 === $file->size) {
                continue;
            }
            $place = array_search($file->name.' '.$file->size, $known, true);
            if (false !== $place) {
                unset($known[$place]); // Two files may have the same name and size.
                continue;
            }
            $content = tmpfile() ?: throw new \RuntimeException('Cannot create a temporary file.');
            try {
                patiently(ucfirst($this->source->name()), function () use ($file, $content): Answer {
                    ftruncate($content, 0);
                    rewind($content);
                    $this->source->download($file, $content);

                    return new Answer(200, [], []);
                });
                rewind($content);
                $this->vatra->attach($task, $file, (string) stream_get_contents($content));
                ++$come;
            } catch (Refusal $refusal) {
                if ($refusal->isTemporary()) {
                    throw $refusal;
                }
                say("$issue->key: \"$file->name\" has not come. {$refusal->getMessage()}");
            } finally {
                fclose($content);
            }
        }

        return $come;
    }

    /** @return int how many of the source have come */
    private function comment(Issue $issue, bool $isNew): int
    {
        if (0 === $issue->remarks) {
            return 0;
        }
        $task = $this->here[$issue->key]['id'];
        $known = [];
        if (!$isNew) {
            foreach ($this->vatra->all("/tasks/$task/comments") as $comment) {
                array_push($known, ...$this->source->idsIn($comment['body']));
            }
        }
        $remarks = array_values(array_filter($this->source->remarks($issue), static fn (Remark $r): bool => !\in_array($r->id, $known, true)));
        if ([] === $remarks) {
            return 0;
        }
        foreach ($this->pieces($remarks, max(10, self::THINGS_AT_MOST - \count($issue->files))) as $ids => $piece) {
            $this->vatra->call('POST', "/tasks/$task/comments", ['body' => $piece], 'import-'.hash('sha256', "$task $ids"));
        }

        return \count($remarks);
    }

    /**
     * @param non-empty-list<Remark> $remarks
     *
     * @return iterable<string, string> ids => one comment. The words of others stay under their names, and the author is the import
     */
    private function pieces(array $remarks, int $most): iterable
    {
        $together = (int) ceil(\count($remarks) / $most);
        $piece = [];
        $length = 0;
        foreach ($remarks as $remark) {
            // The address at the end of the first line is how a comment is known again.
            $head = '**'.Adf::escape($remark->author)."**, [$remark->at]($remark->url)";
            $text = $head."\n\n".$remark->text;
            if (mb_strlen($text) > self::LONGEST_COMMENT) {
                $text = mb_substr($text, 0, self::LONGEST_COMMENT)."\n\n".$this->words->say('cut', $remark->url);
            }
            if ([] !== $piece && (\count($piece) === $together || $length + mb_strlen($text) > self::LONGEST_COMMENT)) {
                yield implode(',', array_keys($piece)) => implode("\n\n---\n\n", $piece);
                $piece = [];
                $length = 0;
            }
            $piece[$remark->id] = $text;
            $length += mb_strlen($text);
        }
        yield implode(',', array_keys($piece)) => implode("\n\n---\n\n", $piece);
    }

    /** Who does the task and what it is a part of come last and together, so that nobody hears of old comments, or twice of one task. */
    private function finish(string $key): void
    {
        $left = $this->state->unfinished($key);
        if (null === $left || !isset($this->here[$key])) {
            return;
        }
        $change = array_filter(['assignee_id' => $left['assignee'], 'parent_id' => null === $left['parent'] ? null : $this->here[$left['parent']]['id'] ?? null]);
        if (null !== $left['parent'] && !isset($change['parent_id'])) {
            say("$key does not stand under $left[parent]: it has not been imported.");
        }
        if ([] !== $change) {
            try {
                $this->vatra->change($this->here[$key]['id'], $change);
            } catch (Refusal $refusal) {
                if ($refusal->isTemporary()) {
                    throw $refusal;
                }
                say("$key has come, but not who does it or what it is a part of: {$refusal->getMessage()}");
            }
        }
        $this->state->finish($key);
    }

    private static function megabytes(int $bytes): string
    {
        return round($bytes / 1024 / 1024, 1).' MB';
    }

    /** @return array{id: string, name: string}|null */
    private function member(string $name): ?array
    {
        return $this->members[mb_strtolower($this->people[$name] ?? $name)] ?? null;
    }
}
