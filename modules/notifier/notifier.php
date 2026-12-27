<?php

declare(strict_types=1);

/**
 * Tells people and programs outside what has come to their inbox in Vatra.
 *
 *     php notifier.php config.json           works until stopped
 *     php notifier.php config.json --once    one round, for cron
 *
 * A separate program: it knows only the address of Vatra and the tokens it was given, and sees no more than their owners.
 * It never marks anything as read, that is for the owner to do. It remembers what it has already sent in <config>.state.
 */

namespace Vatra\Notifier;

if (\PHP_SAPI !== 'cli') {
    exit(1);
}

final class Http
{
    /**
     * @param list<string>              $headers
     * @param array<string, mixed>|null $body
     *
     * @return array{int, array<string, mixed>, int} status (0 when there was no answer), body and seconds to wait
     */
    public static function send(string $method, string $url, array $headers, ?array $body): array
    {
        if (null !== $body) {
            $headers[] = 'Content-Type: application/json';
        }
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => $headers,
            'content' => null === $body ? '' : json_encode($body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'timeout' => 15,
            'ignore_errors' => true,
            'follow_location' => 0, // A redirect could carry the token to another place.
        ]]);
        $stream = @fopen($url, 'r', false, $context);
        if (false === $stream) {
            return [0, [], 0];
        }
        $answer = (string) stream_get_contents($stream);
        $lines = stream_get_meta_data($stream)['wrapper_data'] ?? [];
        fclose($stream);
        preg_match('#^HTTP/\S+ (\d+)#', $lines[0] ?? '', $status);
        $wait = 0;
        foreach ($lines as $line) {
            if (1 === preg_match('/^Retry-After: *(\d+)/i', $line, $m)) {
                $wait = (int) $m[1];
            }
        }
        $data = json_decode($answer, true);

        return [(int) ($status[1] ?? 0), \is_array($data) ? $data : [], $wait];
    }
}

/** One owner of a token and the place where they want to be told. */
final class Subscriber
{
    /** Longer lists are told as a number: nobody reads two hundred lines in a messenger. */
    private const int DETAILS = 10;
    private const int MAX_PAUSE = 900;
    /** Telegram refuses anything longer than 4096. */
    private const int MAX_TEXT = 4000;

    private int $failures = 0;
    private float $notBefore = 0;

    /**
     * @param array<string, mixed> $to
     * @param list<string>         $sent ids that have been sent and are still in the inbox
     */
    public function __construct(
        private readonly string $vatra,
        #[\SensitiveParameter] private readonly string $token,
        private readonly array $to,
        public array $sent,
    ) {
    }

    /** What the state is kept under. The token itself never gets into the file. */
    public function name(): string
    {
        return substr(hash('sha256', $this->token.json_encode($this->to)), 0, 16);
    }

    /** @return bool whether there is something new to remember */
    public function round(): bool
    {
        if (microtime(true) < $this->notBefore) {
            return false;
        }
        [$items, $isWhole] = $this->inbox();
        if (null === $items) {
            return false;
        }
        $new = array_values(array_filter($items, fn (array $item): bool => !\in_array($item['id'], $this->sent, true)));
        // What is no longer in the inbox does not have to be remembered.
        $still = $isWhole ? array_values(array_intersect($this->sent, array_column($items, 'id'))) : $this->sent;
        if ([] !== $new && !$this->deliver($new)) {
            return false;
        }
        $this->failures = 0;
        $remembered = [...$still, ...array_column($new, 'id')];
        $isChanged = $remembered !== $this->sent;
        $this->sent = $remembered;

        return $isChanged;
    }

    /** @return array{list<array<string, mixed>>|null, bool} */
    private function inbox(): array
    {
        $items = [];
        $after = '';
        do {
            [$status, $page, $wait] = Http::send('GET', $this->vatra.'/api/v1/inbox?limit=200'.$after, ['Authorization: Bearer '.$this->token], null);
            if (200 !== $status) {
                $this->fail('Vatra', $status, $page['detail'] ?? '', $wait);

                return [null, false];
            }
            array_push($items, ...$page['items']);
            $after = '&after='.$page['next'];
        } while (null !== $page['next'] && \count($items) < 1000);

        return [$items, null === $page['next']];
    }

    /** @param non-empty-list<array<string, mixed>> $items */
    private function deliver(array $items): bool
    {
        [$status, $answer, $wait] = match ($this->to['type']) {
            'telegram' => Http::send('POST', rtrim($this->to['api'] ?? 'https://api.telegram.org', '/').'/bot'.$this->to['bot_token'].'/sendMessage', [], [
                'chat_id' => $this->to['chat_id'],
                'text' => self::text($items),
            ]),
            'webhook' => Http::send('POST', $this->to['url'], array_map(
                static fn (string $name, string $value): string => $name.': '.$value,
                array_keys($this->to['headers'] ?? []),
                $this->to['headers'] ?? [],
            ), ['text' => self::text($items), 'items' => $items]),
        };
        if ($status >= 200 && $status < 300) {
            return true;
        }
        $this->fail($this->to['type'], $status, $answer['description'] ?? '', $wait);

        return false;
    }

    /** @param non-empty-list<array<string, mixed>> $items */
    public static function text(array $items): string
    {
        $lines = array_map(self::line(...), \array_slice($items, 0, self::DETAILS));
        $rest = \count($items) - \count($lines);
        if ($rest > 0) {
            $lines[] = \sprintf('And %d more.', $rest);
        }

        $text = implode("\n", $lines);

        return mb_strlen($text) > self::MAX_TEXT ? mb_substr($text, 0, self::MAX_TEXT).'…' : $text;
    }

    /** @param array<string, mixed> $item */
    private static function line(array $item): string
    {
        $event = $item['event'];
        $who = $event['actor']['name'];
        $what = match ($item['reason']) {
            'mentioned' => $who.' mentioned you',
            'approval_needed' => $who.' needs your approval',
            'approval_answered' => $who.('approval.rejected' === $event['action'] ? ' rejected your request' : ' approved your request'),
            'approval_lapsed' => 'Your request is no longer valid, '.$who.' changed the task or the rules. Ask again if you still need it',
            'decision_needed' => $who.' proposes a decision and waits for your word',
            'decision_answered' => $who.('decision.rejected' === $event['action'] ? ' rejected your decision' : ' accepted your decision'),
            'decision_made' => $who.' made a decision',
            'assigned' => $who.' assigned this to you',
            'unassigned' => $who.' took this off you',
            'task_changed' => $who.' changed the task',
            'commented' => $who.' commented',
            'attached' => $who.' attached '.($event['changes']['name']['to'] ?? 'a file'),
            'membership' => $who.' changed your place in the project',
            default => $who.': '.$event['action'], // A newer Vatra may know more reasons than this program.
        };
        $about = null === $item['task'] ? $item['project']['key'] : $item['task']['key'].' '.$item['task']['title'];
        $words = $event['note'] ?? $event['changes']['body']['to'] ?? $event['changes']['what']['to'] ?? '';
        $words = trim((string) preg_replace('/\s+/u', ' ', $words));
        if (mb_strlen($words) > 200) {
            $words = mb_substr($words, 0, 200).'…';
        }

        return $about."\n".$what.('' === $words ? '.' : ': '.$words)."\n";
    }

    /** One place that does not answer must not hold the others, so everyone waits on their own, longer every time. */
    private function fail(string $where, int $status, string $detail, int $wait): void
    {
        $pause = max($wait, min(self::MAX_PAUSE, 10 * 2 ** min($this->failures++, 7)));
        $this->notBefore = microtime(true) + $pause;
        say(\sprintf('%s: %s %s. Next try in %d s.', $this->name(), $where, 0 === $status ? 'does not answer' : 'answered '.$status, $pause).('' === $detail ? '' : ' '.$detail));
    }
}

function say(string $line): void
{
    fwrite(\STDERR, date('Y-m-d H:i:s ').$line."\n");
}

function stop(string $line): never
{
    say($line);
    exit(1);
}

/**
 * @param array<string, mixed> $config
 * @param array<string, mixed> $state
 *
 * @return list<Subscriber>
 */
function subscribers(array $config, array $state): array
{
    if (!\is_string($config['vatra'] ?? null) || !\is_array($config['subscribers'] ?? null) || [] === $config['subscribers']) {
        stop('The config needs "vatra", the address, and "subscribers", a list.');
    }
    $subscribers = [];
    foreach ($config['subscribers'] as $i => $entry) {
        $to = $entry['to'] ?? [];
        $needed = ['telegram' => ['bot_token', 'chat_id'], 'webhook' => ['url']][$to['type'] ?? ''] ?? stop("Subscriber $i: \"to.type\" must be telegram or webhook.");
        foreach ($needed as $field) {
            if (!isset($to[$field])) {
                stop("Subscriber $i: \"to.$field\" is missing.");
            }
        }
        $token = $entry['token'] ?? stop("Subscriber $i: \"token\" is missing.");
        $subscriber = new Subscriber(rtrim($config['vatra'], '/'), $token, $to, []);
        $subscriber->sent = $state[$subscriber->name()] ?? [];
        $subscribers[] = $subscriber;
    }

    return $subscribers;
}

$file = $argv[1] ?? stop('Usage: php notifier.php config.json [--once]');
$config = json_decode((string) @file_get_contents($file), true);
if (!\is_array($config)) {
    stop("Cannot read $file, or it is not JSON.");
}
$stateFile = $file.'.state';
$lock = fopen($stateFile.'.lock', 'c');
if (false === $lock || !flock($lock, \LOCK_EX | \LOCK_NB)) {
    stop('Another notifier already works with this config.');
}
$state = json_decode((string) @file_get_contents($stateFile), true);
$subscribers = subscribers($config, \is_array($state) ? $state : []);
$every = max(1, (int) ($config['every_seconds'] ?? 15));

while (true) {
    foreach ($subscribers as $subscriber) {
        if ($subscriber->round()) {
            // Written after every delivery and in one move, so that a crash neither repeats much nor spoils the file.
            $state = [];
            foreach ($subscribers as $each) {
                $state[$each->name()] = $each->sent;
            }
            file_put_contents($stateFile.'.new', json_encode($state, \JSON_THROW_ON_ERROR));
            rename($stateFile.'.new', $stateFile);
        }
    }
    if (\in_array('--once', $argv, true)) {
        exit(0);
    }
    sleep($every);
}
