<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waysdrop\Courier\CourierWebhooks;
use Waysdrop\Tests\Support\Schema;
use Waysdrop\WebhookSignatureException;

/** `constructCourierEvent` against the fixtures of the API contract. */
final class CourierWebhooksTest extends TestCase
{
    private const CONTRACT = __DIR__ . '/../contract/courier';
    private const SECRET = 'whsec_courier_test';
    private const NOW = 1764064800;

    private static function read(string $file): string
    {
        return (string) file_get_contents(self::CONTRACT . "/{$file}");
    }

    /** @return array<string, mixed> */
    private static function json(string $file): array
    {
        return json_decode(self::read($file), true, 32, JSON_THROW_ON_ERROR);
    }

    private static function sign(string $body, string $secret = self::SECRET, int $at = self::NOW): string
    {
        return "t={$at},v1=" . hash_hmac('sha256', "{$at}.{$body}", $secret);
    }

    /** @param string|list<string> $secrets */
    private static function construct(string $body, ?string $header = null, string|array $secrets = self::SECRET, int $later = 0): array
    {
        return CourierWebhooks::constructCourierEvent($body, $header ?? self::sign($body), $secrets, now: static fn (): int => self::NOW + $later);
    }

    private static function reason(callable $call): string
    {
        try {
            $call();
        } catch (WebhookSignatureException $e) {
            return $e->reason;
        }
        return 'OK';
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function signatureCases(): iterable
    {
        foreach (self::json('fixtures/webhooks/v2/signature.json')['verification'] as $case) {
            yield $case['name'] => [$case];
        }
    }

    /** @param array<string, mixed> $case */
    #[DataProvider('signatureCases')]
    public function testSignatureCase(array $case): void
    {
        self::assertSame($case['expected'], self::reason(static fn () => CourierWebhooks::constructCourierEvent(
            $case['rawBody'],
            $case['header'],
            $case['secrets'],
            $case['toleranceSec'],
            static fn (): int => $case['now'],
        )));
    }

    public function testEveryFixtureComesThroughTypedAndFitsItsSchema(): void
    {
        foreach (CourierWebhooks::EVENT_TYPES as $type) {
            $body = self::read("fixtures/webhooks/v2/{$type}.json");
            $event = self::construct($body);
            self::assertSame(json_decode($body, true), $event);
            self::assertSame($type, $event['type']);
            $schema = self::json("schemas/webhooks/v2/{$type}.v1.json");
            self::assertSame([], (new Schema($schema, self::CONTRACT . '/schemas/webhooks/v2'))->problems($event, $schema), $type);
        }
    }

    public function testOneChangedByteIsRefused(): void
    {
        $body = self::read('fixtures/webhooks/v2/job.assigned.json');
        $changed = substr_replace($body, ' ', -1, 1);
        self::assertNotSame($body, $changed);
        self::assertSame('SIGNATURE_MISMATCH', self::reason(static fn () => self::construct($changed, self::sign($body))));
    }

    public function testEitherOfTwoSecretsWorksWhileOneIsReplaced(): void
    {
        foreach (['whsec_old', 'whsec_new'] as $signedWith) {
            $event = self::construct('{"type":"job.cancelled"}', self::sign('{"type":"job.cancelled"}', $signedWith), ['whsec_new', 'whsec_old']);
            self::assertSame('job.cancelled', $event['type']);
        }
    }

    public function testAMessageCanBe300SecondsOldButNot301(): void
    {
        foreach ([300 => 'OK', -300 => 'OK', 301 => 'TIMESTAMP_OUT_OF_TOLERANCE', -301 => 'TIMESTAMP_OUT_OF_TOLERANCE'] as $later => $expected) {
            self::assertSame($expected, self::reason(static fn () => self::construct('{}', later: $later)), (string) $later);
        }
    }

    public function testTheContractsPingIsOneOfTheTypes(): void
    {
        $event = self::construct(self::read('fixtures/webhooks/v2/ping.json'));
        self::assertContains('ping', CourierWebhooks::EVENT_TYPES);
        self::assertSame('ping', $event['type']);
        self::assertTrue($event['livemode']);
        self::assertSame('ping', $event['data']['object']['object']);
    }

    public function testATypeThisVersionDoesNotKnowStillComesThrough(): void
    {
        $event = self::construct('{"type":"job.something_new","data":{"object":{"x":1}}}');
        self::assertSame('job.something_new', $event['type']);
        self::assertNotContains($event['type'], CourierWebhooks::EVENT_TYPES);
    }

    public function testParsedJsonIsRefusedWithHowToFixIt(): void
    {
        foreach ([['type' => 'job.assigned'], new \stdClass(), null] as $parsed) {
            try {
                CourierWebhooks::constructCourierEvent($parsed, self::sign('{}'), self::SECRET);
                self::fail('it was taken');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('php://input', $e->getMessage());
                self::assertStringContainsString('getContent()', $e->getMessage());
            }
        }
    }
}
