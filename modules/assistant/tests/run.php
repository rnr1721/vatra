<?php

declare(strict_types=1);

// Runs the assistant as it is run in life: a real Vatra that has just been started, and a model that says what the test wants.
//   ./start > access.json &   php modules/assistant/tests/run.php access.json

$access = json_decode(strtok(file_get_contents($argv[1]), "\n"), true);
$dir = sys_get_temp_dir().'/vatra-assistant-'.bin2hex(random_bytes(4));
mkdir($dir);
$port = 8800 + random_int(0, 90);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__.'/model.php'], [['pipe', 'r'], ['file', $dir.'/server.log', 'w'], ['file', $dir.'/server.log', 'a']], $pipes, null, ['FAKE_DIR' => $dir, 'VATRA' => str_replace('/api/v1', '', $access['api'])] + getenv());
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
$api = static function (string $token, string $method, string $path, ?array $body = null) use ($access): array {
    $answer = file_get_contents($access['api'].$path, false, stream_context_create(['http' => ['method' => $method, 'header' => ['Authorization: Bearer '.$token, 'Content-Type: application/json'], 'content' => null === $body ? '' : json_encode((object) $body), 'ignore_errors' => true]]));
    $data = json_decode($answer, true) ?? [];
    if (is_int($data['status'] ?? null) && $data['status'] >= 400) {
        throw new RuntimeException("$method $path: $answer");
    }

    return $data;
};
$owner = $access['token'];
$P = '/projects/'.$api($owner, 'POST', "/workspaces/{$access['workspace']['id']}/projects", ['key' => 'AST'.random_int(100, 999), 'name' => 'Shop'])['id'];
$other = $api($owner, 'POST', "/workspaces/{$access['workspace']['id']}/projects", ['key' => 'SEC'.random_int(100, 999), 'name' => 'Secret'])['id'];
$foreign = $api($owner, 'POST', "/projects/$other/tasks", ['title' => 'Foreign'])['id'];
$roles = array_column($api($owner, 'GET', $P.'/roles')['items'], 'id', 'name');
$invite = static fn (string $role): string => $api($owner, 'POST', "/workspaces/{$access['workspace']['id']}/invitations", ['project_id' => substr($P, 10), 'role_ids' => [$roles[$role]]])['code'];
$rita = json_decode(file_get_contents($access['api'].'/invitations/accept', false, stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode(['code' => $invite('Contributor'), 'name' => 'Rita'])]])), true)['token'];
$task = $api($owner, 'POST', $P.'/tasks', ['title' => 'Set up the project'])['id'];

$configure = static fn (string $language) => file_put_contents($dir.'/config.json', json_encode(['vatra' => str_replace('/api/v1', '', $access['api']), 'answers_per_hour' => 100, 'model' => [
    'provider' => $language.'-compatible', 'url' => "http://127.0.0.1:$port/".('openai' === $language ? 'chat/completions' : 'messages'), 'model' => 'fake', 'api_key' => 'key-of-model', 'extra' => ['thinking' => ['type' => 'enabled']],
]]));
$run = static function (string $more = '') use ($dir): string {
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/assistant.php').' '.$dir.'/config.json --once '.$more.' 2>&1', $output);

    return implode("\n", $output);
};
$model = static function (array ...$script) use ($dir): void {
    file_put_contents($dir.'/script.json', json_encode($script));
    @unlink($dir.'/asked.jsonl');
};
$asked = static fn (): array => array_map(static fn (string $l): array => json_decode($l, true), @file($dir.'/asked.jsonl') ?: []);
$comments = static fn (?string $on = null): array => $api($owner, 'GET', '/tasks/'.($on ?? $task).'/comments?limit=200')['items'];
$last = static fn (): string => $comments()[count($comments()) - 1]['body'];
$me = '';
$ask = static function (string $token, string $text) use ($api, $task, &$me): void {
    $api($token, 'POST', "/tasks/$task/comments", ['body' => $text, 'mentions' => [$me]]);
};
$names = static fn (string $what): array => array_column($api($owner, 'GET', $P.'/'.$what)['items'], 'name');

$configure('openai');
$has('needs an invitation', $run(), 'the first start explains itself');
$model();
$run('--join '.$invite('Owner'));
$me = json_decode(file_get_contents($dir.'/config.json.state'), true)['me'];
$same('600', substr(sprintf('%o', fileperms($dir.'/config.json.state')), -3), 'nobody else reads its token');

// An answer changes nothing
$model(['calls' => [['get_task', ['number' => 1]], ['get_task', ['number' => 777]], ['list_tasks', []], ['fly', []], ['get_task', '{oops']]], ['text' => 'There is one task here.']);
$ask($rita, 'What do we have?');
$api($owner, 'POST', "/tasks/$task/comments", ['body' => 'Not for the assistant']);
$run();
$same('There is one task here.', $last(), 'it answers');
[$first, $second] = $asked();
$same('Bearer key-of-model', $first['key'], 'with its key');
$same(['type' => 'enabled'], $first['body']['thinking'], 'extra settings of the provider are sent');
$has("The request of Rita:\nWhat do we have?", $first['body']['messages'][1]['content'], 'the model knows who asks for what');
$same(false, str_contains(json_encode($asked()), 'Secret') || str_contains(json_encode($asked()), 'Foreign'), 'and nothing about other projects');
$same('hm', $second['body']['messages'][2]['reasoning_content'], 'reasoning goes back as it came');
$has('There is no such task', $second['body']['messages'][4]['content'], 'a mistake of the model comes back as a word');
$has('no such tool', $second['body']['messages'][6]['content'], 'an unknown tool too');
$has('must be a JSON object', $second['body']['messages'][7]['content'], 'and what is not JSON');
$model();
$run();
$same(0, count($asked()), 'it does not answer twice, nor itself, nor what is not for it');

// A plan, a yes, and links between its steps, in the other language of providers
$configure('anthropic');
$inProgress = $api($owner, 'GET', $P.'/statuses')['items'][1];
$steps = [
    ['method' => 'POST', 'path' => '/statuses', 'body' => ['name' => 'Проверка', 'class' => 'in_progress', 'position' => 2]],
    ['method' => 'POST', 'path' => '/roles', 'body' => ['name' => 'Reviewer', 'permissions' => []]],
    ['method' => 'POST', 'path' => '/rules', 'body' => ['name' => 'Review', 'effect' => 'approval', 'approver_role_id' => '@2', 'becomes' => ['status_class' => 'done'], 'by_role_ids' => [$roles['Contributor']]]],
    ['method' => 'DELETE', 'path' => "/statuses/{$inProgress['id']}?replace_with=@1"],
];
$model(['calls' => [['propose_changes', ['intro' => 'x', 'changes' => [['method' => 'POST', 'path' => '/nowhere', 'body' => []]]]]]], ['text' => 'Now right', 'calls' => [['propose_changes', ['intro' => 'Будет проверка перед закрытием.', 'changes' => $steps]]]]);
$ask($owner, 'Сделай проверку перед закрытием');
$run();
$has('is not possible', json_encode($asked()[1]['body']['messages']), 'an impossible change comes back to the model');
$plan = $last();
foreach (['Будет проверка перед закрытием.', 'Сделаю это после твоего «да»', "1. Добавить статус\n   name: \"Проверка\"\n   class: \"in_progress\"\n   position: 2", 'approver_role_id: "Reviewer" (из шага 2)', 'by_role_ids: ["Contributor"]', "4. Удалить статус \"In progress\"\n   replace_with: \"Проверка\" (из шага 1)"] as $part) {
    $has($part, $plan, 'the plan is shown by the program, with names and not ids');
}
$same(['To do', 'In progress', 'Done'], $names('statuses'), 'nothing has changed yet');
$api($rita, 'POST', "/tasks/$task/comments", ['body' => 'да', 'mentions' => []]);
$api($owner, 'POST', "/tasks/$task/comments", ['body' => 'да, но без роли']);
$run();
$same(['To do', 'In progress', 'Done'], $names('statuses'), 'a yes of someone else, or with a "but", is not a yes');
$api($owner, 'POST', "/tasks/$task/comments", ['body' => 'Да!']);
$model();
$run();
$same('Готово.', $last(), 'it says when it is done');
$same([['To do', 'Проверка', 'Done'], 'Review'], [$names('statuses'), $names('rules')[0]], 'and it is');
$rule = $api($owner, 'GET', $P.'/rules')['items'][0];
$same(array_column($api($owner, 'GET', $P.'/roles')['items'], 'id', 'name')['Reviewer'], $rule['approver_role_id'], 'a step uses what an earlier one has made');
$same(0, count($asked()), 'the model has no part in it');
$api($owner, 'POST', "/tasks/$task/comments", ['body' => 'да']);
$before = count($comments());
$run();
$same($before, count($comments()), 'a second yes does nothing');

// It is not a back door
$configure('openai');
$refusals = [
    'a role for myself' => [['method' => 'PUT', 'path' => "/members/$me", 'body' => ['role_ids' => [$roles['Owner']]]], 'whoever asks may not do this'],
    'a rule taken away' => [['method' => 'DELETE', 'path' => '/rules/'.$rule['id']], 'whoever asks may not do this'],
    'a task finished past the rule' => [['method' => 'PATCH', 'path' => '/tasks/'.$task, 'body' => ['status_id' => 'x']], 'is not possible'],
    'a finished task created' => [['method' => 'POST', 'path' => '/tasks', 'body' => ['title' => 'x', 'status_id' => 'x']], 'only these fields'],
    'a decision accepted at once' => [['method' => 'POST', 'path' => '/decisions', 'body' => ['what' => 'x', 'why' => 'y', 'accept' => true]], 'only these fields'],
    'another project' => [['method' => 'POST', 'path' => '/tasks', 'body' => ['title' => 'x', 'parent_id' => $foreign]], 'must be the id of a task of this project'],
    'a way up the path' => [['method' => 'POST', 'path' => "/../$other/tasks", 'body' => ['title' => 'x']], 'is not possible'],
    'a step that does not exist' => [['method' => 'POST', 'path' => '/tasks', 'body' => ['title' => 'x', 'parent_id' => '@1']], 'must be an earlier change'],
    'something after the question mark' => [['method' => 'POST', 'path' => '/tasks?x=1', 'body' => ['title' => 'x']], 'there may be only'],
];
foreach ($refusals as $what => [$change, $reason]) {
    $model(['calls' => [['propose_changes', ['intro' => '', 'changes' => [$change]]]]], ['text' => 'I cannot: '.$what]);
    $ask($rita, 'Please: '.$what);
    $run();
    $has($reason, json_encode($asked()[1]['body']['messages'], JSON_UNESCAPED_SLASHES), $what);
    $same('I cannot: '.$what, $last(), $what);
}
$model(['calls' => [['propose_changes', ['intro' => 'Two tasks.', 'changes' => [['method' => 'POST', 'path' => '/tasks', 'body' => ['title' => 'One', 'parent_id' => $task]], ['method' => 'POST', 'path' => '/tasks', 'body' => ['title' => 'Two', 'parent_id' => '@1']]]]]]]);
$ask($rita, 'Split it');
$run();
$has('Answer "yes" or "no" here', $last(), 'what she may do herself, she may ask for');
$ritaId = $api($rita, 'GET', '/me')['id'];
$quiet = $api($owner, 'POST', $P.'/roles', ['name' => 'Quiet', 'permissions' => ['tasks.comment']])['id'];
$api($owner, 'PUT', $P.'/members/'.$ritaId, ['role_ids' => [$quiet]]);
$api($rita, 'POST', "/tasks/$task/comments", ['body' => 'yes']);
$run();
$has('I cannot do this any more', $last(), 'a permission lost before the yes');
$same(1, count($api($owner, 'GET', $P.'/tasks')['items']), 'nothing was created');
$api($owner, 'PUT', $P.'/members/'.$ritaId, ['role_ids' => [$roles['Contributor']]]);

// Things go wrong
$model(['calls' => [['propose_changes', ['intro' => '', 'changes' => [['method' => 'POST', 'path' => '/statuses', 'body' => ['name' => 'Later', 'class' => 'in_progress']], ['method' => 'POST', 'path' => '/statuses', 'body' => ['name' => 'Done', 'class' => 'done']], ['method' => 'POST', 'path' => '/statuses', 'body' => ['name' => 'Never', 'class' => 'done']]]]]]]);
$ask($owner, 'Add three');
$run();
$api($owner, 'POST', "/tasks/$task/comments", ['body' => 'no']);
$run();
$same('All right, nothing has changed.', $last(), 'a no is a no');
$model(['calls' => [['propose_changes', ['intro' => '', 'changes' => [['method' => 'POST', 'path' => '/statuses', 'body' => ['name' => 'Later', 'class' => 'in_progress']], ['method' => 'POST', 'path' => '/statuses', 'body' => ['name' => 'Done', 'class' => 'done']], ['method' => 'POST', 'path' => '/statuses', 'body' => ['name' => 'Never', 'class' => 'done']]]]]]]);
$ask($owner, 'Add three');
$run();
$api($owner, 'POST', "/tasks/$task/comments", ['body' => 'yes']);
$run();
$has('Step 2 did not work: The project already has a status with this name.', $last(), 'it says where it stopped');
$same([true, false], [in_array('Later', $names('statuses'), true), in_array('Never', $names('statuses'), true)], 'and it has stopped there');

$model(['status' => 400]);
$ask($owner, 'Think');
$log = $run();
$has('I cannot think right now', $last(), 'a broken model is not silent');
$has('secret detail', $log, 'whoever runs it finds the reason');
$same(false, str_contains(json_encode($comments()), 'secret detail') || str_contains($log, 'key-of-model'), 'and only they do, and never the key');
$model(['status' => 503], ['text' => 'I am back.']);
$ask($owner, 'Think again');
$run();
$same('I am back.', $last(), 'a short trouble is waited out');

// The connection breaks at the worst moments
$config = json_decode(file_get_contents($dir.'/config.json'), true);
file_put_contents($dir.'/config.json', json_encode(['vatra' => "http://127.0.0.1:$port"] + $config));
$break = static fn (string $at) => file_put_contents($dir.'/break', $at);
$model(['calls' => [['propose_changes', ['intro' => 'First.', 'changes' => [['method' => 'POST', 'path' => '/statuses', 'body' => ['name' => 'A1', 'class' => 'in_progress']], ['method' => 'POST', 'path' => '/statuses', 'body' => ['name' => 'B2', 'class' => 'in_progress']]]]]]]);
$ask($owner, 'Two statuses');
$break('/inbox/read');
$run();
$has('First.', $last(), 'the plan is shown');
$before = count($comments());
$model(['text' => 'Something else']);
$break('');
$run();
$same([0, $before], [count($asked()), count($comments())], 'after a break it neither thinks nor speaks again');
$api($owner, 'POST', "/tasks/$task/comments", ['body' => 'yes']);
$break('"B2"');
$run();
$same([true, false], [in_array('A1', $names('statuses'), true), in_array('B2', $names('statuses'), true)], 'it was stopped halfway');
$break('');
$run();
$same(['A1', 'B2', 'Done.'], [...array_values(array_filter($names('statuses'), static fn (string $n): bool => in_array($n, ['A1', 'B2'], true))), $last()], 'and goes on from there, each step once');
$state = json_decode(file_get_contents($dir.'/config.json.state'), true);
$same([[], []], [$state['plans'] ?? [], $state['failures'] ?? []], 'nothing is left over');
$model(['text' => 'Late.']);
$ask($owner, 'Are you there?');
$break('/context');
for ($i = 0; $i < 4; ++$i) {
    $run();
}
$same(true, 'Late.' !== $last(), 'a long trouble is waited out');
$break('');
$run();
$same('Late.', $last(), 'and the question is not lost');

$config = json_decode(file_get_contents($dir.'/config.json'), true);
file_put_contents($dir.'/config.json', json_encode(['answers_per_hour' => count(json_decode(file_get_contents($dir.'/config.json.state'), true)['said'][$task])] + $config));
$model();
$ask($owner, 'One more?');
$ask($owner, 'And more?');
$before = count($comments());
$run();
$same([0, 1], [count($asked()), count($comments()) - $before], 'over the limit it says so once and falls silent');
$has('silent for a while', $last(), 'in plain words');

echo "OK, $checks checks\n";
