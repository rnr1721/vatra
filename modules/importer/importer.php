<?php

declare(strict_types=1);

/**
 * Moves a project from another tracker into Vatra. By default it only looks and says what it would do.
 *
 *     php importer.php config.json --join <invitation code>   the first time
 *     php importer.php config.json                            look once more
 *     php importer.php config.json --go                       import
 *
 * It can be run again: new tasks and comments are added, and what is already here is left alone.
 */

namespace Vatra\Importer;

if (\PHP_SAPI !== 'cli') {
    exit(1);
}
foreach (['Http', 'Vatra', 'State', 'Words', 'Source', 'Adf', 'Jira', 'Import'] as $file) {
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

// A file is held in memory while it is sent.
ini_set('memory_limit', '1G');

$file = $argv[1] ?? stop('Usage: php importer.php config.json [--join <invitation code>] [--go]');
$config = json_decode((string) @file_get_contents($file), true);
if (!\is_array($config) || !\is_string($config['vatra'] ?? null) || !\is_array($config['source'] ?? null)) {
    stop("Cannot read $file, or it is not JSON with \"vatra\", the address, and \"source\".");
}
try {
    $source = open($config['source']);
    $words = new Words($config['language'] ?? 'en');
} catch (\InvalidArgumentException $error) {
    stop($error->getMessage());
}
$lock = fopen($file.'.lock', 'c');
if (false === $lock || !flock($lock, \LOCK_EX | \LOCK_NB)) {
    stop('Another import already works with this config.');
}
$address = rtrim($config['vatra'], '/');
$state = new State($file.'.state');

try {
    $place = array_search('--join', $argv, true);
    if (false !== $place) {
        $code = $argv[$place + 1] ?? stop('--join needs an invitation code.');
        $joined = (new Vatra($address, $state->token()))->call('POST', '/invitations/accept', ['code' => $code] + (null === $state->token() ? ['name' => $config['name'] ?? 'Import', 'label' => 'module'] : []));
        if (null === $state->token()) {
            $state->joined($joined['token']);
        }
    }
    if (null === $state->token()) {
        stop('The first time it needs an invitation: --join <code>. Create one in the settings of the project, with the role Owner.');
    }
    $import = new Import($source, new Vatra($address, $state->token()), $state, $words, $config['project'] ?? null, $config['people'] ?? []);
    if (\in_array('--go', $argv, true)) {
        $import->go();
    } elseif ($import->look()) {
        echo "\nNothing has been written. To import, run the same with --go.\n";
    }
} catch (Refusal $refusal) {
    stop($refusal->getMessage()." ({$refusal->status}). Nothing is lost: run the same again, and it goes on.");
}
