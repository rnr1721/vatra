<?php

// A model that says what the test has prepared, in both languages of providers. It writes down what it was asked.
$dir = getenv('FAKE_DIR');
if (str_starts_with($_SERVER['REQUEST_URI'], '/api/v1/')) {
    // Between the assistant and Vatra, to break the connection at a chosen moment.
    $body = file_get_contents('php://input');
    $break = (string) @file_get_contents($dir.'/break');
    if ('' !== $break && str_contains($_SERVER['REQUEST_URI'].$body, $break)) {
        http_response_code(503);
        exit;
    }
    $answer = file_get_contents(getenv('VATRA').$_SERVER['REQUEST_URI'], false, stream_context_create(['http' => [
        'method' => $_SERVER['REQUEST_METHOD'], 'content' => $body, 'ignore_errors' => true,
        'header' => array_filter(['Content-Type: application/json', 'Authorization: '.($_SERVER['HTTP_AUTHORIZATION'] ?? ''), isset($_SERVER['HTTP_IDEMPOTENCY_KEY']) ? 'Idempotency-Key: '.$_SERVER['HTTP_IDEMPOTENCY_KEY'] : null]),
    ]]));
    http_response_code((int) explode(' ', $http_response_header[0])[1]);
    exit($answer);
}
$asked = json_decode(file_get_contents('php://input'), true);
$isAnthropic = str_ends_with($_SERVER['REQUEST_URI'], '/messages');
file_put_contents($dir.'/asked.jsonl', json_encode(['body' => $asked, 'key' => $_SERVER['HTTP_X_API_KEY'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? null])."\n", FILE_APPEND);
$script = json_decode(file_get_contents($dir.'/script.json'), true);
$say = array_shift($script) ?? ['text' => 'Nothing was prepared'];
file_put_contents($dir.'/script.json', json_encode($script));
header('Content-Type: application/json');
if (isset($say['status'])) {
    http_response_code($say['status']);
    exit(json_encode(['error' => ['message' => 'secret detail of the provider']]));
}
$calls = $say['calls'] ?? [];
if ($isAnthropic) {
    exit(json_encode(['content' => [
        ['type' => 'thinking', 'thinking' => 'hm', 'signature' => 'sig'],
        ...(isset($say['text']) ? [['type' => 'text', 'text' => $say['text']]] : []),
        ...array_map(static fn ($c, $i) => ['type' => 'tool_use', 'id' => "c$i", 'name' => $c[0], 'input' => (object) $c[1]], $calls, array_keys($calls)),
    ]]));
}
exit(json_encode(['choices' => [['message' => [
    'role' => 'assistant', 'content' => $say['text'] ?? null, 'reasoning_content' => 'hm',
] + ([] === $calls ? [] : ['tool_calls' => array_map(static fn ($c, $i) => ['id' => "c$i", 'type' => 'function', 'function' => ['name' => $c[0], 'arguments' => is_string($c[1]) ? $c[1] : json_encode((object) $c[1])]], $calls, array_keys($calls))])]]]));
