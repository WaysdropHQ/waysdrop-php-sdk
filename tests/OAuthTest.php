<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use PHPUnit\Framework\TestCase;
use Waysdrop\OAuth\Util;

final class OAuthTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $fixture;

    protected function setUp(): void
    {
        $raw = file_get_contents(__DIR__ . '/fixtures/oauth.json');
        $this->fixture = json_decode($raw ?: '[]', true, 512, JSON_THROW_ON_ERROR);
    }

    public function testValidateClientId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Util::validateClientId('bad');
    }

    public function testPkceVector(): void
    {
        $this->assertSame(
            $this->fixture['code_challenge'],
            Util::generateCodeChallenge($this->fixture['code_verifier'], 'S256')
        );
    }

    public function testBuildAuthorizeUrl(): void
    {
        $pkce = Util::generatePkcePair();
        $url = Util::buildAuthorizeUrl(
            $this->fixture['discovery']['authorization_endpoint'],
            $this->fixture['clientId'],
            $this->fixture['redirectUri'],
            'openid profile',
            'xyz',
            $pkce,
        );
        $this->assertStringContainsString('client_id=', $url);
        $this->assertStringContainsString('code_challenge=', $url);
    }
}
