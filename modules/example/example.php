<?php

declare(strict_types=1);

/**
 * An example of a module: asks for a description when someone creates a task without one.
 *
 *     php example.php <address of Vatra> <invitation code, only the first time>
 *
 * It keeps its token and its place in the journal in example.json next to it. See docs/modules.md.
 */

const STATE = __DIR__.'/example.json';

/** What this module does. Change it, and you have your own. */
function react(array $event, string $me): void
{
    if ('task.created' !== $event['action'] || $me === $event['actor']['id']) {
        return;
    }
    $task = call('GET', '/tasks/'.$event['task_id']);
    if (null === $task['description']) {
        // The key makes a repeated event harmless.
        call('POST', "/tasks/{$task['id']}/comments", [
            'body' => 'What has to be true for this to be done? A line in the description will save questions later.',
            'mentions' => [$event['actor']['id']],
        ], "example-{$task['project_id']}-{$event['number']}");
    }
}

function call(string $method, string $path, ?array $body = null, ?string $key = null): array
{
    global $address, $state;
    while (true) {
        $stream = @fopen("$address/api/v1$path", 'r', false, stream_context_create(['http' => [
            'method' => $method,
            'header' => array_filter([
                isset($state['token']) ? 'Authorization: Bearer '.$state['token'] : null,
                null === $key ? null : 'Idempotency-Key: '.$key,
            ]),
            'content' => null === $body ? '' : json_encode($body),
            'timeout' => 15,
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]));
        $headers = false === $stream ? [] : stream_get_meta_data($stream)['wrapper_data'];
        $answer = false === $stream ? '' : stream_get_contents($stream);
        $status = (int) (explode(' ', $headers[0] ?? '')[1] ?? 0);
        if ($status >= 200 && $status < 300) {
            return json_decode($answer, true) ?? [];
        }
        if (!in_array($status, [0, 429, 502, 503], true)) {
            exit("$method $path: $status $answer\n");
        }
        // No answer, or "later": nothing has been lost, so just wait.
        $wait = array_values(preg_filter('/^Retry-After: *(\d+)$/i', '$1', $headers))[0] ?? 5;
        fwrite(STDERR, "Vatra does not answer or asks to wait, next try in $wait s.\n");
        sleep((int) $wait);
    }
}

function remember(array $state): void
{
    file_put_contents(STATE.'.new', json_encode($state, JSON_PRETTY_PRINT));
    chmod(STATE.'.new', 0600);
    rename(STATE.'.new', STATE);
}

$address = rtrim($argv[1] ?? exit("Usage: php example.php <address of Vatra> <invitation code, only the first time>\n"), '/');
$state = is_file(STATE) ? json_decode(file_get_contents(STATE), true) : [];
if (!isset($state['token'])) {
    $joined = call('POST', '/invitations/accept', ['code' => $argv[2] ?? exit("The first start needs an invitation code.\n"), 'name' => 'Example module']);
    $state = ['token' => $joined['token'], 'me' => $joined['actor']['id'], 'seen' => []];
    remember($state);
}

while (true) {
    foreach (call('GET', '/projects')['items'] as $project) {
        // In a project it has just joined, it starts from now and leaves the past alone.
        $state['seen'][$project['id']] ??= $project['last_event'];
        do {
            $page = call('GET', "/projects/{$project['id']}/events?limit=200&after={$state['seen'][$project['id']]}");
            foreach ($page['items'] as $event) {
                react($event, $state['me']);
                // Only after the work: if the program stops in between, it will see this event again.
                $state['seen'][$project['id']] = $event['number'];
                remember($state);
            }
        } while (null !== $page['next']);
    }
    remember($state);
    sleep(3);
}
