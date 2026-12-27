<?php

declare(strict_types=1);

// Runs the import as it is run in life: a real Vatra that has just been started, and a Jira that has what the test wants.
//   ./start > access.json &   php modules/importer/tests/run.php access.json

$access = json_decode(strtok(file_get_contents($argv[1]), "\n"), true);
$dir = sys_get_temp_dir().'/vatra-importer-'.bin2hex(random_bytes(4));
mkdir($dir);
$port = 8600 + random_int(0, 90);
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
        fwrite(STDERR, "FAILED: $what\nexpected ".json_encode($expected, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\nactual   ".json_encode($actual, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        exit(1);
    }
};
$has = static function (string $part, string $whole, string $what) use ($same): void {
    str_contains($whole, $part) ? $same(true, true, $what) : $same($part, $whole, $what);
};
$api = static function (string $method, string $path, ?array $body = null, ?string $token = null) use ($access): array {
    $answer = file_get_contents($access['api'].$path, false, stream_context_create(['http' => ['method' => $method, 'header' => ['Authorization: Bearer '.($token ?? $access['token']), 'Content-Type: application/json'], 'content' => null === $body ? '' : json_encode((object) $body), 'ignore_errors' => true]]));
    $data = json_decode($answer, true) ?? [];
    if (is_int($data['status'] ?? null) && $data['status'] >= 400) {
        throw new RuntimeException("$method $path: $answer");
    }

    return $data;
};

// A new project with one person whose name is the same there and here
$K = 'J'.random_int(1000, 9999);
$workspace = "/workspaces/{$access['workspace']['id']}";
$P = '/projects/'.$api('POST', $workspace.'/projects', ['key' => $K, 'name' => 'Shop'])['id'];
$roles = array_column($api('GET', $P.'/roles')['items'], 'id', 'name');
$rita = $api('POST', $workspace.'/members', ['name' => 'Rita Lee']);
$api('PUT', $P.'/members/'.$rita['actor']['id'], ['role_ids' => [$roles['Contributor']]]);
$invite = static fn (string $role): string => $api('POST', $workspace.'/invitations', ['project_id' => substr($P, 10), 'role_ids' => [$roles[$role]]])['code'];
$tasks = static fn (): array => array_column($api('GET', $P.'/tasks?limit=200')['items'], null, 'key');
$comments = static fn (string $key) => array_column($api('GET', '/tasks/'.$tasks()[$key]['id'].'/comments?limit=200')['items'], 'body');

// What is in Jira
$text = static fn (string ...$lines): array => ['type' => 'doc', 'version' => 1, 'content' => array_map(static fn (string $l): array => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $l]]], $lines)];
$said = static fn (int $id, string $who, string $what, array $more = []): array => $more + ['id' => (string) $id, 'author' => ['displayName' => $who], 'created' => '2024-05-03T14:05:00.000+0300', 'body' => $text($what)];
$issue = static fn (int $number, string $title, array $fields = [], ?string $key = null): array => ['key' => $key ?? "$K-$number", 'fields' => $fields + [
    'summary' => $title, 'description' => null, 'issuetype' => ['name' => 'Story'], 'priority' => ['name' => 'Medium'], 'status' => ['name' => 'To Do', 'statusCategory' => ['key' => 'new']],
    'labels' => [], 'reporter' => ['displayName' => 'Bob_Old'], 'assignee' => null, 'created' => '2024-05-01T10:00:00.000+0300', 'comment' => ['comments' => []], 'worklog' => ['total' => 0, 'worklogs' => []], 'customfield_1' => '0|i0001:', 'customfield_9' => null,
]];
$picture = random_bytes(300000);
$file = static fn (int $id, string $name, int $size): array => ['id' => (string) $id, 'filename' => $name, 'size' => $size, 'mimeType' => 'image/png', 'content' => "https://jira.example.com/a/$name"];
$review = ['name' => 'In Review', 'statusCategory' => ['key' => 'indeterminate']];
$closed = ['name' => 'Done', 'statusCategory' => ['key' => 'done']];
$world = ['project' => $K, 'files' => [1 => base64_encode($picture), 5 => base64_encode($picture)], 'fields' => [
    ['id' => 'summary', 'name' => 'Summary'],
    ['id' => 'customfield_1', 'name' => 'Rank', 'schema' => ['custom' => 'com.pyxis.greenhopper.jira:gh-lexo-rank']],
    ['id' => 'customfield_2', 'name' => 'Sprint', 'schema' => ['custom' => 'com.pyxis.greenhopper.jira:gh-sprint']],
    ['id' => 'customfield_3', 'name' => 'Story Points', 'schema' => ['custom' => 'com.atlassian.jira.plugin.system.customfieldtypes:float']],
    ['id' => 'customfield_4', 'name' => 'Team colour', 'schema' => ['custom' => 'com.atlassian.jira.plugin.system.customfieldtypes:select']],
], 'issues' => [
    $issue(2, 'Card form', [
        'description' => $text('Pay by *card*, see https://example.com/a_b_c and snake_case', '# not a heading'), 'status' => $review, 'priority' => ['name' => 'Highest'], 'labels' => ['backend', 'PayPal'], 'assignee' => ['displayName' => 'Rita Lee'],
        'duedate' => '2027-01-31', 'timeoriginalestimate' => 5400, 'parent' => ['key' => "$K-9"], 'customfield_2' => [['name' => 'Sprint 1'], ['name' => 'Sprint 2']], 'customfield_3' => 5.0, 'customfield_4' => ['value' => 'Red'],
        'components' => [['name' => 'Checkout']], 'timespent' => 60, 'issuelinks' => [['type' => ['outward' => 'blocks', 'inward' => 'is blocked by'], 'outwardIssue' => ['key' => "$K-5"]]],
        'attachment' => [$file(1, 'plan (1).png', strlen($picture)), $file(2, 'film.mp4', 60 * 1024 * 1024), $file(3, 'gone.txt', 5), $file(4, 'salaries.xls', 9), $file(5, 'plan (1).png', strlen($picture))],
        'comment' => ['comments' => [$said(1, 'Rita Lee', 'Started'), $said(2, 'Bob_Old', 'Only for admins', ['visibility' => ['type' => 'role', 'value' => 'Administrators'], 'body' => ['type' => 'doc', 'content' => [['type' => 'mediaSingle', 'content' => [['type' => 'media', 'attrs' => ['alt' => 'salaries.xls']]]]]]]), $said(3, 'Bob_Old', 'Good')]],
    ]),
    $issue(3, 'Old bug', ['status' => $closed, 'issuetype' => ['name' => 'Bug'], 'assignee' => ['displayName' => 'Rita Lee'], 'resolution' => ['name' => "Won't Do"], 'parent' => ['key' => "$K-2"]]),
    $issue(5, 'Talk', ['assignee' => ['displayName' => 'Bob_Old'], 'comment' => ['comments' => array_map(static fn (int $i): array => $said(100 + $i, 'Bob_Old', "Word $i"), range(1, 95))]]),
    $issue(6, 'Salaries', ['issuetype' => ['name' => 'story'], 'security' => ['name' => 'Managers only'], 'assignee' => ['displayName' => 'The boss']]),
    $issue(9, 'Payments', ['issuetype' => ['name' => 'Epic'], 'parent' => ['key' => 'OTHER-1']]),
]];
$write = static function () use (&$world, $dir): void {
    file_put_contents($dir.'/world.json', json_encode($world));
};
$configure = static fn (array $source = [], array $more = []) => file_put_contents($dir.'/config.json', json_encode($more + ['vatra' => "http://127.0.0.1:$port", 'source' => $source + ['provider' => 'jira', 'site' => "http://127.0.0.1:$port", 'email' => 'me@example.com', 'token' => 'secret-of-jira', 'project' => $K]]));
$run = static function (string $more = '') use ($dir, $write): string {
    $write();
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/importer.php').' '.$dir.'/config.json '.$more.' 2>&1', $output);

    return implode("\n", $output);
};
$break = static fn (string $how, string $at) => file_put_contents($dir.'/break', json_encode(['how' => $how, 'at' => $at]));

// It looks first
$configure(['site' => 'company']);
$code = $invite('Contributor');
$has('"site" must be the address', $run('--join '.$code), 'a mistake in the config is named, and the invitation is not spent');
$configure();
$has('needs a role that may do everything', $run('--join '.$code), 'a small role is not enough');
$me = array_values(array_filter($api('GET', $P.'/members')['items'], static fn (array $m): bool => 'Import' === $m['actor']['name']))[0]['actor']['id'];
$api('PUT', "$P/members/$me", ['role_ids' => [$roles['Owner']]]);
$report = $run();
foreach ([
    'Tasks: 4, of them already here: 0. Comments: 98. Files: 4, 60.6 MB.', '- files larger than 50 MB (links to them are kept): '.$K.'-2 film.mp4', 'Numbers stay as they are.', 'Status "In Review" (1): will be added as "In progress"', 'Status "To Do" (2): is here', 'Status "Done" (1): is here',
    'Options of "type" will be: Story, Bug, Epic', 'Options of "priority" will be: Medium, Highest', '"Rita Lee" does 1 unfinished: "Rita Lee" here', '"Bob_Old" does 1 unfinished: nobody here has this name',
    '- the field "Team colour", in 1 tasks', '- time spent, in 1 tasks', '- comments that only some may see, in 1 tasks', '- files of comments that only some may see, in 1 tasks', '- 1 whole tasks that only some may see', '- the history of changes, always', 'Nothing has been written.',
] as $line) {
    $has($line, $report, 'the report: '.$line);
}
$same([false, false, false], [str_contains($report, 'Rank'), str_contains($report, 'The boss'), str_contains($report, 'Salaries')], 'and nothing that is noise or a secret');
$same([[], 5], [$tasks(), count($api('GET', $P.'/fields')['items'])], 'looking changes nothing');
$has("project = \"$K\" ORDER BY key ASC | *all,comment,attachment", file_get_contents($dir.'/jql'), 'all fields are asked for, by default there are none');

// It is stopped in the middle, answers get lost, and it goes on
$break('stop', "\"title\":\"Talk\"");
$has('run the same again', $run('--go'), 'it says what to do');
$same(["$K-2", "$K-3"], array_keys($tasks()), 'two have come');
$break('lose', "\"title\":\"Talk\"");
$run('--go');
$all = $tasks();
$same(["$K-2", "$K-3", "$K-5", "$K-9"], array_keys($all), 'numbers have stayed, and nothing has come twice');

$card = $all["$K-2"];
$same(['Card form', 'In Review', 'Rita Lee'], [$card['title'], $card['status']['name'], $card['assignee']['name']], 'title, status and who does it');
$same(['type' => 'Story', 'priority' => 'Highest', 'estimate' => 1.5, 'due_date' => '2027-01-31', 'tags' => ['backend', 'paypal'], 'story_points' => 5, 'jira' => "$K-2"], array_filter($card['fields'], static fn (mixed $v): bool => null !== $v), 'fields');
$same($all["$K-9"]['id'], $card['parent_id'], 'it stands under one that came later');
$same($card['id'], $all["$K-3"]['parent_id'], 'and another under it');
$site = "http://127.0.0.1:$port";
$same(implode("\n", [
    'Pay by \*card\*, see https://example.com/a_b_c and snake_case', '', '\# not a heading', '', '---', "Moved from [$K-2]($site/browse/$K-2)", '',
    '- Reported by: Bob_Old, 2024-05-01 10:00', '- Components: Checkout', "- Linked: blocks $K-5", '- Sprint: Sprint 2', '- Files: [film.mp4](https://jira.example.com/a/film.mp4)',
]), $card['description'], 'the text, and what has no field here');
$kept = $api('GET', '/tasks/'.$card['id'].'/attachments')['items'];
$same([['plan (1).png', 'plan (1).png'], [hash('sha256', $picture), hash('sha256', $picture)]], [array_column($kept, 'name'), array_column($kept, 'sha256')], 'files come themselves, also two with the same name');
$same([null, true, true], [$all["$K-3"]['assignee'], str_contains($all["$K-3"]['description'], '- Assignee: Rita Lee'), str_contains($all["$K-3"]['description'], "- Resolution: Won't Do")], 'who has done it stands in the text, so nobody is called to old work');
$has('- Assignee: Bob_Old', $all["$K-5"]['description'], 'and so does someone who is not here');
$has('- Part of: OTHER-1', $all["$K-9"]['description'], 'and a parent from another project');
$same(["**Rita Lee**, [2024-05-03 14:05]($site/browse/$K-2?focusedCommentId=1)\n\nStarted", "**Bob_Old**, [2024-05-03 14:05]($site/browse/$K-2?focusedCommentId=3)\n\nGood"], $comments("$K-2"), 'comments under the names of those who wrote them, without the closed one');
$talk = $comments("$K-5");
$same([32, 95, true], [count($talk), preg_match_all('/Word \d+$/m', implode("\n", $talk)), strpos($talk[0], 'Word 1') < strpos($talk[0], 'Word 3')], 'a long discussion comes in thicker pieces, whole and in order');
$same(['To do', 'In progress', 'In Review', 'Done'], array_column($api('GET', $P.'/statuses')['items'], 'name'), 'the new status stands among its kind');
$same([['Story', 'Bug', 'Epic'], ['Medium', 'Highest']], array_column(array_slice($api('GET', $P.'/fields')['items'], 0, 2), 'options'), 'an empty project takes the words of Jira, the most urgent last');
$inbox = $api('GET', '/inbox', null, $rita['token'])['items'];
$same(['membership', 'assigned'], array_column($inbox, 'reason'), 'nobody is flooded with old news');
$same(false, is_file($dir.'/written'), 'nothing is written to Jira');

// Again, after life went on in both places
$has('already here: 4', $run(), 'it knows what is here');
$same(["Renamed here"], [$api('PATCH', '/tasks/'.$card['id'], ['version' => $card['version'], 'title' => 'Renamed here'])['title']], 'someone works here already');
$here = $api('POST', $P.'/tasks', ['title' => 'Born here'])['key'];
$same("$K-10", $here, 'new tasks go on after the old ones');
$world['issues'][0]['fields']['summary'] = 'Renamed there';
$world['issues'][0]['fields']['comment']['comments'][] = $said(4, 'Rita Lee', 'One more');
$world['files'][3] = base64_encode('found');
$world['issues'][] = $issue(10, 'Late', ['issuetype' => ['name' => 'STORY']]);
$world['issues'][] = $issue(12, 'Later', ['issuetype' => ['name' => 'Chore']]);
$has("1 of the new ones cannot keep their numbers: numbers up to $K-10 are taken here", $run(), 'it warns');
$has('New tasks: 2. New comments: 1. New files: 1. Numbers that had to change: 1.', $run('--go'), 'only what is new comes');
$all = $tasks();
$same(['Renamed here', 3], [$all["$K-2"]['title'], count($comments("$K-2"))], 'what is here is left alone, and the discussion goes on');
$same(["$K-10" => null, "$K-11" => "$K-10", "$K-12" => "$K-12"], array_map(static fn (array $t): ?string => $t['fields']['jira'], array_slice($all, 4)), 'every task knows where it comes from');
$same(['Story', 'Bug', 'Epic', 'Chore'], $api('GET', $P.'/fields')['items'][0]['options'], 'in a project in use options are only added');
$has('New tasks: 0. New comments: 0. New files: 0.', $run('--go'), 'and once more nothing');

// Everything, when asked for, and mistakes
$configure(['restricted_too' => true], ['people' => ['Bob_Old' => 'Rita Lee', 'The boss' => 'Nobody']]);
$has('nobody in the project has this name', $run(), 'a wrong name is noticed before anything is done');
$configure(['restricted_too' => true], ['people' => ['The boss' => 'Rita Lee'], 'language' => 'ru']);
$has('New tasks: 1. New comments: 1. New files: 0.', $run('--go'), 'closed ones come only when asked for');
$secret = array_values(array_filter($tasks(), static fn (array $t): bool => 'Salaries' === $t['title']))[0];
$same(['Rita Lee', true], [$secret['assignee']['name'], str_contains($secret['description'], "Перенесено из [$K-6]")], 'with another name and in another language');
$configure(['token' => 'wrong']);
$log = $run();
$has('Jira: Client must be authenticated', $log, 'a wrong token is explained');
$configure(['project' => 'NOPE']);
$has("The value 'NOPE' does not exist", $run(), 'a wrong project too');
$same(false, str_contains($log.file_get_contents($dir.'/config.json.state'), 'secret-of-jira'), 'the token of Jira is nowhere to be seen');

echo "OK, $checks checks\n";
