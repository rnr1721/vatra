<?php

declare(strict_types=1);

/**
 * Tells tasks in Vatra what happens to the pull requests that name them.
 *
 *     php repositories.php config.json --join <invitation code>   the first time
 *     php repositories.php config.json                            works until stopped
 *     php repositories.php config.json --once                     one round, for cron
 *
 * It asks GitHub and Bitbucket itself, so nothing has to be opened to the outside.
 * Tokens can also come from the environment: GITHUB_TOKEN, BITBUCKET_TOKEN.
 */

namespace Vatra\Repositories;

if (\PHP_SAPI !== 'cli') {
    exit(1);
}
foreach (['Http', 'Vatra', 'State', 'Words', 'Provider', 'GitHub', 'Bitbucket', 'Follower'] as $class) {
    require __DIR__.'/src/'.$class.'.php';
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

$file = $argv[1] ?? stop('Usage: php repositories.php config.json [--join <invitation code>] [--once]');
$config = json_decode((string) @file_get_contents($file), true);
if (!\is_array($config) || !\is_string($config['vatra'] ?? null) || !\is_array($config['repositories'] ?? null) || [] === $config['repositories']) {
    stop("Cannot read $file, or it is not JSON with \"vatra\", the address, and \"repositories\", a list.");
}
$lock = fopen($file.'.lock', 'c');
if (false === $lock || !flock($lock, \LOCK_EX | \LOCK_NB)) {
    stop('Another program already works with this config.');
}
$address = rtrim($config['vatra'], '/');
$state = new State($file.'.state');

// The config first: an invitation works once and must not be spent on a mistake.
$follow = static function (Vatra $vatra) use ($config, $state): array {
    $followers = [];
    foreach ($config['repositories'] as $i => $entry) {
        try {
            $words = new Words($config['language'] ?? 'en');
            $provider = Provider::open($entry);
            $move = $entry['move'] ?? [];
            if (!\is_array($move) || $move !== array_filter($move, \is_string(...)) || [] !== array_diff(array_keys($move), PullRequest::STATES)) {
                throw new \InvalidArgumentException('"move" must name statuses for some of: '.implode(', ', PullRequest::STATES).'.');
            }
            if (isset($followers[$provider->name()])) {
                throw new \InvalidArgumentException('this repository is already in the list.');
            }
            $followers[$provider->name()] = new Follower($provider, $vatra, $state, $words, $move, $entry['projects'] ?? null, true === ($entry['trust_forks'] ?? false));
        } catch (\InvalidArgumentException $error) {
            stop('Repository '.($i + 1).': '.$error->getMessage());
        }
    }

    return $followers;
};
$follow(new Vatra($address, null));

$place = array_search('--join', $argv, true);
$code = false === $place ? null : $argv[$place + 1] ?? stop('--join needs an invitation code.');
if (null === $state->token() && null === $code) {
    stop('The first time it needs an invitation: --join <code>. Create one in the settings of the project.');
}
if (null !== $code) {
    try {
        $joined = (new Vatra($address, $state->token()))->call('POST', '/invitations/accept', ['code' => $code] + (null === $state->token() ? ['name' => $config['name'] ?? 'Repositories', 'label' => 'module'] : []));
    } catch (Refusal $refusal) {
        stop('Vatra: '.$refusal->getMessage());
    }
    if (null === $state->token()) {
        $state->joined($joined['token']);
    }
}

$followers = $follow(new Vatra($address, $state->token()));
$every = max(5, (int) ($config['every_seconds'] ?? 60));
while (true) {
    foreach ($followers as $follower) {
        $follower->round();
    }
    if (\in_array('--once', $argv, true)) {
        exit(0);
    }
    sleep($every);
}
