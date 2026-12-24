<?php

declare(strict_types=1);

namespace Waysdrop\Tests\Support;

/** Runs `stub-server.php` as its own process, and reads what reached it. */
final class StubServer
{
    public readonly string $baseUrl;

    private readonly string $folder;

    /** @var resource|null */
    private $process;

    private function __construct(string $handler, mixed $config)
    {
        $this->folder = sys_get_temp_dir() . '/waysdrop-stub-' . bin2hex(random_bytes(8));
        mkdir($this->folder);
        file_put_contents("{$this->folder}/config.json", json_encode($config, JSON_THROW_ON_ERROR));
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/stub-server.php', $handler, $this->folder],
            [1 => ['pipe', 'w']],
            $pipes,
        );
        $address = $process === false ? false : fgets($pipes[1]);
        if ($process === false || $address === false) {
            throw new \RuntimeException('the stub server did not start');
        }
        $this->process = $process;
        $this->baseUrl = 'http://' . trim($address);
    }

    /**
     * Answers with each of `$replies` in turn, then the last one again.
     *
     * @param list<array<string, mixed>|string> $replies
     */
    public static function replies(array $replies): self
    {
        return new self(__DIR__ . '/scripted-handler.php', $replies);
    }

    public static function handler(string $file, mixed $config = null): self
    {
        return new self($file, $config);
    }

    /** @return array{status: int, body: array<string, mixed>} */
    public static function ok(mixed $data, int $status = 200): array
    {
        return ['status' => $status, 'body' => ['success' => true, 'message' => 'OK', 'data' => $data]];
    }

    /**
     * An error body of the Courier API.
     *
     * @param array<string, mixed> $details
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    public static function error(int $status, string $code, array $details = [], array $headers = []): array
    {
        return ['status' => $status, 'headers' => $headers, 'body' => [
            'statusCode' => $status,
            'correlationId' => '0f9a6c1e-7b8d-4c2a-9e51-3d2f1a7b6c90',
            'message' => "Words about {$code}.",
            'details' => ['code' => $code, 'nextStep' => "What to do about {$code}."] + $details,
        ]];
    }

    /**
     * @return list<array{method: string, path: string, query: list<array{0: string, 1: string}>, rawQuery: string, headers: array<string, string>, body: string}>
     */
    public function requests(): array
    {
        $file = "{$this->folder}/requests.jsonl";
        $out = [];
        foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [] as $line) {
            $request = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
            $request['body'] = (string) base64_decode($request['body'], true);
            $out[] = $request;
        }
        return $out;
    }

    public function __destruct()
    {
        if ($this->process !== null) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }
        array_map('unlink', glob("{$this->folder}/*") ?: []);
        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
    }
}
