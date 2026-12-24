<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waysdrop\Contract\Generator;
use Waysdrop\Courier\CourierClient;
use Waysdrop\Courier\CourierContract;
use Waysdrop\Courier\CourierError;
use Waysdrop\Courier\CourierList;
use Waysdrop\Courier\CourierWebhooks;
use Waysdrop\Tests\Support\Schema;
use Waysdrop\Tests\Support\StubServer;

require_once __DIR__ . '/../contract/generate.php';

/**
 * Every method of `CourierClient` against `contract/courier/openapi/courier-api.yaml`: each is
 * really called, and what arrives is compared with the contract.
 */
final class CourierContractTest extends TestCase
{
    private const KEY = 'wsc_test_' . 'ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12';
    private const IMAGE = "\xff\xd8\xff\x00not a real image";
    /** What Guzzle and curl add by themselves. */
    private const TRANSPORT_HEADERS = ['host', 'user-agent', 'content-length', 'expect', 'connection', 'accept-encoding'];

    private static ?Generator $generator = null;

    private static function generator(): Generator
    {
        return self::$generator ??= new Generator();
    }

    public function testTheGeneratedFilesAreWhatTheContractGives(): void
    {
        foreach (self::generator()->files() as $file => $content) {
            self::assertSame($content, file_get_contents($file), 'run `php contract/generate.php`: ' . basename($file));
        }
        $source = json_decode((string) file_get_contents(Generator::CONTRACT_DIR . '/SOURCE.json'), true, 8, JSON_THROW_ON_ERROR);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{40}\z/', $source['commit']);
    }

    public function testTheClientHasExactlyTheOperationsOfTheContract(): void
    {
        $methods = [];
        foreach ((new \ReflectionClass(CourierClient::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->name, '__')) {
                $methods[] = $method->name;
            }
        }
        $operations = array_column(self::generator()->operations(), 'name');
        sort($methods);
        sort($operations);
        self::assertCount(29, $operations);
        self::assertSame($operations, $methods);
    }

    public function testTheErrorCodesAndEventTypesAreThoseOfTheContract(): void
    {
        $contract = self::generator()->contract();
        self::assertSame($contract['components']['schemas']['CourierErrorCode']['enum'], array_keys(CourierError::CODES));
        self::assertSame(self::generator()->errorCodes(), CourierContract::ERROR_CODES);
        foreach (CourierError::CODES as $code => ['status' => $status, 'meaning' => $meaning]) {
            self::assertGreaterThanOrEqual(400, $status, $code);
            self::assertNotSame('', $meaning, $code);
        }
        self::assertCount(10, CourierWebhooks::EVENT_TYPES);
        self::assertSame(array_column(self::generator()->events(), 'type'), CourierWebhooks::EVENT_TYPES);
    }

    /** @return iterable<string, array{string}> */
    public static function operationNames(): iterable
    {
        foreach (self::generator()->operations() as $operation) {
            yield $operation['name'] => [$operation['name']];
        }
    }

    #[DataProvider('operationNames')]
    public function testOperation(string $name): void
    {
        $operation = array_column(self::generator()->operations(), null, 'name')[$name];
        ['answer' => $answer, 'body' => $body, 'parameters' => $parameters] = $operation;
        $schema = new Schema(self::generator()->contract(), dirname(Generator::CONTRACT_FILE));
        $server = StubServer::replies([['status' => $answer['status'], 'body' => $answer['example']]]);
        $courier = new CourierClient(self::KEY, $server->baseUrl);

        $in = static fn (string $where): array => array_filter($parameters, static fn (array $p): bool => $p['in'] === $where);
        $path = $operation['path'];
        $ids = [];
        foreach ($in('path') as $parameter) {
            $ids[] = $id = $parameter['schema']['example'];
            $path = str_replace("{{$parameter['name']}}", $id, $path);
        }
        $query = [];
        foreach ($in('query') as $parameter) {
            $query[$parameter['name']] = $parameter['schema']['example'] ?? $parameter['example'];
        }
        $isForm = ($body['type'] ?? null) === 'multipart/form-data';
        $arguments = $ids;
        if ($body !== null) {
            $arguments[] = $isForm ? ['file' => self::IMAGE] + $body['example'] : $body['example'];
        }
        if ($query !== []) {
            $arguments[] = $query;
        }

        $result = $courier->{$name}(...$arguments);
        if ($result instanceof CourierList) {
            $result = $result->page();
        }

        // The answer: its `data`, whole and unchanged.
        self::assertSame($answer['example']['data'], $result);
        self::assertSame([], $schema->problems($result, $answer['schema']));

        // The request.
        [$got] = $server->requests() + [null];
        self::assertCount(1, $server->requests());
        self::assertSame($operation['method'], $got['method']);
        self::assertSame($path, $got['path']);
        self::assertEqualsCanonicalizing(
            array_map(static fn (string $key, mixed $value): array => [$key, (string) $value], array_keys($query), $query),
            $got['query'],
        );

        // The headers: the key, and an Idempotency-Key exactly where the contract has one.
        $headers = array_diff_key($got['headers'], array_flip(self::TRANSPORT_HEADERS));
        self::assertSame(self::KEY, $headers['api-key']);
        $keyed = array_column($in('header'), null, 'name')['Idempotency-Key'] ?? null;
        if ($keyed !== null) {
            self::assertMatchesRegularExpression('~' . $keyed['schema']['pattern'] . '~', $headers['idempotency-key']);
        }
        $expected = ['accept', 'api-key', ...($keyed !== null ? ['idempotency-key'] : []), ...($body !== null ? ['content-type'] : [])];
        self::assertEqualsCanonicalizing($expected, array_keys($headers));
        self::assertSame('application/json', $headers['accept']);

        // The body.
        if ($body === null) {
            self::assertSame('', $got['body']);
            return;
        }
        self::assertSame($body['type'], explode(';', $headers['content-type'])[0]);
        if (!$isForm) {
            $sent = json_decode($got['body'], true, 32, JSON_THROW_ON_ERROR);
            self::assertEquals($body['example'], $sent);
            self::assertSame([], $schema->problems($sent, $body['schema']));
            return;
        }
        $fields = self::form($headers['content-type'], $got['body']);
        self::assertSame(self::IMAGE, $fields['file']);
        self::assertEquals($body['example'], ['file' => $body['example']['file']] + $fields);
        self::assertSame([], $schema->problems(['file' => ''] + $fields, $body['schema']));
    }

    /** @return array<string, string> the fields of a multipart body */
    private static function form(string $contentType, string $body): array
    {
        $boundary = explode('boundary=', $contentType)[1];
        $fields = [];
        foreach (array_slice(explode("--{$boundary}", $body), 1, -1) as $part) {
            [$head, $content] = explode("\r\n\r\n", $part, 2);
            preg_match('/ name="([^"]+)"/', $head, $name);
            $fields[$name[1]] = substr($content, 0, -2);
        }
        return $fields;
    }
}
