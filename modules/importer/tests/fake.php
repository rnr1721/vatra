<?php

// Plays Jira Cloud, with issues from a file the test writes. It also stands between the import and Vatra, to break the connection.
$dir = getenv('FAKE_DIR');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if (str_starts_with($path.'/', '/api/v1/')) {
    $body = file_get_contents('php://input');
    $break = json_decode((string) @file_get_contents($dir.'/break'), true);
    $isBroken = null !== $break && str_contains($_SERVER['REQUEST_METHOD'].' '.$path.' '.$body, $break['at']);
    if ($isBroken) {
        unlink($dir.'/break');
    }
    if ($isBroken && 'stop' === $break['how']) {
        http_response_code(418);
        exit('{"detail":"The end"}');
    }
    $answer = file_get_contents(getenv('VATRA').$_SERVER['REQUEST_URI'], false, stream_context_create(['http' => [
        'method' => $_SERVER['REQUEST_METHOD'], 'content' => $body, 'ignore_errors' => true,
        'header' => array_filter(['Content-Type: application/json', isset($_SERVER['HTTP_AUTHORIZATION']) ? 'Authorization: '.$_SERVER['HTTP_AUTHORIZATION'] : null, isset($_SERVER['HTTP_IDEMPOTENCY_KEY']) ? 'Idempotency-Key: '.$_SERVER['HTTP_IDEMPOTENCY_KEY'] : null]),
    ]]));
    // The work is done, and only the answer gets lost.
    http_response_code($isBroken ? 503 : (int) explode(' ', $http_response_header[0])[1]);
    exit($isBroken ? '' : $answer);
}
$world = json_decode(file_get_contents($dir.'/world.json'), true);
if ('GET' !== $_SERVER['REQUEST_METHOD']) {
    file_put_contents($dir.'/written', $path);
}
if ('Basic '.base64_encode('me@example.com:secret-of-jira') !== ($_SERVER['HTTP_AUTHORIZATION'] ?? '')) {
    http_response_code(401);
    exit('{"message":"Client must be authenticated to access this resource."}');
}
switch (true) {
    case '/rest/api/3/field' === $path:
        exit(json_encode($world['fields']));
    case '/rest/api/3/priority/search' === $path:
        exit(json_encode(['values' => array_map(static fn (string $n): array => ['name' => $n], ['Highest', 'High', 'Medium', 'Low', 'Lowest'])]));
    case '/rest/api/3/search/jql' === $path:
        file_put_contents($dir.'/jql', $_GET['jql'].' | '.$_GET['fields']);
        if (!str_starts_with($_GET['jql'], 'project = "'.$world['project'].'"')) {
            http_response_code(400);
            exit(json_encode(['errorMessages' => ["The value 'NOPE' does not exist for the field 'project'."]]));
        }
        $from = (int) substr($_GET['nextPageToken'] ?? 'page-0', 5);
        $issues = array_slice($world['issues'], $from, 3);
        foreach ($issues as &$issue) {
            // Never more than twenty, whatever there is.
            $issue['fields']['comment']['total'] = count($issue['fields']['comment']['comments']);
            $issue['fields']['comment']['comments'] = array_slice($issue['fields']['comment']['comments'], 0, 20);
        }
        $isLast = $from + 3 >= count($world['issues']);
        exit(json_encode(['issues' => $issues, 'isLast' => $isLast] + ($isLast ? [] : ['nextPageToken' => 'page-'.($from + 3)])));
    case 1 === preg_match('#^/rest/api/3/attachment/content/(\d+)$#', $path, $m):
        if ('false' !== ($_GET['redirect'] ?? null)) {
            header('Location: http://127.0.0.1:1/elsewhere', true, 303);
            exit;
        }
        isset($world['files'][$m[1]]) || http_response_code(404);
        header('Content-Type: application/octet-stream');
        exit(base64_decode($world['files'][$m[1]] ?? ''));
    case 1 === preg_match('#^/rest/api/3/issue/([\w-]+)/comment$#', $path, $m):
        $all = array_column($world['issues'], null, 'key')[$m[1]]['fields']['comment']['comments'];
        exit(json_encode(['startAt' => (int) $_GET['startAt'], 'total' => count($all), 'comments' => array_slice($all, (int) $_GET['startAt'], min(50, (int) $_GET['maxResults']))]));
}
http_response_code(404);
echo '{"message":"Not found"}';
