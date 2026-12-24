<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waysdrop\Courier\CallStopped;
use Waysdrop\Courier\CourierClient;
use Waysdrop\Courier\CourierError;
use Waysdrop\Courier\Transport;
use Waysdrop\Tests\Support\StubServer;

/** `CourierClient` over real HTTP to a stub: keys, errors, retries, lists and files. */
final class CourierClientTest extends TestCase
{
    private const KEY = 'wsc_test_' . 'ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12';
    private const JOB = '0193b2f4-0000-7000-8000-00000000d001';
    private const STOP = '0193b2f4-0000-7000-8000-00000000c001';
    private const RIDER = '0193b2f4-0000-7000-8000-00000000a101';
    private const NOW = ['Retry-After' => '0'];

    private ?StubServer $server = null;

    protected function setUp(): void
    {
        // As in development: traces then carry arguments, which must not carry the key.
        ini_set('zend.exception_ignore_args', '0');
    }

    protected function tearDown(): void
    {
        $this->server = null;
    }

    /** @param list<array<string, mixed>|string> $replies */
    private function courier(array $replies, int $maxRetries = 2, int|float $timeout = 30): CourierClient
    {
        $this->server = StubServer::replies($replies);
        $courier = new CourierClient(self::KEY, $this->server->baseUrl, $timeout, $maxRetries);
        // No random part of a wait, so the tests are quick.
        $transport = (new \ReflectionProperty(CourierClient::class, 'transport'))->getValue($courier);
        (new \ReflectionProperty(Transport::class, 'random'))->setValue($transport, static fn (): float => 0.0);
        return $courier;
    }

    /** @return list<array{method: string, path: string, query: list<array{0: string, 1: string}>, headers: array<string, string>, body: string}> */
    private function requests(): array
    {
        return $this->server?->requests() ?? [];
    }

    private static function failure(callable $call): \Throwable
    {
        try {
            $call();
        } catch (\Throwable $e) {
            return $e;
        }
        self::fail('it did not fail');
    }

    private static function refused(callable $call): CourierError
    {
        $error = self::failure($call);
        self::assertInstanceOf(CourierError::class, $error);
        return $error;
    }

    /**
     * Everything a log or a debugger could show of a value. Of an error's trace, the arguments
     * of the SDK's own frames: the others hold what this test passed around itself.
     */
    private static function shown(mixed $thing): string
    {
        if ($thing instanceof \Throwable) {
            $frames = array_filter($thing->getTrace(), static fn (array $frame): bool => str_starts_with($frame['class'] ?? '', 'Waysdrop\\') && !str_starts_with($frame['class'] ?? '', 'Waysdrop\\Tests\\'));
            $public = get_object_vars($thing);
            return $thing->getMessage() . print_r($public, true) . print_r(array_column($frames, 'args'), true) . var_export($public, true);
        }
        ob_start();
        var_dump($thing);
        $dump = (string) ob_get_clean();
        $cast = is_object($thing) ? print_r((array) $thing, true) : '';
        return $dump . print_r($thing, true) . var_export($thing, true) . (string) json_encode($thing) . $cast;
    }

    // ------------------------------------------------------------- the client

    public function testTheKeyChoosesTheAddressAndBaseUrlCanReplaceIt(): void
    {
        $mock = new MockHandler(array_fill(0, 4, new Response(200, [], '{"data":{}}')));
        $sent = [];
        $stack = HandlerStack::create($mock);
        $stack->push(static function (callable $next) use (&$sent): callable {
            return static function ($request, array $options) use ($next, &$sent) {
                $sent[] = (string) $request->getUri();
                return $next($request, $options);
            };
        });
        $http = new HttpClient(['handler' => $stack]);
        $secret = str_repeat('0', 64);
        foreach ([['test', null], ['live', null], ['staging', null], ['test', 'https://other.example.com/']] as [$kind, $url]) {
            (new CourierClient("wsc_{$kind}_{$secret}", $url, http: $http))->getCourierAccount();
        }
        self::assertSame([
            'https://api.waysdrop.com/api/courier/me',
            'https://api.waysdrop.com/api/courier/me',
            'https://staging-api.waysdrop.com/api/courier/me',
            'https://other.example.com/api/courier/me',
        ], $sent);
    }

    public function testAWrongKeyIsRefusedAtOnceAndNeverRepeated(): void
    {
        $wrong = [
            [null, 'missing'],
            [false, 'missing'],
            ['', 'missing'],
            ['wsp_live_secretsecret', 'merchant key'],
            ["wsc_test_secretsecret\n", 'not a courier key'],
            ['Bearer wsc_test_secretsecret', 'not a courier key'],
        ];
        foreach ($wrong as [$key, $words]) {
            $error = self::failure(static fn () => new CourierClient($key));
            self::assertInstanceOf(\InvalidArgumentException::class, $error);
            self::assertStringContainsString($words, $error->getMessage());
            self::assertStringNotContainsString('secretsecret', self::shown($error));
        }
    }

    public function testTheKeyIsOnlySentOverHttpsOrToThisComputer(): void
    {
        foreach (['http://api.example.com', 'ftp://x.example.com', 'api.example.com', 'https://a:b@x.example.com', 'https://x.example.com?a=1', 'https://x.example.com#a', 'http://localhost\\@evil.example.com', "https://x.example.com\n", 'http://127.0.0.1.example.com'] as $url) {
            self::assertInstanceOf(\InvalidArgumentException::class, self::failure(static fn () => new CourierClient(self::KEY, $url)), $url);
        }
        foreach (['http://localhost:3000', 'http://127.0.0.1:1', 'http://[::1]:1', 'https://example.com/proxy/'] as $url) {
            self::assertInstanceOf(CourierClient::class, new CourierClient(self::KEY, $url));
        }
    }

    public function testWrongSettingsAreRefusedWithoutShowingTheKey(): void
    {
        foreach ([['timeout' => 0], ['timeout' => -1], ['timeout' => NAN], ['timeout' => INF], ['maxRetries' => -1], ['maxRetries' => 11]] as $bad) {
            $error = self::failure(static fn () => new CourierClient(self::KEY, ...$bad));
            self::assertInstanceOf(\InvalidArgumentException::class, $error);
            self::assertStringNotContainsString('ab12ab12', self::shown($error));
        }
    }

    public function testTheKeyIsNotInThePrintedClientOrAnyError(): void
    {
        $courier = $this->courier(['drop', StubServer::error(403, 'API_KEY_SCOPE_REQUIRED'), ['status' => 502, 'body' => 'x']], maxRetries: 0);
        $things = [
            $courier,
            $courier->listJobs(),
            self::refused(static fn () => $courier->getCourierAccount()),
            self::refused(static fn () => $courier->acceptJob(self::JOB, ['riderId' => self::RIDER])),
            self::refused(static fn () => $courier->listRiders()->page()),
        ];
        self::assertSame(self::KEY, $this->requests()[0]['headers']['api-key']);
        foreach ($things as $thing) {
            self::assertStringNotContainsString('ab12ab12', self::shown($thing));
        }
        self::assertStringContainsString('[hidden test key]', self::shown($courier));
        self::assertInstanceOf(\LogicException::class, self::failure(static fn () => serialize($courier)));
    }

    public function testAnIdThatWouldReachAnotherAddressIsRefusedBeforeSending(): void
    {
        $courier = $this->courier([StubServer::ok([])]);
        foreach (['', '..', 'a/b', 'a?b', 'a%2fb', "abc\n"] as $id) {
            self::assertInstanceOf(\InvalidArgumentException::class, self::failure(static fn () => $courier->getJob($id)), $id);
        }
        self::assertSame([], $this->requests());
    }

    public function testARedirectIsNotFollowed(): void
    {
        $other = StubServer::replies([StubServer::ok([])]);
        foreach ([301, 302, 307, 308] as $status) {
            $courier = $this->courier([['status' => $status, 'headers' => ['Location' => "{$other->baseUrl}/x?token=PRIVATE"], 'body' => '']]);
            $error = self::refused(static fn () => $courier->inviteRider(['name' => 'Tunde']));
            self::assertSame(CourierError::UNEXPECTED_RESPONSE, $error->errorCode);
            self::assertSame($status, $error->statusCode);
            self::assertStringContainsString('redirect', $error->getMessage());
            self::assertStringNotContainsString('PRIVATE', self::shown($error));
            self::assertCount(1, $this->requests());
        }
        self::assertSame([], $other->requests());
    }

    // ----------------------------------------------------------------- errors

    public function testAnErrorOfTheApiHasAllItsParts(): void
    {
        $courier = $this->courier([StubServer::error(422, 'CODE_INVALID', ['attemptsLeft' => 3])]);
        $error = self::refused(static fn () => $courier->completeStop(
            self::STOP,
            ['riderId' => self::RIDER, 'location' => ['lat' => 6.5, 'lon' => 3.4], 'code' => '0000'],
            ['idempotencyKey' => 'k-1'],
        ));
        self::assertSame('completeStop', $error->operation);
        self::assertSame('CODE_INVALID', $error->errorCode);
        self::assertSame(422, $error->statusCode);
        self::assertSame(422, $error->getCode());
        self::assertSame('Words about CODE_INVALID.', $error->getMessage());
        self::assertSame('What to do about CODE_INVALID.', $error->nextStep);
        self::assertSame(3, $error->details['attemptsLeft']);
        self::assertSame('0f9a6c1e-7b8d-4c2a-9e51-3d2f1a7b6c90', $error->correlationId);
        self::assertNull($error->retryAfterSeconds);
        self::assertSame('k-1', $error->idempotencyKey);
        self::assertTrue(CourierError::isCode($error, 'CODE_INVALID'));
        self::assertFalse(CourierError::isCode($error, 'CODE_LOCKED'));
        self::assertFalse(CourierError::isCode(new \RuntimeException(), 'CODE_INVALID'));
        self::assertCount(1, $this->requests());
    }

    public function testACodeFromANewerApiIsPassedOnAndTheWaitCanComeFromTheDetails(): void
    {
        $courier = $this->courier([StubServer::error(418, 'SOMETHING_NEW'), StubServer::error(423, 'CODE_LOCKED', ['retryAfterSeconds' => 600])]);
        $first = self::refused(static fn () => $courier->getCourierAccount());
        self::assertSame(['SOMETHING_NEW', 418], [$first->errorCode, $first->statusCode]);
        self::assertNull($first->idempotencyKey);
        self::assertSame(600, self::refused(static fn () => $courier->getCourierAccount())->retryAfterSeconds);
    }

    public function testAnAnswerThatIsNotFromTheApiIsOneClearErrorWithoutItsText(): void
    {
        $html = '<html>PRIVATE PAGE</html>';
        $replies = [
            ['status' => 502, 'body' => $html, 'headers' => ['X-Correlation-Id' => 'abc-12345']],
            ['status' => 200, 'body' => $html],
            ['status' => 200, 'body' => ''],
            ['status' => 200, 'body' => 'null'],
            ['status' => 200, 'body' => '"PRIVATE"'],
            ['status' => 200, 'body' => '{"data": "PRIVATE"}'],
            ['status' => 404, 'body' => '{"message": "PRIVATE"}'],
            ['status' => 500, 'body' => '{"details": {"code": 7}, "note": "PRIVATE"}'],
        ];
        $courier = $this->courier($replies, maxRetries: 0);
        foreach ($replies as $i => $reply) {
            $error = self::refused(static fn () => $courier->getCourierAccount());
            self::assertSame(CourierError::UNEXPECTED_RESPONSE, $error->errorCode, (string) $i);
            self::assertSame($reply['status'], $error->statusCode);
            self::assertStringNotContainsString('PRIVATE', $error->getMessage() . $error->nextStep . print_r($error->details, true));
            self::assertSame($i === 0 ? 'abc-12345' : null, $error->correlationId);
        }
    }

    public function testAProxysErrorOnAWriteSaysToKeepTheKey(): void
    {
        $courier = $this->courier([['status' => 504, 'body' => '<html>']], maxRetries: 0);
        $error = self::refused(static fn () => $courier->inviteRider(['name' => 'Tunde']));
        self::assertSame(CourierError::UNEXPECTED_RESPONSE, $error->errorCode);
        self::assertNotNull($error->idempotencyKey);
        self::assertStringContainsString('may have happened', $error->nextStep);
    }

    public function testValuesANewerApiSendsAreGivenAsTheyAre(): void
    {
        $job = ['object' => 'job', 'id' => self::JOB, 'status' => 'TELEPORTED', 'actions' => ['BEAM_UP'], 'extra' => ['new' => true]];
        $courier = $this->courier([StubServer::ok($job)]);
        self::assertSame($job, $courier->getJob(self::JOB));
    }

    // ---------------------------------------------------- retries, idempotency

    public function testAWriteIsSentAgainWithTheSameKeyAndBody(): void
    {
        $courier = $this->courier(['drop', StubServer::error(503, 'SERVICE_BUSY', [], self::NOW), StubServer::ok(['status' => 'ASSIGNED'])]);
        self::assertSame(['status' => 'ASSIGNED'], $courier->acceptJob(self::JOB, ['riderId' => self::RIDER]));
        $requests = $this->requests();
        self::assertCount(3, $requests);
        $keys = array_unique(array_column(array_column($requests, 'headers'), 'idempotency-key'));
        self::assertCount(1, $keys);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $keys[0]);
        self::assertSame(['{"riderId":"' . self::RIDER . '"}'], array_values(array_unique(array_column($requests, 'body'))));
    }

    public function testEachActionGetsItsOwnKeyAndTheCallersIsUsedWhenGiven(): void
    {
        $courier = $this->courier([StubServer::ok([])]);
        $accept = static fn (array $options = []) => $courier->acceptJob(self::JOB, ['riderId' => self::RIDER], $options);
        $accept();
        $accept();
        $accept(['idempotencyKey' => 'accept:42']);
        [$a, $b, $c] = array_column(array_column($this->requests(), 'headers'), 'idempotency-key');
        self::assertNotSame($a, $b);
        self::assertSame('accept:42', $c);

        $wrong = [
            static fn () => $accept(['idempotencyKey' => '']),
            static fn () => $accept(['idempotencyKey' => 'has space']),
            static fn () => $accept(['idempotencyKey' => str_repeat('x', 256)]),
            static fn () => $accept(['idempotencyKey' => "line\n"]),
            static fn () => $accept(['idempotency_key' => 'misspelt']),
            static fn () => $courier->getCourierAccount(['idempotencyKey' => 'a-read']),
            static fn () => $courier->sendRiderLocations(['locations' => []], ['idempotencyKey' => 'none-here']),
            static fn () => $courier->getCourierAccount(['timeout' => 0]),
            static fn () => $courier->getCourierAccount(['shouldStop' => true]),
            static fn () => $courier->listJobs(['riderId' => ['a']])->page(),
            static fn () => $courier->inviteRider(['name' => "\xff"]),
        ];
        foreach ($wrong as $i => $call) {
            self::assertInstanceOf(\InvalidArgumentException::class, self::failure($call), (string) $i);
        }
        self::assertCount(3, $this->requests());
    }

    /** @return iterable<string, array{string, int|null, bool}> */
    public static function retryTable(): iterable
    {
        yield 'no connection' => ['CONNECTION_FAILED', null, true];
        yield 'no answer in time' => ['REQUEST_TIMED_OUT', null, true];
        yield '429' => ['RATE_LIMITED', 429, true];
        yield '429 from a proxy' => ['UNEXPECTED_RESPONSE', 429, true];
        yield 'busy' => ['SERVICE_BUSY', 503, true];
        yield '503 from a load balancer' => ['UNEXPECTED_RESPONSE', 503, true];
        yield '500 of ours' => ['INTERNAL_ERROR', 500, true];
        yield '500 from a proxy' => ['UNEXPECTED_RESPONSE', 500, true];
        yield '502' => ['UNEXPECTED_RESPONSE', 502, true];
        yield '504' => ['UNEXPECTED_RESPONSE', 504, true];
        yield 'first try still running' => ['IDEMPOTENCY_REQUEST_IN_PROGRESS', 409, true];
        yield 'a new pickup code was sent, 409' => ['CODE_UNAVAILABLE', 409, false];
        yield 'a new pickup code was sent, 503' => ['CODE_UNAVAILABLE', 503, false];
        yield 'another 503 of ours' => ['SOMETHING_NEW', 503, false];
        yield 'another 500 of ours' => ['SOMETHING_NEW', 500, false];
        yield '501 from a proxy' => ['UNEXPECTED_RESPONSE', 501, false];
        yield '200 that is not ours' => ['UNEXPECTED_RESPONSE', 200, false];
        yield '307' => ['UNEXPECTED_RESPONSE', 307, false];
        yield 'wrong field' => ['VALIDATION_FAILED', 400, false];
        yield 'bad key' => ['API_KEY_INVALID', 401, false];
        yield 'key reused' => ['IDEMPOTENCY_KEY_REUSED', 409, false];
        yield 'taken' => ['ALREADY_ASSIGNED', 409, false];
        yield 'locked' => ['CODE_LOCKED', 423, false];
    }

    #[DataProvider('retryTable')]
    public function testTheRetryTable(string $code, ?int $status, bool $again): void
    {
        $error = new CourierError($code, 'm', 'n', 'getJob', $status);
        self::assertSame($again ? 0.5 : null, Transport::retryWait($error, 0, 0.0));
    }

    public function testTheWaitIsRetryAfterDoubledEachTimeWithARandomPartAndAtMostAMinute(): void
    {
        $wait = static fn (?int $after, int $done = 0, float $random = 0.0): ?float => Transport::retryWait(new CourierError('RATE_LIMITED', 'm', 'n', 'getJob', 429, retryAfterSeconds: $after), $done, $random);
        self::assertSame(0.5, $wait(null));
        self::assertSame(1.0, $wait(null, 1));
        self::assertSame(2.0, $wait(null, 2));
        self::assertSame(10.25, $wait(10, 0, 0.25));
        self::assertSame(20.0, $wait(10, 1));
        self::assertSame(60.0, $wait(40, 1));
        self::assertSame(60.5, $wait(60, 0, 0.5));
        self::assertNull($wait(61));
        self::assertSame(0.0, $wait(0, 3));
    }

    public function testItStopsAfterMaxRetriesAndTheErrorHasTheKeyToGoOnWith(): void
    {
        $limited = StubServer::error(429, 'RATE_LIMITED', ['limit' => 'calls'], self::NOW);
        $courier = $this->courier([$limited]);
        $error = self::refused(static fn () => $courier->acceptJob(self::JOB, ['riderId' => self::RIDER]));
        self::assertSame(['RATE_LIMITED', 'calls', 0], [$error->errorCode, $error->details['limit'], $error->retryAfterSeconds]);
        self::assertCount(3, $this->requests());
        self::assertSame($this->requests()[0]['headers']['idempotency-key'], $error->idempotencyKey);

        $once = $this->courier([$limited], maxRetries: 0);
        self::refused(static fn () => $once->getCourierAccount());
        self::assertCount(1, $this->requests());
    }

    public function testRetryAfterIsWaitedOutAndADayLimitComesAtOnce(): void
    {
        $courier = $this->courier([StubServer::error(429, 'RATE_LIMITED', [], ['Retry-After' => '1']), StubServer::ok([])]);
        $start = hrtime(true);
        $courier->getCourierAccount();
        self::assertGreaterThanOrEqual(0.99, (hrtime(true) - $start) / 1e9);

        $limited = $this->courier([StubServer::error(429, 'RATE_LIMITED', [], ['Retry-After' => '86400'])]);
        self::assertSame(86400, self::refused(static fn () => $limited->getCourierAccount())->retryAfterSeconds);
        self::assertCount(1, $this->requests());
    }

    public function testNoAnswerInTimeAndNoConnectionSayWhatToDo(): void
    {
        $courier = $this->courier(['hang', 'drop'], maxRetries: 0);
        $late = self::refused(static fn () => $courier->acceptJob(self::JOB, ['riderId' => self::RIDER], ['timeout' => 0.3]));
        self::assertSame(CourierError::REQUEST_TIMED_OUT, $late->errorCode);
        self::assertNull($late->statusCode);
        self::assertNull($late->correlationId);
        self::assertStringContainsString('same `idempotencyKey`', $late->nextStep);
        self::assertSame($this->requests()[0]['headers']['idempotency-key'], $late->idempotencyKey);
        $lost = self::refused(static fn () => $courier->getCourierAccount());
        self::assertSame(CourierError::CONNECTION_FAILED, $lost->errorCode);
        self::assertStringNotContainsString('idempotencyKey', $lost->nextStep);
        self::assertStringNotContainsString('127.0.0.1', $lost->getMessage());
        self::assertNull($lost->getPrevious());
    }

    public function testShouldStopEndsACallAndAWait(): void
    {
        $courier = $this->courier(['hang', StubServer::error(429, 'RATE_LIMITED', [], ['Retry-After' => '30']), StubServer::ok(['ok' => true])]);
        $after = static function (float $seconds): callable {
            $until = hrtime(true) + (int) ($seconds * 1e9);
            return static fn (): bool => hrtime(true) >= $until;
        };
        $start = hrtime(true);
        $call = self::failure(static fn () => $courier->acceptJob(self::JOB, ['riderId' => self::RIDER], ['shouldStop' => $after(0.3)]));
        self::assertInstanceOf(CallStopped::class, $call);
        self::assertSame('acceptJob', $call->operation);
        self::assertSame($this->requests()[0]['headers']['idempotency-key'], $call->idempotencyKey);
        $wait = self::failure(static fn () => $courier->getJob(self::JOB, ['shouldStop' => $after(0.3)]));
        self::assertInstanceOf(CallStopped::class, $wait);
        self::assertNull($wait->idempotencyKey);
        self::assertLessThan(5, (hrtime(true) - $start) / 1e9);
        self::assertCount(2, $this->requests());

        $before = self::failure(static fn () => $courier->getJob(self::JOB, ['shouldStop' => static fn () => true]));
        self::assertInstanceOf(CallStopped::class, $before);
        self::assertCount(2, $this->requests());
        // A call that is never stopped ends as usual.
        self::assertSame(['ok' => true], $courier->getJob(self::JOB, ['shouldStop' => static fn () => false]));
    }

    public function testTheCorrelationIdGoesAlong(): void
    {
        $courier = $this->courier([StubServer::ok([])]);
        $courier->getCourierAccount(['correlationId' => 'my-call-0001']);
        self::assertSame('my-call-0001', $this->requests()[0]['headers']['x-correlation-id']);
        self::assertInstanceOf(\InvalidArgumentException::class, self::failure(static fn () => $courier->getCourierAccount(['correlationId' => "a\n"])));
    }

    // ------------------------------------------------------------------ lists

    /** @return list<array<string, mixed>> three pages, the middle one empty */
    private static function pages(): array
    {
        $page = static fn (array $items, ?string $next): array => StubServer::ok(['items' => $items, 'page' => ['limit' => 2, 'nextCursor' => $next]]);
        return [$page([['id' => 'a'], ['id' => 'b']], 'c2'), $page([], 'c3'), $page([['id' => 'c']], null)];
    }

    public function testAListGivesEveryItemPageAfterPageWithTheSameFilters(): void
    {
        $courier = $this->courier(self::pages());
        $all = iterator_to_array($courier->listJobs(['state' => 'PAST', 'limit' => 2]));
        self::assertSame(['a', 'b', 'c'], array_column($all, 'id'));
        self::assertSame([
            [['state', 'PAST'], ['limit', '2']],
            [['state', 'PAST'], ['limit', '2'], ['cursor', 'c2']],
            [['state', 'PAST'], ['limit', '2'], ['cursor', 'c3']],
        ], array_column($this->requests(), 'query'));
    }

    public function testAListAsksOnlyWhenUsedGivesOnePageAndCanStopEarly(): void
    {
        $courier = $this->courier(self::pages());
        $list = $courier->listRiders(['limit' => null]);
        self::assertSame([], $this->requests());
        foreach ($courier->listJobRequests() as $request) {
            self::assertSame('a', $request['id']);
            break;
        }
        self::assertCount(1, $this->requests());
        self::assertSame(['items' => [], 'page' => ['limit' => 2, 'nextCursor' => 'c3']], $list->page());
        $courier->listVehicles(['cursor' => 'mine'])->page();
        self::assertSame([[], [], [['cursor', 'mine']]], array_column($this->requests(), 'query'));
    }

    public function testAListThatFailsThrowsOnAnyPage(): void
    {
        $courier = $this->courier([self::pages()[0], StubServer::error(400, 'INVALID_CURSOR')]);
        $seen = [];
        $error = self::refused(static function () use ($courier, &$seen): void {
            foreach ($courier->listJobs() as $job) {
                $seen[] = $job['id'];
            }
        });
        self::assertSame(['a', 'b'], $seen);
        self::assertSame('INVALID_CURSOR', $error->errorCode);
        $odd = $this->courier([StubServer::ok(['nothing' => true])]);
        self::assertSame(CourierError::UNEXPECTED_RESPONSE, self::refused(static fn () => $odd->listJobs()->page())->errorCode);
    }

    // ------------------------------------------------------------------ files

    public function testAFileCanBeBytesAStreamOrAPathAndIsSentAgainWhole(): void
    {
        $bytes = "\xff\xd8\xff\x00\x01\x02\r\n--not-a-boundary";
        $path = (string) tempnam(sys_get_temp_dir(), 'private-name-');
        file_put_contents($path, $bytes);
        $resource = fopen($path, 'rb');
        $courier = $this->courier([
            StubServer::error(503, 'SERVICE_BUSY', [], self::NOW), StubServer::ok([], 201),
            StubServer::error(503, 'SERVICE_BUSY', [], self::NOW), StubServer::ok([], 201),
            StubServer::error(503, 'SERVICE_BUSY', [], self::NOW), StubServer::ok([], 201),
            StubServer::error(503, 'SERVICE_BUSY', [], self::NOW), StubServer::ok([], 201),
        ]);
        foreach ([$bytes, $resource, Utils::streamFor($bytes), new \SplFileInfo($path)] as $file) {
            $courier->uploadProof(['riderId' => self::RIDER, 'stopId' => self::STOP, 'kind' => 'PHOTO', 'file' => $file]);
        }
        fclose($resource);
        unlink($path);
        $requests = $this->requests();
        self::assertCount(8, $requests);
        foreach ($requests as $i => $request) {
            self::assertStringContainsString("name=\"file\"; filename=\"image\"", $request['body']);
            self::assertStringContainsString("\r\n\r\n{$bytes}\r\n--", $request['body']);
            self::assertStringNotContainsString('private-name', $request['body']);
            // The file goes last, after the fields.
            self::assertGreaterThan(strpos($request['body'], 'name="kind"'), strpos($request['body'], 'name="file"'));
            if ($i % 2 === 1) {
                self::assertSame($requests[$i - 1]['body'], $request['body']);
            }
        }
    }

    public function testAFileOver9MbAMissingFileAndAWrongValueAreRefusedBeforeSending(): void
    {
        $courier = $this->courier([StubServer::ok([])]);
        $send = static fn (mixed $file) => static fn () => $courier->uploadVehiclePhoto(['file' => $file]);
        $given = 0;
        $endless = new PumpStream(static function (int $length) use (&$given): string {
            $given += $length;
            return str_repeat("\x00", $length);
        });
        $zeros = fopen('/dev/zero', 'rb');
        foreach ([str_repeat("\x00", 9 * 1024 * 1024 + 1), $endless, $zeros] as $big) {
            $error = self::refused($send($big));
            self::assertSame('UPLOAD_TOO_LARGE', $error->errorCode);
            self::assertNull($error->statusCode);
        }
        fclose($zeros);
        self::assertLessThanOrEqual(9 * 1024 * 1024 + 65536, $given);
        // A text is refused: it is a path or a name passed by mistake.
        foreach ([new \SplFileInfo('/no/such/file.jpg'), new \SplFileInfo(__DIR__), 'photo.jpg', __FILE__, '', null, 42, [], new \stdClass()] as $i => $file) {
            self::assertInstanceOf(\InvalidArgumentException::class, self::failure($send($file)), (string) $i);
        }
        self::assertSame([], $this->requests());
        // Nine megabytes exactly is taken.
        $courier->uploadVehiclePhoto(['file' => str_repeat("\x00", 9 * 1024 * 1024)]);
        self::assertCount(1, $this->requests());
    }
}
