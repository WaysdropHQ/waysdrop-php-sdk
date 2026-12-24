<?php

/**
 * A real HTTP server for the tests: `php stub-server.php <handler.php> <folder>`.
 *
 * The handler file returns `function (array $request, int $index, mixed $config): array|string`,
 * giving `['status' => ..., 'headers' => [...], 'body' => string|array]`, `'drop'` to cut the
 * connection or `'hang'` to say nothing. `config.json` in the folder is its `$config`; each
 * request is added to `requests.jsonl` there. It serves one request a connection, until killed.
 */

declare(strict_types=1);

[, $handlerFile, $folder] = $argv;
$handler = require $handlerFile;
$config = json_decode((string) file_get_contents("{$folder}/config.json"), true);

$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($server === false) {
    fwrite(STDERR, "cannot listen: {$error}\n");
    exit(1);
}
echo stream_socket_get_name($server, false), "\n";

$held = [];
for ($index = 0; $connection = stream_socket_accept($server, 60);) {
    $head = '';
    while (!str_contains($head, "\r\n\r\n") && ($chunk = fread($connection, 8192)) !== false && $chunk !== '') {
        $head .= $chunk;
    }
    if (!str_contains($head, "\r\n\r\n")) {
        fclose($connection);
        continue;
    }
    [$head, $body] = explode("\r\n\r\n", $head, 2);
    $lines = explode("\r\n", $head);
    [$method, $target] = explode(' ', array_shift($lines));
    $headers = [];
    foreach ($lines as $line) {
        [$name, $value] = explode(':', $line, 2);
        $headers[strtolower($name)] = trim($value);
    }
    if (strtolower($headers['expect'] ?? '') === '100-continue') {
        fwrite($connection, "HTTP/1.1 100 Continue\r\n\r\n");
    }
    $length = (int) ($headers['content-length'] ?? 0);
    while (strlen($body) < $length && ($chunk = fread($connection, 65536)) !== false && $chunk !== '') {
        $body .= $chunk;
    }
    $url = parse_url($target);
    $query = [];
    foreach (array_filter(explode('&', $url['query'] ?? ''), 'strlen') as $pair) {
        [$name, $value] = explode('=', $pair, 2) + [1 => ''];
        $query[] = [rawurldecode($name), rawurldecode($value)];
    }
    $request = ['method' => $method, 'path' => $url['path'] ?? '/', 'query' => $query, 'rawQuery' => $url['query'] ?? '', 'headers' => $headers, 'body' => base64_encode($body)];
    file_put_contents("{$folder}/requests.jsonl", json_encode($request, JSON_THROW_ON_ERROR) . "\n", FILE_APPEND);

    $reply = $handler(['body' => $body] + $request, $index++, $config);
    if ($reply === 'hang') {
        $held[] = $connection;
        continue;
    }
    if ($reply !== 'drop') {
        $text = $reply['body'] ?? '';
        $text = is_string($text) ? $text : json_encode($text, JSON_THROW_ON_ERROR);
        $out = 'HTTP/1.1 ' . ($reply['status'] ?? 200) . " Stub\r\n";
        foreach (($reply['headers'] ?? []) + ['Content-Type' => 'application/json'] as $name => $value) {
            $out .= "{$name}: {$value}\r\n";
        }
        fwrite($connection, $out . 'Content-Length: ' . strlen($text) . "\r\nConnection: close\r\n\r\n" . $text);
    }
    fclose($connection);
}
