<?php

// A stand-in Gemini for `php -S` (GeminiSlowStreamTest): the model id in the URL picks how it behaves.
function event_line(string $text, ?string $finish = null): void
{
    echo 'data: '.json_encode(['candidates' => [array_filter(['content' => ['parts' => [['text' => $text]]], 'finishReason' => $finish])]])."\r\n\r\n";
    @ob_flush();
    flush();
}

$path = (string) $_SERVER['REQUEST_URI'];
$has = fn (string $word): bool => str_contains($path, $word);

if ($has('ping')) {
    exit('ok');
}

if ($has('refuse')) {
    http_response_code(429);
    header('Retry-After: 7');
    exit(json_encode(['error' => ['message' => 'slow down']]));
}

if ($has('redirect')) {
    header('Location: http://127.0.0.1:1/elsewhere', true, 302);
    exit;
}

header('Content-Type: text/event-stream');

if ($has('late-start')) {
    usleep(600_000);
}

if ($has('silent')) {
    sleep(3);
}

event_line('Hello');

if ($has('pause')) {
    usleep(600_000);
}

event_line(' world', 'STOP');
