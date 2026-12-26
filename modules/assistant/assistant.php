<?php

declare(strict_types=1);

/**
 * An assistant that takes part in Vatra like everyone else. Mention it in a comment to a task.
 *
 *     php assistant.php config.json --join <invitation code>   the first time
 *     php assistant.php config.json                            works until stopped
 *     php assistant.php config.json --once                     one round, for cron
 *
 * The key of the model can also come from the environment: ASSISTANT_API_KEY.
 */

namespace Vatra\Assistant;

if (\PHP_SAPI !== 'cli') {
    exit(1);
}
foreach (['Http', 'Chat', 'Vatra', 'Project', 'Words', 'Plan', 'State', 'Assistant'] as $file) {
    require __DIR__.'/src/'.$file.'.php';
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

$file = $argv[1] ?? stop('Usage: php assistant.php config.json [--join <invitation code>] [--once]');
$config = json_decode((string) @file_get_contents($file), true);
if (!\is_array($config) || !\is_string($config['vatra'] ?? null)) {
    stop("Cannot read $file, or it is not JSON with \"vatra\", the address.");
}
$address = rtrim($config['vatra'], '/');
$key = getenv('ASSISTANT_API_KEY');
$model = (false === $key ? [] : ['api_key' => $key]) + ($config['model'] ?? []);
try {
    Chat::open($model, '', []);
} catch (\InvalidArgumentException $error) {
    stop('"model" in the config: '.$error->getMessage());
}

$lock = fopen($file.'.lock', 'c');
if (false === $lock || !flock($lock, \LOCK_EX | \LOCK_NB)) {
    stop('Another assistant already works with this config.');
}
$state = new State($file.'.state');
$code = $argv[array_search('--join', $argv, true) + 1] ?? null;
if (null === $state->token()) {
    if (!\in_array('--join', $argv, true) || null === $code) {
        stop('The first time it needs an invitation: --join <code>. Create one in the settings of the project.');
    }
    try {
        $joined = (new Vatra($address, null))->call('POST', '/invitations/accept', ['code' => $code, 'name' => $config['name'] ?? 'Assistant', 'label' => 'assistant']);
    } catch (Refusal $refusal) {
        stop('Vatra: '.$refusal->getMessage());
    }
    $state->joined($joined['token'], $joined['actor']['id'], $joined['actor']['name']);
} elseif (\in_array('--join', $argv, true)) {
    try {
        (new Vatra($address, $state->token()))->call('POST', '/invitations/accept', ['code' => (string) $code]);
    } catch (Refusal $refusal) {
        stop('Vatra: '.$refusal->getMessage());
    }
}

$assistant = new Assistant(new Vatra($address, $state->token()), $state, $model, max(1, (int) ($config['answers_per_hour'] ?? 10)));
$pause = $every = max(1, (int) ($config['every_seconds'] ?? 5));
while (true) {
    try {
        $assistant->round();
        $pause = $every;
    } catch (Refusal $refusal) {
        $pause = max($refusal->wait, min(300, 2 * $pause));
        say("Vatra: {$refusal->getMessage()} ({$refusal->status}). Next try in $pause s.");
        if (401 === $refusal->status) {
            stop('The token does not work any more. To let the assistant in again, delete the .state file and send a new invitation.');
        }
    }
    if (\in_array('--once', $argv, true)) {
        exit(0);
    }
    sleep($pause);
}
