<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use PHPUnit\Framework\TestCase;
use Waysdrop\Util;
use Waysdrop\Webhooks;
use Waysdrop\WaysdropException;

final class ClientTest extends TestCase
{
    /** @var array{apiKey: string, rawBody: string, signature: string} */
    private array $fixture;

    protected function setUp(): void
    {
        $path = dirname(__DIR__, 2) . '/waysdrop-api-spec/fixtures/signature.json';
        $this->fixture = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testValidateApiKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Util::validateApiKey('bad');
    }

    public function testValidApiKey(): void
    {
        $this->expectNotToPerformAssertions();
        Util::validateApiKey($this->fixture['apiKey']);
    }

    public function testInferBaseUrl(): void
    {
        $this->assertSame('https://staging-api.waysdrop.com', Util::inferBaseUrl($this->fixture['apiKey']));
    }

    public function testVerifySignature(): void
    {
        $this->assertTrue(Webhooks::verifySignature(
            $this->fixture['rawBody'],
            $this->fixture['signature'],
            $this->fixture['apiKey'],
        ));
        $this->assertFalse(Webhooks::verifySignature(
            $this->fixture['rawBody'],
            'bad',
            $this->fixture['apiKey'],
        ));
    }

    public function testParseWebhook(): void
    {
        $parsed = Webhooks::parseWebhook($this->fixture['rawBody']);
        $this->assertSame('p2p.delivery.created', $parsed['event']);
        $this->assertSame('P2P-TEST-001', $parsed['data']['trackingId']);
    }

    public function testWaysdropException(): void
    {
        $err = new WaysdropException('quota', 429, null, ['limit' => 1000]);
        $this->assertSame(429, $err->statusCode);
        $this->assertSame(['limit' => 1000], $err->quota);
    }
}
