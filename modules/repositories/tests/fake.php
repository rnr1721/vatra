<?php

// Plays GitHub and Bitbucket: pull requests come from a file the test writes. It also stands between the module and Vatra, to break the connection.
$dir = getenv('FAKE_DIR');
if (str_starts_with($_SERVER['REQUEST_URI'], '/api/v1/')) {
    $body = file_get_contents('php://input');
    $break = (string) @file_get_contents($dir.'/break');
    $isBroken = '' !== $break && str_contains($_SERVER['REQUEST_METHOD'].' '.$_SERVER['REQUEST_URI'].$body, ltrim($break, '!'));
    if ($isBroken && '!' !== $break[0]) {
        http_response_code(503);
        exit;
    }
    $answer = file_get_contents(getenv('VATRA').$_SERVER['REQUEST_URI'], false, stream_context_create(['http' => [
        'method' => $_SERVER['REQUEST_METHOD'], 'content' => $body, 'ignore_errors' => true,
        'header' => array_filter(['Content-Type: application/json', isset($_SERVER['HTTP_AUTHORIZATION']) ? 'Authorization: '.$_SERVER['HTTP_AUTHORIZATION'] : null, isset($_SERVER['HTTP_IDEMPOTENCY_KEY']) ? 'Idempotency-Key: '.$_SERVER['HTTP_IDEMPOTENCY_KEY'] : null]),
    ]]));
    // With "!" the work is done, and only the answer gets lost.
    http_response_code($isBroken ? 503 : (int) explode(' ', $http_response_header[0])[1]);
    exit($isBroken ? '' : $answer);
}
header('Content-Type: application/json');
file_put_contents($dir.'/asked.jsonl', json_encode(['uri' => $_SERVER['REQUEST_URI'], 'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? null, 'agent' => $_SERVER['HTTP_USER_AGENT'] ?? null])."\n", FILE_APPEND);
$world = json_decode(file_get_contents($dir.'/world.json'), true);
if (isset($world['limit'])) {
    http_response_code(403);
    header('X-RateLimit-Remaining: 0');
    header('X-RateLimit-Reset: '.(time() + $world['limit']));
    exit('{"message":"API rate limit exceeded"}');
}
$isBitbucket = str_starts_with($_SERVER['REQUEST_URI'], '/2.0/repositories/');
$repository = explode('/pull', substr($_SERVER['REQUEST_URI'], $isBitbucket ? 18 : 7))[0];
if (!isset($world[$repository])) {
    http_response_code(404);
    exit($isBitbucket ? '{"type":"error","error":{"message":"Repository not found"}}' : '{"message":"Not Found"}');
}
$pulls = $world[$repository];
usort($pulls, static fn (array $a, array $b): int => [$b['updated_at'], $b['number']] <=> [$a['updated_at'], $a['number']]);
if ($isBitbucket) {
    preg_match_all('/state=(\w+)/', $_SERVER['QUERY_STRING'], $states);
    if ($_GET['pagelen'] > 50 || '-updated_on' !== $_GET['sort']) {
        http_response_code(400);
        exit('{"type":"error","error":{"message":"Invalid pagelen or sort"}}');
    }
    $values = array_map(static fn (array $p): array => [
        'type' => 'pullrequest', 'id' => $p['number'], 'title' => $p['title'], 'description' => $p['body'] ?? '', 'draft' => $p['draft'],
        'state' => null !== $p['merged_at'] ? 'MERGED' : ['open' => 'OPEN', 'closed' => 'DECLINED'][$p['state']],
        'author' => ['display_name' => $p['user']['login']], 'links' => ['html' => ['href' => $p['html_url']]],
        'updated_on' => str_replace('Z', '.120000+00:00', $p['updated_at']),
        'source' => ['branch' => ['name' => $p['head']['ref']], 'repository' => null === $p['head']['repo'] ? null : ['full_name' => $repository]],
        'destination' => ['branch' => ['name' => 'main'], 'repository' => ['full_name' => $repository]],
    ], $pulls);
    $values = array_values(array_filter($values, static fn (array $v): bool => in_array($v['state'], $states[1], true)));
    exit(json_encode(['pagelen' => (int) $_GET['pagelen'], 'page' => (int) $_GET['page'], 'values' => array_slice($values, ($_GET['page'] - 1) * $_GET['pagelen'], (int) $_GET['pagelen'])]));
}
$tag = '"'.md5(json_encode($pulls)).'"';
header('ETag: '.$tag);
if ($tag === ($_SERVER['HTTP_IF_NONE_MATCH'] ?? null)) {
    http_response_code(304);
    exit;
}
echo json_encode(array_slice($pulls, ($_GET['page'] - 1) * $_GET['per_page'], (int) $_GET['per_page']));
