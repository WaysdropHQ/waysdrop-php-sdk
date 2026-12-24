<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Waysdrop\Client;
use Waysdrop\OAuth\Client as OAuthClient;
use Waysdrop\OAuth\OAuthException;
use Waysdrop\Tests\Support\StubServer;
use Waysdrop\WaysdropException;

/**
 * The merchant, storefront and OAuth clients never give their key away: no redirect is
 * followed, nothing printed shows it, an answer that isn't ours is one clear error, every
 * call has a time limit, and a token that can't go in a header is refused unsent.
 */
final class MerchantClientSafetyTest extends TestCase
{
    private const HEX = 'ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12';
    private const KEY = 'wsp_live_' . self::HEX;
    private const PUBLIC_KEY = 'wsp_pub_live_' . self::HEX;
    private const CLIENT_ID = 'wdo_live_' . 'cd34cd34cd34cd34cd34cd34cd34cd34';
    private const SECRET = 'very-private-client-secret';

    protected function setUp(): void
    {
        // As in development: traces then carry arguments, which must not carry a secret.
        ini_set('zend.exception_ignore_args', '0');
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

    /** What a log or a debugger shows of a value; of an error, its words and the SDK's own trace. */
    private static function shown(mixed $thing): string
    {
        if ($thing instanceof \Throwable) {
            $frames = array_filter($thing->getTrace(), static fn (array $frame): bool => str_starts_with($frame['class'] ?? '', 'Waysdrop\\') && !str_starts_with($frame['class'] ?? '', 'Waysdrop\\Tests\\'));
            return $thing->getMessage() . print_r(get_object_vars($thing), true) . print_r(array_column($frames, 'args'), true);
        }
        ob_start();
        var_dump($thing);
        $dump = (string) ob_get_clean();
        return $dump . print_r($thing, true) . var_export($thing, true) . (string) json_encode($thing) . print_r((array) $thing, true);
    }

    // ------------------------------------------------------------- redirects

    public function testNoClientFollowsARedirect(): void
    {
        $other = StubServer::replies([StubServer::ok([])]);
        foreach ([301, 302, 303, 307, 308] as $status) {
            $server = StubServer::replies([['status' => $status, 'headers' => ['Location' => "{$other->baseUrl}/x?token=PRIVATE"], 'body' => '']]);
            $client = new Client(self::KEY, $server->baseUrl);
            $shop = new Client(self::PUBLIC_KEY, $server->baseUrl);
            $oauth = new OAuthClient(self::CLIENT_ID, 'https://app.example/cb', self::SECRET, $server->baseUrl);
            $calls = [
                static fn () => $client->getAccount(),
                static fn () => $client->createDeliveryRequest(['a' => 1]),
                static fn () => $shop->storefront->orders->create('s', [], 'shopper', 'key-1'),
                static fn () => $oauth->getDiscovery(),
                static fn () => $oauth->exchangeCode('code'),
                static fn () => $oauth->refreshToken('refresh'),
                static fn () => $oauth->revokeToken('token'),
                static fn () => $oauth->getUserInfo('access'),
            ];
            foreach ($calls as $i => $call) {
                $error = self::failure($call);
                self::assertTrue($error instanceof WaysdropException || $error instanceof OAuthException, "{$i}: " . $error::class);
                self::assertSame($status, $error->statusCode, (string) $i);
                self::assertStringContainsString("redirect (status {$status})", $error->getMessage());
                self::assertStringNotContainsString('PRIVATE', self::shown($error));
            }
            self::assertCount(count($calls), $server->requests());
        }
        self::assertSame([], $other->requests());
    }

    // -------------------------------------------------------------- printing

    public function testNoPrintedClientShowsItsKeyOrSecret(): void
    {
        $own = new HttpClient(['headers' => ['api-key' => self::KEY]]);
        $clients = [
            new Client(self::KEY),
            new Client(self::PUBLIC_KEY),
            new Client(self::KEY, http: $own),
            new OAuthClient(self::CLIENT_ID, 'https://app.example/cb', self::SECRET),
            new OAuthClient(self::CLIENT_ID, 'https://app.example/cb', http: new HttpClient(['auth' => ['id', self::SECRET]])),
        ];
        foreach ($clients as $client) {
            foreach ([$client, $client instanceof Client ? $client->storefront : $client] as $thing) {
                self::assertStringNotContainsString(self::HEX, self::shown($thing));
                self::assertStringNotContainsString(self::SECRET, self::shown($thing));
            }
            self::assertInstanceOf(\Throwable::class, self::failure(static fn () => serialize($client)));
        }
    }

    public function testTheKeyIsStillSentAndNoConstructorErrorShowsIt(): void
    {
        $server = StubServer::replies([StubServer::ok(['id' => 'a'])]);
        (new Client(self::KEY, $server->baseUrl))->getAccount();
        self::assertSame(self::KEY, $server->requests()[0]['headers']['api-key']);
        foreach (["\n", ' ', "\r\n", 'x'] as $extra) {
            $error = self::failure(static fn () => new Client(self::KEY . $extra));
            self::assertInstanceOf(\InvalidArgumentException::class, $error);
            self::assertStringNotContainsString(self::HEX, self::shown($error));
        }
        foreach (["private secret", "private\n", "private\tsecret"] as $secret) {
            $error = self::failure(static fn () => new OAuthClient(self::CLIENT_ID, 'https://app.example/cb', $secret));
            self::assertInstanceOf(\InvalidArgumentException::class, $error);
            self::assertStringNotContainsString('private', self::shown($error));
        }
    }

    // --------------------------------------------------- answers that aren't ours

    public function testAnAnswerThatIsNotJsonIsTheSdksErrorWithoutItsText(): void
    {
        $html = '<html>PRIVATE PAGE</html>';
        foreach ([[200, $html], [200, ''], [200, '"PRIVATE"'], [404, $html], [500, $html], [502, $html]] as [$status, $body]) {
            $server = StubServer::replies([['status' => $status, 'body' => $body]]);
            $client = new Client(self::KEY, $server->baseUrl);
            $oauth = new OAuthClient(self::CLIENT_ID, 'https://app.example/cb', self::SECRET, $server->baseUrl);
            foreach ([static fn () => $client->getAccount(), static fn () => $oauth->exchangeCode('code'), static fn () => $oauth->getUserInfo('access'), static fn () => $oauth->getDiscovery()] as $call) {
                $error = self::failure($call);
                self::assertTrue($error instanceof WaysdropException || $error instanceof OAuthException, $error::class);
                self::assertSame($status, $error->statusCode);
                self::assertSame("The answer (status {$status}) is not from the Waysdrop API.", $error->getMessage());
                self::assertStringNotContainsString('PRIVATE', self::shown($error));
            }
        }
    }

    public function testErrorsOfTheApiAndEmptyAnswersStayAsBefore(): void
    {
        $server = StubServer::replies([
            ['status' => 409, 'headers' => ['Retry-After' => '7'], 'body' => ['message' => 'Taken', 'details' => ['code' => 'X']]],
            ['status' => 204, 'body' => ''],
            ['status' => 400, 'body' => ['error' => 'invalid_grant', 'error_description' => 'The code is used']],
            ['status' => 503, 'body' => ['error' => 'temporarily_unavailable']],
            ['status' => 200, 'body' => ''],
            ['status' => 200, 'body' => ['access_token' => 'a']],
        ]);
        $client = new Client(self::KEY, $server->baseUrl);
        $taken = self::failure(static fn () => $client->getAccount());
        self::assertInstanceOf(WaysdropException::class, $taken);
        self::assertSame(['Taken', 409, 7], [$taken->getMessage(), $taken->statusCode, $taken->retryAfterSeconds]);
        self::assertNull($client->getAccount());

        $oauth = new OAuthClient(self::CLIENT_ID, 'https://app.example/cb', self::SECRET, $server->baseUrl);
        $used = self::failure(static fn () => $oauth->exchangeCode('code', 'verifier'));
        self::assertInstanceOf(OAuthException::class, $used);
        self::assertSame([400, 'invalid_grant', 'The code is used'], [$used->statusCode, $used->error, $used->getMessage()]);
        $busy = self::failure(static fn () => $oauth->refreshToken('refresh'));
        self::assertInstanceOf(OAuthException::class, $busy);
        self::assertSame([503, 'temporarily_unavailable'], [$busy->statusCode, $busy->error]);
        $oauth->revokeToken('token');
        self::assertSame(['access_token' => 'a'], $oauth->refreshToken('refresh'));
        $sent = json_decode($server->requests()[2]['body'], true);
        self::assertSame([self::SECRET, 'verifier'], [$sent['client_secret'], $sent['code_verifier']]);
    }

    // ------------------------------------------------------------ time limits

    public function testEveryCallHasATimeLimit(): void
    {
        $limits = [];
        $mock = new MockHandler(array_fill(0, 6, new Response(200, [], '{"a":1}')));
        $stack = HandlerStack::create($mock);
        $stack->push(static function (callable $next) use (&$limits): callable {
            return static function ($request, array $options) use ($next, &$limits) {
                $limits[] = $options['timeout'] ?? null;
                return $next($request, $options);
            };
        });
        // A client of your own with no limit gets ours; one with a limit keeps it.
        foreach ([[], ['timeout' => 5]] as $settings) {
            $http = new HttpClient(['handler' => $stack] + $settings);
            (new Client(self::KEY, http: $http))->getAccount();
            $oauth = new OAuthClient(self::CLIENT_ID, 'https://app.example/cb', http: $http);
            $oauth->getDiscovery();
            $oauth->getUserInfo('access');
        }
        self::assertSame([30, 30, 30, 5, 5, 5], $limits);
        foreach ([new Client(self::KEY), new OAuthClient(self::CLIENT_ID, 'https://app.example/cb')] as $client) {
            $hidden = (new \ReflectionProperty($client, 'http'))->getValue($client);
            self::assertSame(30, $hidden->value()->getConfig('timeout'));
        }
    }

    // ------------------------------------------------------------------ tokens

    public function testATokenWithASpaceOrLineBreakIsRefusedBeforeSending(): void
    {
        $server = StubServer::replies([StubServer::ok([])]);
        $shop = new Client(self::PUBLIC_KEY, $server->baseUrl);
        $oauth = new OAuthClient(self::CLIENT_ID, 'https://app.example/cb', self::SECRET, $server->baseUrl);
        foreach (["private token", "private\n", "private\r\nX-Other: 1", ' private', "private\x00", 'privaté'] as $token) {
            foreach ([
                static fn () => $shop->storefront->orders->create('s', [], $token, 'key-1'),
                static fn () => $oauth->getUserInfo($token),
            ] as $call) {
                $error = self::failure($call);
                self::assertInstanceOf(\InvalidArgumentException::class, $error);
                self::assertStringNotContainsString('privat', self::shown($error));
            }
        }
        self::assertInstanceOf(\InvalidArgumentException::class, self::failure(static fn () => $oauth->getUserInfo('')));
        self::assertSame([], $server->requests());
    }
}
