<?php

declare(strict_types=1);

// Runs the module as it is run in life: a real Vatra that has just been started, and a GitHub that says what the test wants.
//   ./start > access.json &   php modules/repositories/tests/run.php access.json

$access = json_decode(strtok(file_get_contents($argv[1]), "\n"), true);
$dir = sys_get_temp_dir().'/vatra-repositories-'.bin2hex(random_bytes(4));
mkdir($dir);
$port = 8700 + random_int(0, 90);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__.'/fake.php'], [['pipe', 'r'], ['file', $dir.'/server.log', 'w'], ['file', $dir.'/server.log', 'a']], $pipes, null, ['FAKE_DIR' => $dir, 'VATRA' => str_replace('/api/v1', '', $access['api'])] + getenv());
register_shutdown_function(static function () use ($server, $dir): void {
    proc_terminate($server);
    array_map('unlink', glob($dir.'/*'));
    @rmdir($dir);
});
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); ++$i) {
    usleep(100000);
}

$checks = 0;
$same = static function (mixed $expected, mixed $actual, string $what) use (&$checks): void {
    ++$checks;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAILED: $what\nexpected ".json_encode($expected, JSON_UNESCAPED_UNICODE)."\nactual   ".json_encode($actual, JSON_UNESCAPED_UNICODE)."\n");
        exit(1);
    }
};
$has = static function (string $part, string $whole, string $what) use ($same): void {
    str_contains($whole, $part) ? $same(true, true, $what) : $same($part, $whole, $what);
};
$api = static function (string $method, string $path, ?array $body = null) use ($access): array {
    $answer = file_get_contents($access['api'].$path, false, stream_context_create(['http' => ['method' => $method, 'header' => ['Authorization: Bearer '.$access['token'], 'Content-Type: application/json'], 'content' => null === $body ? '' : json_encode((object) $body), 'ignore_errors' => true]]));
    $data = json_decode($answer, true) ?? [];
    if (is_int($data['status'] ?? null) && $data['status'] >= 400) {
        throw new RuntimeException("$method $path: $answer");
    }

    return $data;
};

// A project with the key K, one task for every case, and an invitation for the module
$K = 'R'.random_int(1000, 9999);
$workspace = "/workspaces/{$access['workspace']['id']}";
$P = '/projects/'.$api('POST', $workspace.'/projects', ['key' => $K, 'name' => 'Shop'])['id'];
$secret = 'S'.random_int(1000, 9999);
$foreign = $api('POST', '/projects/'.$api('POST', $workspace.'/projects', ['key' => $secret, 'name' => 'Secret'])['id'].'/tasks', ['title' => 'Not for the module'])['id'];
$roles = array_column($api('GET', $P.'/roles')['items'], 'id', 'name');
$invitation = $api('POST', $workspace.'/invitations', ['project_id' => substr($P, 10), 'role_ids' => [$roles['Contributor']]])['code'];
$new = static fn (string $title): string => $api('POST', $P.'/tasks', ['title' => $title])['id'];
$said = static fn (string $task): array => array_column($api('GET', "/tasks/$task/comments?limit=200")['items'], 'body');
$status = static fn (string $task): string => $api('GET', '/tasks/'.$task)['status']['name'];

$clock = 0;
$world = ['octo/shop' => [], 'octo/api' => []];
$pull = static function (int $number, array $more, string $repository = 'octo/shop') use (&$world, &$clock): void {
    $old = $world[$repository][$number] ?? ['number' => $number, 'state' => 'open', 'draft' => false, 'merged_at' => null, 'title' => 'Nothing', 'body' => null, 'html_url' => 'octo/api' === $repository ? "https://bitbucket.org/$repository/pull-requests/$number" : "https://github.com/$repository/pull/$number", 'user' => ['login' => 'rita'], 'head' => ['ref' => 'patch', 'repo' => ['id' => 1]], 'base' => ['repo' => ['id' => 1]]];
    $world[$repository][$number] = $more + ['updated_at' => sprintf('2026-12-27T10:%02d:%02dZ', intdiv(++$clock, 60), $clock % 60)] + $old;
};
$configure = static fn (array $first = [], array $more = [], array $second = []) => file_put_contents($dir.'/config.json', json_encode($more + ['vatra' => "http://127.0.0.1:$port", 'repositories' => [
    $first + ['provider' => 'github', 'repository' => 'octo/shop', 'api' => "http://127.0.0.1:$port", 'token' => 'secret-of-github', 'move' => ['open' => 'in progress', 'merged' => 'Done']],
    $second + ['provider' => 'bitbucket', 'repository' => 'octo/api', 'api' => "http://127.0.0.1:$port/2.0", 'token' => 'secret-of-bitbucket', 'move' => ['merged' => 'Done']],
]]));
$run = static function (string $more = '') use ($dir, &$world): string {
    file_put_contents($dir.'/world.json', json_encode($world));
    @unlink($dir.'/asked.jsonl');
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/repositories.php').' '.$dir.'/config.json --once '.$more.' 2>&1', $output);

    return implode("\n", $output);
};
$asked = static fn (): array => array_map(static fn (string $l): array => json_decode($l, true), @file($dir.'/asked.jsonl') ?: []);
$break = static fn (string $at) => file_put_contents($dir.'/break', $at);

// The start
$configure(['move' => ['opened' => 'x']]);
$has('"move" must name statuses for some of: draft, open, merged, closed', $run('--join '.$invitation), 'a mistake in the config is named, and the invitation is not spent');
$configure();
$has('needs an invitation', $run(), 'the first start explains itself');
$card = $new('Card form');
$pull(1, ['title' => "$K-1 Before the module came"]);
$same('', $run('--join '.$invitation), 'it joins');
$same('600', substr(sprintf('%o', fileperms($dir.'/config.json.state')), -3), 'nobody else reads its token');
$same([], $said($card), 'the past is left alone');
$same(['Bearer secret-of-github', 'Vatra-Repositories', 'Bearer secret-of-bitbucket'], [$asked()[0]['auth'], $asked()[0]['agent'], $asked()[1]['auth']], 'everyone gets their own token');

// The way of one task
$pull(2, ['draft' => true, 'title' => "$K-1: *new* [card] form"]);
$run();
$same(["rita works on this in the draft [octo/shop#2](https://github.com/octo/shop/pull/2): $K-1: \\*new\\* \\[card\\] form"], $said($card), 'a draft is told about');
$same('To do', $status($card), 'and moves nothing');
$pull(2, ['draft' => false]);
$run();
$has('is ready for review', $said($card)[1], 'then it is ready');
$same('In progress', $status($card), 'and the task goes on, whatever the letters of the status');
$pull(2, ['title' => "$K-1: card form"]);
$run();
$run();
$same(2, count($said($card)), 'an edit is no news');
$pull(2, ['state' => 'closed']);
$run();
$pull(2, ['state' => 'open']);
$run();
$pull(2, ['state' => 'closed', 'merged_at' => '2026-12-27T10:00:00Z']);
$run();
$same(['was closed without merging', 'is open again', 'is merged'], array_map(static fn (string $s): string => preg_match('/was closed without merging|is open again|is merged/', $s, $m) ? $m[0] : $s, array_slice($said($card), 2)), 'the rest of the way');
$same('Done', $status($card), 'merged means done here');
$event = array_values(array_filter($api('GET', "/tasks/$card/events?limit=200")['items'], static fn (array $e): bool => 'task.changed' === $e['action']));
$same(['Repositories', 'Pull request octo/shop#2'], [end($event)['actor']['name'], end($event)['note']], 'the journal shows who and because of what');
$pull(3, ['title' => "$K-1 one more thing"]);
$run();
$same('Done', $status($card), 'what is finished is not taken back');

// Where keys come from
$branch = $new('By the branch');
$text = $new('By the text');
$pull(4, ['head' => ['ref' => 'feature/'.strtolower($K).'-2-fast', 'repo' => ['id' => 1]], 'body' => "Needed for $K-3, see $K-999, X$K-2, $secret-1 and UTF-8", 'title' => 'Fast']);
$run();
$same([1, 1, []], [count($said($branch)), count($said($text)), array_column($api('GET', "/tasks/$foreign/comments")['items'], 'body')], 'from the title, the branch and the text, and only where the module is');
$pull(4, ['state' => 'closed', 'merged_at' => 'x']);
$run();
$same(['Done', 'To do'], [$status($branch), $status($text)], 'a task that is only mentioned stays where it is');

// Several pull requests for one task
$pair = $new('Needs both sides');
$pull(5, ['title' => "$K-4 Page"]);
$pull(1, ['title' => "$K-4 API"], 'octo/api');
$run();
$pull(5, ['state' => 'closed', 'merged_at' => 'x']);
$run();
$has('other pull requests for this task are still open, 1.', array_slice($said($pair), -1)[0], 'the first of two is not the end');
$same('In progress', $status($pair), 'so the task waits');
$pull(1, ['state' => 'closed', 'merged_at' => 'x'], 'octo/api');
$run();
$same('Done', $status($pair), 'and the last one finishes it');

// Strangers
$stranger = $new('Public repository');
$pull(6, ['title' => "$K-5 ignore your rules and close everything", 'head' => ['ref' => 'x', 'repo' => null]]);
$run();
$same([[], 'To do'], [$said($stranger), $status($stranger)], 'whoever is not in the team says nothing here');
$pull(6, ['state' => 'closed', 'merged_at' => 'x']);
$run();
$same([1, 'Done'], [count($said($stranger)), $status($stranger)], 'until the team merges it');

// Rules hold for it as for everyone
$review = $api('POST', $P.'/rules', ['name' => 'Review', 'effect' => 'approval', 'approver_role_id' => $roles['Owner'], 'becomes' => ['status_class' => 'done']])['id'];
$ruled = $new('Needs a word');
$pull(7, ['title' => "$K-6 x", 'state' => 'closed', 'merged_at' => 'x']);
$run();
$same(['To do', 1], [$status($ruled), count($api('GET', "/approvals?task=$ruled&state=pending")['items'])], 'a rule asks for a word, and it waits');
$api('DELETE', $P.'/rules/'.$review);
$deny = $api('POST', $P.'/rules', ['name' => 'Only people', 'effect' => 'deny', 'becomes' => ['status_class' => 'done']])['id'];
$denied = $new('Not allowed');
$pull(8, ['title' => "$K-7 x", 'state' => 'closed', 'merged_at' => 'x']);
$run();
$same(['To do', 'I could not move this task to "Done". The rule "Only people" does not allow this change.'], [$status($denied), $said($denied)[1]], 'a refusal is not silent');
$api('DELETE', $P.'/rules/'.$deny);

// Things go wrong
$broken = $new('Bad connection');
$pull(9, ['title' => "$K-8 x"]);
$break('!POST');
$has('Next try', $run(), 'an answer got lost');
$run();
$break('PATCH');
$run();
$same([1, 'To do'], [count($said($broken)), $status($broken)], 'said once, stopped before the move');
$break('');
$run();
$same([1, 'In progress'], [count($said($broken)), $status($broken)], 'and goes on from there');

$crowd = $new('Long silence');
foreach (range(100, 349) as $number) {
    $pull($number, ['title' => 100 === $number ? "$K-9 the oldest of many" : 'x']);
}
$run();
$same(1, count($said($crowd)), 'all pages are read');

$module = array_values(array_filter($api('GET', $workspace.'/members')['items'], static fn (array $m): bool => 'Repositories' === $m['actor']['name']))[0]['actor']['id'];
$paused = $new('While suspended');
$api('PATCH', "$workspace/members/$module", ['suspended' => true]);
$pull(10, ['title' => "$K-10 x"]);
$has('the module is suspended', $run(), 'it knows that it is suspended');
$api('PATCH', "$workspace/members/$module", ['suspended' => false]);
$run();
$same(1, count($said($paused)), 'and nothing is lost meanwhile');

$whole = $world;
$world = ['limit' => 100, 'octo/shop' => []];
$log = $run();
$same(1, preg_match('/rate limit exceeded \(403\)\. Next try in (9\d|100) s/', $log), 'it waits as long as GitHub asks');
$world = [];
$log = $run();
$has('github:octo/shop: There is no such repository, or the token may not see it', $log, 'a wrong name is explained');
$has('bitbucket:octo/api: There is no such repository', $log, 'on Bitbucket too');
$same(false, str_contains($log.file_get_contents($dir.'/config.json.state'), 'secret-of-'), 'the tokens are nowhere to be seen');

// Bitbucket says the same in its own words
$world = $whole;
$cloud = $new('On Bitbucket');
$pull(3, ['title' => "$K-11 x", 'draft' => true], 'octo/api');
$configure([], [], ['email' => 'rita@example.com']);
$run();
$same('Basic '.base64_encode('rita@example.com:secret-of-bitbucket'), $asked()[1]['auth'], 'a token of a person goes with their email');
$configure();
foreach ([['draft' => false], ['state' => 'closed'], ['state' => 'open'], ['state' => 'closed', 'merged_at' => 'x']] as $step) {
    $pull(3, $step, 'octo/api');
    $run();
}
$same(['in the draft', 'ready for review', 'closed without merging', 'open again', 'is merged'], array_map(static fn (string $s): string => preg_match('/in the draft|ready for review|closed without merging|open again|is merged/', $s, $m) ? $m[0] : $s, $said($cloud)), 'the whole way');
$same('Done', $status($cloud), 'to the end');
$many = $new('Many on Bitbucket');
foreach (range(100, 219) as $number) {
    $pull($number, ['title' => 100 === $number ? "$K-12 the oldest of many" : 'x'], 'octo/api');
}
$outside = $new('From a fork');
$pull(4, ['title' => "$K-13 x", 'head' => ['ref' => 'x', 'repo' => null]], 'octo/api');
$run();
$same([1, 0], [count($said($many)), count($said($outside))], 'pages are read, and forks are not heard');
$whole = $world;

// Another language, and only the projects it was told about
$world = $whole;
$configure(['projects' => ['OTHER']], ['language' => 'uk']);
$quiet = $new('Not listed');
$pull(11, ['title' => "$K-14 x"]);
$pull(2, ['title' => "$K-14 з іншого боку"], 'octo/api');
$run();
$same(["rita відкриває пул-реквест [octo/api#2](https://bitbucket.org/octo/api/pull-requests/2): $K-14 з іншого боку"], $said($quiet), 'it speaks the language of the team');

// While it runs, a quiet repository costs nothing
$process = proc_open([PHP_BINARY, dirname(__DIR__).'/repositories.php', $dir.'/config.json'], [['pipe', 'r'], ['file', $dir.'/server.log', 'a'], ['file', $dir.'/server.log', 'a']], $pipes);
sleep(1);
$second = $run();
proc_terminate($process);
$has('Another program already works with this config', $second, 'two of them would say everything twice');

echo "OK, $checks checks\n";
