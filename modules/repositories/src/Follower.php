<?php

declare(strict_types=1);

namespace Vatra\Repositories;

/** Follows one repository and tells its news to the tasks that pull requests name. */
final class Follower
{
    private const int MAX_PAUSE = 900;
    private const int TRIES = 5;

    private int $failures = 0;
    private float $notBefore = 0;
    /** @var array<string, list<array<string, mixed>>> project id => statuses, for one round */
    private array $statuses = [];

    /**
     * @param array<string, string> $move         state of a pull request => name of a status
     * @param list<string>|null     $only         keys of projects, null for all where the module is
     * @param bool                  $trustForeign whether to listen to pull requests from copies of the repository before they are merged
     */
    public function __construct(
        private readonly Provider $provider,
        private readonly Vatra $vatra,
        private readonly State $state,
        private readonly Words $words,
        private readonly array $move,
        private readonly ?array $only,
        private readonly bool $trustForeign,
    ) {
    }

    /** One place that does not answer must not hold the others, so everyone waits on their own, longer every time. */
    public function round(): void
    {
        if (microtime(true) < $this->notBefore) {
            return;
        }
        try {
            $this->follow();
            $this->failures = 0;
        } catch (Refusal $refusal) {
            $pause = max($refusal->wait, min(self::MAX_PAUSE, 10 * 2 ** min($this->failures++, 7)));
            $this->notBefore = microtime(true) + $pause;
            say(\sprintf('%s: %s (%d). Next try in %d s.', $this->provider->name(), $refusal->getMessage(), $refusal->status, $pause));
        }
    }

    private function follow(): void
    {
        $name = $this->provider->name();
        $since = $this->state->since($name);
        $changed = $this->provider->changed($since);
        if (null === $since) {
            // In a repository it has just met, it starts from now and leaves the past alone.
            isset($changed[0]) ? $this->state->done($name, $changed[0]) : $this->state->begin($name);

            return;
        }
        $this->statuses = [];
        $projects = null;
        foreach ($changed as $pull) {
            if ($this->state->isKnown($name, $pull)) {
                continue;
            }
            $said = $this->isHeard($pull) ? $this->tell($pull, $projects ??= $this->projects()) : [];
            $this->state->done($name, $pull, $said);
        }
        $this->provider->finished();
    }

    /** Anyone on the internet can open a pull request in a public repository. Merging it is already the word of the team. */
    private function isHeard(PullRequest $pull): bool
    {
        return $this->trustForeign || !$pull->isForeign || 'merged' === $pull->state;
    }

    /** @return array<string, string> key => id */
    private function projects(): array
    {
        foreach ($this->vatra->call('GET', '/workspaces')['items'] as $workspace) {
            if ($workspace['suspended'] ?? false) {
                throw new Refusal(403, 'Vatra: the module is suspended', reason: 'suspended');
            }
        }
        $projects = [];
        foreach ($this->vatra->call('GET', '/projects')['items'] as $project) {
            if (null === $this->only || \in_array($project['key'], $this->only, true)) {
                $projects[$project['key']][] = $project['id'];
            }
        }
        foreach ($projects as $key => $ids) {
            if (\count($ids) > 1) {
                say("Several projects have the key $key, so it is not clear which one is meant. The module leaves them alone.");
                unset($projects[$key]);
            }
        }

        return array_map(static fn (array $ids): string => $ids[0], $projects);
    }

    /**
     * @param array<string, string> $projects
     *
     * @return array<string, array{string, bool}> see State::done()
     */
    private function tell(PullRequest $pull, array $projects): array
    {
        $said = [];
        foreach (self::named($pull) as $key => $doesIt) {
            [$project, $number] = explode('-', (string) $key);
            if (!isset($projects[$project])) {
                continue;
            }
            $task = $this->vatra->call('GET', "/projects/$projects[$project]/tasks?number=$number")['items'][0] ?? null;
            if (null === $task) {
                continue;
            }
            $before = $this->state->said($this->provider->name(), $pull->number, $task['id']);
            if ($before === $pull->state || (null === $before && 'closed' === $pull->state)) {
                continue;
            }
            try {
                $this->news($pull, $task, $before, $doesIt);
            } catch (Refusal $refusal) {
                if ($refusal->isTemporary()) {
                    throw $refusal;
                }
                say("$key: {$refusal->getMessage()}");
            }
            $said[$task['id']] = [$pull->state, $doesIt];
        }

        return $said;
    }

    /** @param array<string, mixed> $task */
    private function news(PullRequest $pull, array $task, ?string $before, bool $doesIt): void
    {
        $target = $doesIt ? $this->target($pull, $task) : null;
        $others = null !== $target && 'done' === $target['class'] ? $this->state->othersOpen($this->provider->name(), $pull->number, $task['id']) : 0;
        $what = 'open' !== $pull->state ? $pull->state : ['draft' => 'ready', 'closed' => 'again', 'merged' => 'again'][$before ?? ''] ?? 'open';
        $text = $this->words->say($what, [
            'who' => Words::plain($pull->author),
            'link' => \sprintf('[%s](%s)', Words::plain($this->short($pull)), $pull->url),
            'title' => Words::plain($pull->title),
        ]);
        $this->comment($pull, $task, 0 === $others ? $text : $text."\n\n".$this->words->say('others', ['count' => (string) $others]));
        if (null === $target || $others > 0) {
            return;
        }
        $why = $this->moveTo($target, $task, $this->words->say('note', ['name' => $this->short($pull)]));
        if (null !== $why) {
            $this->comment($pull, $task, $this->words->say('refused', ['status' => Words::plain($target['name']), 'why' => Words::plain($why)]));
        }
    }

    /**
     * Where the task should go because of this, null when it should stay.
     *
     * @param array<string, mixed> $task
     *
     * @return array<string, mixed>|null
     */
    private function target(PullRequest $pull, array $task): ?array
    {
        $wanted = $this->move[$pull->state] ?? null;
        if (null === $wanted) {
            return null;
        }
        $project = $task['project_id'];
        $this->statuses[$project] ??= $this->vatra->call('GET', "/projects/$project/statuses")['items'];
        foreach ($this->statuses[$project] as $status) {
            if (mb_strtolower($status['name']) === mb_strtolower($wanted)) {
                // What people have finished is not taken back by a program.
                return $status['id'] === $task['status']['id'] || ('done' === $task['status']['class'] && 'done' !== $status['class']) ? null : $status;
            }
        }
        say("{$task['key']}: the project has no status \"$wanted\", so the task stays where it is.");

        return null;
    }

    /**
     * @param array<string, mixed> $target
     * @param array<string, mixed> $task
     *
     * @return string|null why it was refused. If a rule asks for approval, the request is made, and that is no refusal
     */
    private function moveTo(array $target, array $task, string $note): ?string
    {
        for ($try = 1;; ++$try) {
            try {
                $this->vatra->call('PATCH', '/tasks/'.$task['id'], ['version' => $task['version'], 'status_id' => $target['id'], 'note' => $note]);

                return null;
            } catch (Refusal $refusal) {
                if ($refusal->isTemporary()) {
                    throw $refusal;
                }
                if ('version_conflict' !== $refusal->reason || self::TRIES === $try) {
                    return $refusal->getMessage();
                }
                $task = $this->vatra->call('GET', '/tasks/'.$task['id']);
                if ($task['status']['id'] === $target['id']) {
                    return null;
                }
            }
        }
    }

    /** @param array<string, mixed> $task */
    private function comment(PullRequest $pull, array $task, string $text): void
    {
        // The key makes a repeated word harmless, if the program stops before it remembers that it was said.
        $key = 'repositories-'.hash('sha256', implode("\n", [$this->provider->name(), $pull->number, $pull->state, $pull->updatedAt, $task['id'], $text]));
        $this->vatra->call('POST', "/tasks/{$task['id']}/comments", ['body' => $text], $key);
    }

    private function short(PullRequest $pull): string
    {
        return explode(':', $this->provider->name(), 2)[1].'#'.$pull->number;
    }

    /**
     * Keys of tasks. The title and the branch say what a pull request does, the text may mention anything.
     *
     * @return array<string, bool> key => whether the pull request does this task
     */
    private static function named(PullRequest $pull): array
    {
        $find = static function (string $text): array {
            preg_match_all('/(?<![A-Za-z0-9])([A-Z][A-Z0-9]{1,9}-[1-9]\d{0,8})(?![A-Za-z0-9])/', $text, $found);

            return $found[1];
        };

        // Branches are mostly written in small letters.
        return array_fill_keys([...$find($pull->title), ...$find(strtoupper($pull->branch))], true) + array_fill_keys($find($pull->text), false);
    }
}
