<?php

declare(strict_types=1);

// Runs the notifier as it is run in life, against a fake Vatra and fake receivers: php tests/run.php

$dir = sys_get_temp_dir().'/vatra-notifier-'.bin2hex(random_bytes(4));
mkdir($dir);
$port = 8900 + random_int(0, 90);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__.'/fake.php'], [['pipe', 'r'], ['file', $dir.'/server.log', 'w'], ['file', $dir.'/server.log', 'a']], $pipes, null, ['FAKE_DIR' => $dir] + getenv());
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
$item = static fn (string $id, string $reason, string $action, array $more = []): array => [
    'id' => $id, 'reason' => $reason, 'project' => ['id' => 'p', 'key' => 'WEB'],
    'task' => ['id' => 't', 'key' => 'WEB-7', 'title' => 'Вход'],
    'event' => $more + ['action' => $action, 'actor' => ['name' => 'Rita'], 'note' => null, 'changes' => []],
];
$world = static fn (array $inbox, array $broken = []) => file_put_contents($dir.'/world.json', json_encode(['inbox' => $inbox, 'broken' => $broken]));
$round = static function () use ($dir): string {
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/notifier.php').' '.$dir.'/config.json --once 2>&1', $output, $code);

    return implode("\n", $output);
};
$got = static function () use ($dir): array {
    $lines = @file($dir.'/got.jsonl') ?: [];
    @unlink($dir.'/got.jsonl');

    return array_map(static fn (string $line): array => json_decode($line, true), $lines);
};
file_put_contents($dir.'/config.json', json_encode(['vatra' => "http://127.0.0.1:$port/", 'subscribers' => [
    ['token' => 'secret-ann', 'to' => ['type' => 'webhook', 'url' => "http://127.0.0.1:$port/hook", 'headers' => ['Authorization' => 'Bearer mine']]],
    ['token' => 'secret-bob', 'to' => ['type' => 'telegram', 'api' => "http://127.0.0.1:$port", 'bot_token' => 'B', 'chat_id' => '42']],
]]));

$one = $item('1', 'approval_needed', 'approval.requested', ['note' => "Готово,\n  проверено"]);
$two = $item('2', 'commented', 'comment.created', ['changes' => ['body' => ['from' => null, 'to' => str_repeat('я', 300)]]]);
$world(['secret-ann' => [$one], 'secret-bob' => [$one, $two]]);
$round();
$messages = $got();
$same(['/hook', '/botB/sendMessage'], array_column($messages, 'path'), 'everyone is told in their own way');
$same(['Bearer mine', [$one]], [$messages[0]['auth'], $messages[0]['body']['items']], 'a webhook gets the items and its own header');
$same("WEB-7 Вход\nRita needs your approval: Готово, проверено\n\nWEB-7 Вход\nRita commented: ".str_repeat('я', 200)."…\n", $messages[1]['body']['text'], 'the text is short and clear');

$round();
$same([], $got(), 'nothing is told twice, even after a restart');

$three = $item('3', 'something_new', 'thing.happened');
$world(['secret-ann' => [$one, $three], 'secret-bob' => [$two, $three]], ['/hook']);
$log = $round();
$same(['/botB/sendMessage'], array_column($got(), 'path'), 'a place that does not answer holds nobody else');
$same(true, str_contains($log, 'webhook answered 429') && str_contains($log, 'Too fast'), 'and the log says so');
$same(false, str_contains($log.file_get_contents($dir.'/config.json.state'), 'secret'), 'tokens get neither into the log nor into the state');
$world(['secret-ann' => [$one, $three], 'secret-bob' => [$three]]);
$round();
$same([["WEB-7 Вход\nRita: thing.happened.\n", ['3']]], array_map(static fn (array $m): array => [$m['body']['text'], array_column($m['body']['items'], 'id')], $got()), 'what was not delivered comes later, and unknown reasons do no harm');

$many = array_map(static fn (int $i): array => $item('m'.$i, 'assigned', 'task.changed'), range(1, 450));
$world(['secret-ann' => $many, 'secret-bob' => []]);
$round();
$messages = $got();
$same([1, 450, true], [count($messages), count($messages[0]['body']['items']), str_ends_with($messages[0]['body']['text'], 'And 440 more.')], 'all pages are read, and a crowd is told as a number');
$round();
$same([], $got(), 'all of them are remembered');

$world(['secret-bob' => []]);
$same(true, str_contains($round(), 'Vatra answered 401'), 'a revoked token is reported');
file_put_contents($dir.'/bad.json', '{"vatra":"x","subscribers":[{"token":"t","to":{"type":"pigeon"}}]}');
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/notifier.php').' '.$dir.'/bad.json --once 2>&1', $output, $code);
$same([1, true], [$code, str_contains(implode($output), 'telegram or webhook')], 'a mistake in the config is named');
echo "OK, $checks checks\n";
