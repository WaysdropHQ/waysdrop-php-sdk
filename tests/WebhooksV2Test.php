<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waysdrop\Webhooks;
use Waysdrop\WebhookSignatureException;

final class WebhooksV2Test extends TestCase
{
    private const T = 1764064800;
    private const BODY = '{"id":"evt_1","type":"ping"}';
    private const S1 = 'whsec_test_secret_1';
    private const S2 = 'whsec_test_secret_2';
    private const SIG1 = '2d8c9de56f2119e98f2d7a387ed72076c1ac7cc613657e59acbcd83540bc523f';

    /** @return array<string, mixed> */
    private static function fixture(string $name): array
    {
        return json_decode(
            (string) file_get_contents(__DIR__ . '/fixtures/' . $name),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    private static function at(int|float $sec): callable
    {
        return static fn (): int|float => $sec;
    }

    /** Independent signer (the server's algorithm), for generated cases. */
    private static function sign(array $secrets, int|string $t, string $body): string
    {
        $parts = ["t=$t"];
        foreach ($secrets as $s) {
            $parts[] = 'v1=' . hash_hmac('sha256', "$t.$body", $s);
        }
        return implode(',', $parts);
    }

    /** Runs fn and returns the reason it threw, or "OK". */
    private static function outcome(callable $fn): string
    {
        try {
            $fn();
        } catch (WebhookSignatureException $e) {
            return $e->reason;
        }
        return 'OK';
    }

    private static function verify(string $body, ?string $header, string|array|null $secrets, int $t = self::T, int $tolerance = 300): string
    {
        return self::outcome(static fn () => Webhooks::verifyWebhookV2($body, $header, $secrets, $tolerance, self::at($t)));
    }

    // 0. the spec's constants
    public function testReasonsMatchTheSpecsSixCodes(): void
    {
        $spec = self::fixture('webhook-v2-signature.json');
        $reasons = WebhookSignatureException::REASONS;
        $codes = $spec['errorCodes'];
        sort($reasons);
        sort($codes);
        $this->assertSame($codes, $reasons);
        $this->assertSame($spec['defaultToleranceSec'], Webhooks::V2_DEFAULT_TOLERANCE_SECONDS);
    }

    // 1. every signing vector verifies, and our signer reproduces the header
    public function testSpecSigningVectors(): void
    {
        $spec = self::fixture('webhook-v2-signature.json');
        $this->assertNotEmpty($spec['signing']);
        foreach ($spec['signing'] as $v) {
            Webhooks::verifyWebhookV2($v['rawBody'], $v['header'], $v['secrets'], 300, self::at($v['timestamp']));
            $this->assertSame($v['header'], self::sign($v['secrets'], $v['timestamp'], $v['rawBody']), $v['name']);
        }
    }

    // 2. every verification vector gives `expected`, through construct
    public function testSpecVerificationVectors(): void
    {
        $spec = self::fixture('webhook-v2-signature.json');
        $this->assertNotEmpty($spec['verification']);
        foreach ($spec['verification'] as $v) {
            $got = self::outcome(static fn () => Webhooks::constructWebhookEventV2(
                $v['rawBody'],
                $v['header'],
                $v['secrets'],
                $v['toleranceSec'],
                self::at($v['now']),
            ));
            $this->assertSame($v['expected'], $got, $v['name']);
        }
    }

    // 3. server-signer vectors, each secret alone
    public function testServerSignerVectors(): void
    {
        $server = self::fixture('webhook-v2-server-vectors.json');
        $this->assertNotEmpty($server['vectors']);
        foreach ($server['vectors'] as $v) {
            $this->assertSame($v['rawBody'], hex2bin($v['rawBodyHex']), $v['name']);
            Webhooks::verifyWebhookV2($v['rawBody'], $v['header'], $v['secrets'], 300, self::at($v['timestamp']));
            foreach ($v['secrets'] as $s) {
                Webhooks::verifyWebhookV2($v['rawBody'], $v['header'], $s, 300, self::at($v['timestamp']));
            }
        }
    }

    // 4. tampering and a wrong secret
    public function testTamperedBodyIsSignatureMismatch(): void
    {
        $header = 't=' . self::T . ',v1=' . self::SIG1;
        $this->assertSame('SIGNATURE_MISMATCH', self::verify(self::BODY . ' ', $header, self::S1));
        $flipped = self::BODY;
        $flipped[5] = chr(ord($flipped[5]) ^ 1);
        $this->assertSame('SIGNATURE_MISMATCH', self::verify($flipped, $header, self::S1));
    }

    public function testWrongSecretIsSignatureMismatch(): void
    {
        $this->assertSame('SIGNATURE_MISMATCH', self::verify(self::BODY, 't=' . self::T . ',v1=' . self::SIG1, ['whsec_wrong']));
    }

    // 5. tolerance
    public function testToleranceBoundaryIsInclusiveBothWays(): void
    {
        $header = 't=' . self::T . ',v1=' . self::SIG1;
        $this->assertSame('OK', self::verify(self::BODY, $header, self::S1, self::T + 300));
        $this->assertSame('OK', self::verify(self::BODY, $header, self::S1, self::T - 300));
        $this->assertSame('TIMESTAMP_OUT_OF_TOLERANCE', self::verify(self::BODY, $header, self::S1, self::T + 301));
        $this->assertSame('TIMESTAMP_OUT_OF_TOLERANCE', self::verify(self::BODY, $header, self::S1, self::T - 301));
        $this->assertSame('TIMESTAMP_OUT_OF_TOLERANCE', self::verify(self::BODY, $header, self::S1, self::T + 11, 10));
        // Default clock: a header from 2025 is long expired.
        $this->assertSame('TIMESTAMP_OUT_OF_TOLERANCE', self::outcome(static fn () => Webhooks::verifyWebhookV2(self::BODY, $header, self::S1)));
        // A current header with the default clock verifies.
        Webhooks::verifyWebhookV2(self::BODY, self::sign([self::S1], time(), self::BODY), self::S1);
        $this->addToAssertionCount(1);
    }

    // 9. the MAC covers t as sent
    public function testLeadingZeroIsNotTheSameT(): void
    {
        $this->assertSame('SIGNATURE_MISMATCH', self::verify(self::BODY, 't=0' . self::T . ',v1=' . self::SIG1, self::S1));
        $this->assertSame('OK', self::verify(self::BODY, self::sign([self::S1], '0' . self::T, self::BODY), self::S1));
    }

    // 6. rotation
    public function testRotation(): void
    {
        $header = self::sign([self::S1, self::S2], self::T, self::BODY);
        foreach ([[self::S1], [self::S2], [self::S1, self::S2], [self::S2, self::S1], ['whsec_x', self::S2]] as $secrets) {
            $this->assertSame('OK', self::verify(self::BODY, $header, $secrets));
        }
        // Header from before the rotation, receiver already holds both secrets.
        $this->assertSame('OK', self::verify(self::BODY, self::sign([self::S1], self::T, self::BODY), [self::S2, self::S1]));
        $this->assertSame('SIGNATURE_MISMATCH', self::verify(self::BODY, $header, ['whsec_x', 'whsec_y']));
    }

    /** @return iterable<string, array{string}> */
    public static function malformedHeaders(): iterable
    {
        $t = (string) self::T;
        $sig = self::SIG1;
        $cases = [
            'garbage',
            't=',
            "v1=$sig",
            "t=$t",
            "t=$t,",
            ",t=$t,v1=$sig",
            "t=$t,=x,v1=$sig",
            "t=$t,v1",
            "t=-1,v1=$sig",
            "t=1.5,v1=$sig",
            "t=0x10,v1=$sig",
            "t=1234567890123,v1=$sig",
            "t=$t,t=$t,v1=$sig",
            "t= $t,v1=$sig",
            "t=$t, v1=$sig",
            "t=$t,v1=" . substr($sig, 1),
            "t=$t,v1={$sig}0",
            "t=$t,v1=" . strtoupper($sig),
            "t=$t,v1=" . str_repeat('z', 64),
            "t=$t,v1=$sig," . str_repeat('x', 1024),
            // The review's additions: a trailing newline is not part of the digits or hex.
            "t=$t\n,v1=$sig",
            "t=$t,v1=$sig\n",
            "t=$t,v1=$sig,x=\u{e9}",
            // Over 1024 bytes but fewer than 1024 characters: bytes count.
            "t=$t,v1=$sig,x=" . str_repeat("\u{e9}", 600),
        ];
        foreach ($cases as $i => $h) {
            yield "#$i " . substr(addcslashes($h, "\0..\37\177..\377"), 0, 40) => [$h];
        }
    }

    // 7. malformed headers
    #[DataProvider('malformedHeaders')]
    public function testMalformedHeaders(string $header): void
    {
        $this->assertSame('MALFORMED_HEADER', self::verify(self::BODY, $header, self::S1));
    }

    // 8. skipping, and at most 8 v1
    public function testUnknownSchemesAndBadV1AreSkippedAndAtMost8AreCompared(): void
    {
        $t = self::T;
        $zeros = str_repeat('0', 64);
        $this->assertSame('OK', self::verify(self::BODY, "v2=ab,t=$t,x=y,v1=$zeros,v1=" . self::SIG1, self::S1));
        $decoys = array_fill(0, 8, "v1=$zeros");
        $this->assertSame('SIGNATURE_MISMATCH', self::verify(self::BODY, implode(',', ["t=$t", ...$decoys, 'v1=' . self::SIG1]), self::S1));
        $this->assertSame('OK', self::verify(self::BODY, implode(',', ["t=$t", ...array_slice($decoys, 1), 'v1=' . self::SIG1]), self::S1));
    }

    // 10. order of checks
    public function testCheckOrder(): void
    {
        $this->assertSame('MISSING_HEADER', self::verify(self::BODY, null, []));
        $this->assertSame('MISSING_HEADER', self::verify(self::BODY, null, self::S1));
        $this->assertSame('MISSING_HEADER', self::verify(self::BODY, '', self::S1));
        $this->assertSame('NO_SECRETS', self::verify(self::BODY, 'garbage', []));
        $this->assertSame('TIMESTAMP_OUT_OF_TOLERANCE', self::verify(self::BODY, 't=1,v1=' . str_repeat('0', 64), self::S1));
    }

    // 11. secrets and options
    public function testNoUsableSecretIsNoSecrets(): void
    {
        foreach ([null, '', [''], [], [null]] as $none) {
            $this->assertSame('NO_SECRETS', self::verify(self::BODY, 't=' . self::T . ',v1=' . self::SIG1, $none));
        }
    }

    public function testBadOptionsAreInvalidArgumentNotAPass(): void
    {
        $header = 't=' . self::T . ',v1=' . self::SIG1;
        $cases = [
            [-1, self::at(self::T)],
            [300, self::at(NAN)],
            [300, self::at(INF)],
            [300, static fn (): string => '1764064800'],
        ];
        foreach ($cases as [$tolerance, $now]) {
            try {
                Webhooks::verifyWebhookV2(self::BODY, $header, self::S1, $tolerance, $now);
                $this->fail('expected InvalidArgumentException');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // 12. errors never leak
    public function testErrorsNeverCarryTheSecretTheHeaderOrTheBody(): void
    {
        $secret = 'whsec_do_not_leak_me';
        try {
            Webhooks::verifyWebhookV2('secret body text', 't=' . self::T . ',v1=' . self::SIG1, $secret, 300, self::at(self::T));
            $this->fail('should throw');
        } catch (WebhookSignatureException $e) {
            $text = $e->getMessage() . $e->getTraceAsString() . $e::class . (string) $e->getCode();
            foreach ([$secret, self::SIG1, 'secret body text'] as $leak) {
                $this->assertStringNotContainsString($leak, $text);
            }
            $this->assertSame('SIGNATURE_MISMATCH', $e->reason);
            $this->assertTrue(WebhookSignatureException::is($e));
            $this->assertTrue(WebhookSignatureException::is($e, 'SIGNATURE_MISMATCH'));
            $this->assertFalse(WebhookSignatureException::is($e, 'NO_SECRETS'));
            $this->assertFalse(WebhookSignatureException::is(new \RuntimeException('x')));
        }
    }

    // 13. construct
    public function testConstructReturnsTheParsedEvent(): void
    {
        $spec = self::fixture('webhook-v2-signature.json');
        $ping = null;
        foreach ($spec['signing'] as $v) {
            if ($v['name'] === 'ping-fixture-body') {
                $ping = $v;
            }
        }
        $this->assertNotNull($ping);
        $event = Webhooks::constructWebhookEventV2($ping['rawBody'], $ping['header'], $ping['secrets'], 300, self::at($ping['timestamp']));
        $this->assertSame('ping', $event['type']);
        $this->assertSame('ping', $event['data']['object']['object']);
        $this->assertSame(24, $event['sequence']);
    }

    /** @return iterable<string, array{string}> */
    public static function notJsonBodies(): iterable
    {
        foreach (['not json', '', '{', '{"id":"e"} x', "\u{FEFF}{}", "\xEF\xBB\xBF{}", 'NaN', '[NaN]', '[Infinity]', '{"a":-Infinity}', "{\"a\":\"\xFF\"}", '5', '"x"', 'null'] as $i => $b) {
            yield "#$i " . addcslashes($b, "\0..\37\177..\377") => [$b];
        }
    }

    #[DataProvider('notJsonBodies')]
    public function testConstructSignedButNotJsonIsInvalidJson(string $body): void
    {
        $got = self::outcome(static fn () => Webhooks::constructWebhookEventV2($body, self::sign([self::S1], self::T, $body), self::S1, 300, self::at(self::T)));
        $this->assertSame('INVALID_JSON', $got);
    }

    public function testConstructVerifiesBeforeParsing(): void
    {
        $got = self::outcome(static fn () => Webhooks::constructWebhookEventV2('not json', 't=' . self::T . ',v1=' . self::SIG1, self::S1, 300, self::at(self::T)));
        $this->assertSame('SIGNATURE_MISMATCH', $got);
    }

    // 14. seeded random loop
    public function testPropertyRandomBodiesSecretsAndTimes(): void
    {
        mt_srand(0x5EED);
        $bytes = static function (int $n): string {
            $s = '';
            for ($i = 0; $i < $n; $i++) {
                $s .= chr(mt_rand(0, 255));
            }
            return $s;
        };
        for ($i = 0; $i < 300; $i++) {
            $body = $bytes(mt_rand(0, 511));
            $secrets = [];
            for ($k = 1 + mt_rand(0, 2); $k > 0; $k--) {
                $secrets[] = 'whsec_' . bin2hex($bytes(32));
            }
            $t = mt_rand(0, 2 ** 31 - 1);
            $header = self::sign($secrets, $t, $body);
            $skew = mt_rand(0, 600) - 300;
            $this->assertSame('OK', self::verify($body, $header, $secrets[mt_rand(0, count($secrets) - 1)], $t + $skew));

            if ($body !== '') {
                $tampered = $body;
                $pos = mt_rand(0, strlen($body) - 1);
                $tampered[$pos] = chr(ord($tampered[$pos]) ^ (1 << mt_rand(0, 7)));
                $this->assertSame('SIGNATURE_MISMATCH', self::verify($tampered, $header, $secrets, $t));
            }
            $this->assertSame('SIGNATURE_MISMATCH', self::verify($body . $bytes(1), $header, $secrets, $t));
            $this->assertSame('SIGNATURE_MISMATCH', self::verify($body, $header, $secrets[0] . 'x', $t));
            $this->assertSame('SIGNATURE_MISMATCH', self::verify($body, str_replace("t=$t", 't=' . ($t + 1), $header), $secrets, $t));
        }
    }

    // legacy verifier unchanged
    public function testLegacyVerifySignatureIsUnchanged(): void
    {
        $key = 'wsp_staging_' . str_repeat('a', 64);
        $sig = hash_hmac('sha256', self::BODY, $key);
        $this->assertTrue(Webhooks::verifySignature(self::BODY, $sig, $key));
        $this->assertFalse(Webhooks::verifySignature(self::BODY, 't=' . self::T . ",v1=$sig", $key));
    }

    public function testDeliveryMethodComesThroughKnownNullOrUnknown(): void
    {
        foreach (['store', null, 'drone'] as $method) {
            $body = json_encode([
                'id' => 'evt_m',
                'type' => 'delivery.collected',
                'data' => ['object' => ['object' => 'delivery', 'id' => 'd1', 'method' => $method]],
            ], JSON_THROW_ON_ERROR);
            $event = Webhooks::constructWebhookEventV2($body, self::sign([self::S1], self::T, $body), self::S1, 300, self::at(self::T));
            $this->assertSame($method, $event['data']['object']['method']);
        }
    }
}
