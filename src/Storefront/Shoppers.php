<?php

declare(strict_types=1);

namespace Waysdrop\Storefront;

use Closure;

/**
 * Sign a shopper in with a one-time code, and out again. Keep the shopper token on your server
 * and pass it per call (sent as `X-Shopper-Token`, never in the URL). It ends 30 minutes after
 * its last use, at the latest 2 hours after sign-in. It never changes.
 *
 * @phpstan-import-type StorefrontPageParams from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontLoginCodeRequest from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontLoginCodeSent from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontVerifyRequest from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontShopperSession from \Waysdrop\Types\StorefrontTypes
 * @phpstan-import-type StorefrontShopper from \Waysdrop\Types\StorefrontTypes
 */
final class Shoppers
{
    /** @param Closure(string, string, string, array<string, mixed>, array<string, string>): mixed $send */
    public function __construct(private readonly Closure $send)
    {
    }

    /**
     * `POST .../shoppers/login-code`: send a 6-digit code to a `phone` (with its country code) or
     * an `email`: exactly one. On staging the code is always `000000`. A phone of a country
     * Waysdrop doesn't text is 422 `PHONE_COUNTRY_UNAVAILABLE`: offer the email sign-in.
     *
     * @param StorefrontLoginCodeRequest $body
     * @return StorefrontLoginCodeSent
     */
    public function sendCode(string $storeId, array $body): array
    {
        /** @var StorefrontLoginCodeSent */
        return ($this->send)('POST', Request::storePath($storeId, '/shoppers/login-code'), '', $body, []);
    }

    /**
     * `POST .../shoppers/verify`: the same contact, the `loginId` and the code. Returns the shopper
     * token, when it ends if unused (`expiresAt`) and when it ends however much it is used
     * (`sessionEndsAt`).
     *
     * @param StorefrontVerifyRequest $body
     * @return StorefrontShopperSession
     */
    public function verify(string $storeId, #[\SensitiveParameter] array $body): array
    {
        /** @var StorefrontShopperSession */
        return ($this->send)('POST', Request::storePath($storeId, '/shoppers/verify'), '', $body, []);
    }

    /**
     * `GET .../shoppers/me`: the shopper and their orders, and when the token now ends
     * (`expiresAt`, `sessionEndsAt`). Works while the store cannot trade.
     *
     * @param StorefrontPageParams $page
     * @return StorefrontShopper
     * @throws \InvalidArgumentException when `$shopperToken` is empty (nothing is sent)
     */
    public function me(string $storeId, #[\SensitiveParameter] string $shopperToken, array $page = []): array
    {
        $headers = Request::shopperHeaders($shopperToken, true);
        $query = Request::query(Request::pagePairs($page));
        /** @var StorefrontShopper */
        return ($this->send)('GET', Request::storePath($storeId, '/shoppers/me'), $query, [], $headers);
    }

    /**
     * `POST .../shoppers/sign-out`: end this shopper token at once, when the shopper signs out of
     * your site. Their other sign-ins stay. 401 `SHOPPER_TOKEN_INVALID` means it had ended
     * already: treat it as signed out. After any other failure (such as 503 `SERVICE_BUSY`) the
     * token may still work: send the sign-out again. Works while the store cannot trade.
     *
     * @return array{signedOut: true}
     * @throws \InvalidArgumentException when `$shopperToken` is empty (nothing is sent)
     */
    public function signOut(string $storeId, #[\SensitiveParameter] string $shopperToken): array
    {
        $headers = Request::shopperHeaders($shopperToken, true);
        /** @var array{signedOut: true} */
        return ($this->send)('POST', Request::storePath($storeId, '/shoppers/sign-out'), '', [], $headers);
    }
}
