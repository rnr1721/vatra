<?php

// Plays both Vatra and the places where messages go. What it answers is set in a file, what it gets is written to another.
$dir = getenv('FAKE_DIR');
$world = json_decode(file_get_contents($dir.'/world.json'), true);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');

if ('/api/v1/inbox' === $path) {
    $token = substr($_SERVER['HTTP_AUTHORIZATION'] ?? '', 7);
    if (!isset($world['inbox'][$token])) {
        http_response_code(401);
        exit('{"detail":"A valid token is required."}');
    }
    $items = $world['inbox'][$token];
    $from = isset($_GET['after']) ? array_search($_GET['after'], array_column($items, 'id'), true) + 1 : 0;
    $page = array_slice($items, $from, 200);
    exit(json_encode(['items' => $page, 'next' => $from + 200 < count($items) ? end($page)['id'] : null, 'unread' => count($items)]));
}
if (in_array($path, $world['broken'] ?? [], true)) {
    http_response_code(429);
    header('Retry-After: 2');
    exit('{"description":"Too fast"}');
}
file_put_contents($dir.'/got.jsonl', json_encode(['path' => $path, 'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? null, 'body' => json_decode(file_get_contents('php://input'), true)])."\n", FILE_APPEND);
echo '{"ok":true}';
