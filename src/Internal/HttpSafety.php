<?php

declare(strict_types=1);

namespace Waysdrop\Internal;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * What the merchant and OAuth clients share to keep a key from leaking.
 *
 * @internal
 */
final class HttpSafety
{
    private const SECRET_HEADERS = ['api-key', 'authorization', 'proxy-authorization', 'cookie', 'x-shopper-token'];

    private function __construct()
    {
    }

    /**
     * An address the client can call: `http` or `https` with a host. Checked when the client is
     * made, so that a wrong one does not first show on a call. The message never repeats it,
     * as an address can hold a password.
     */
    public static function baseUrl(#[\SensitiveParameter] string $url, string $name): string
    {
        $parts = preg_match('~\Ahttps?://[^\s\x00-\x1f\x7f]+\z~i', $url) === 1 ? parse_url($url) : false;
        if ($parts === false || ($parts['host'] ?? '') === '') {
            throw new \InvalidArgumentException("{$name} must be a whole address, such as https://api.example.com");
        }
        return rtrim($url, '/');
    }

    /**
     * The request options that give a call a time limit, when the client has none of its own.
     * Guzzle 8 has no `getConfig`: the client can't be asked, so it gets ours.
     *
     * @return array{timeout?: int}
     */
    public static function timeLimit(object $http, int $seconds): array
    {
        $own = method_exists($http, 'getConfig') ? $http->getConfig('timeout') : null;
        return $own ? [] : ['timeout' => $seconds];
    }

    /**
     * What a network error of Guzzle is made of, with no key or token left in it. Give it to
     * `rebuild` in a second step: the trace of an exception made while the old one is still
     * an argument would carry the old one, and its key, along.
     *
     * @return array{class-string<ConnectException|RequestException>, string, RequestInterface, ?ResponseInterface, array<string, mixed>}
     */
    public static function parts(#[\SensitiveParameter] ConnectException|RequestException $error): array
    {
        $request = $error->getRequest();
        foreach (self::SECRET_HEADERS as $header) {
            $request = $request->withoutHeader($header);
        }
        $request = $request->withUri($request->getUri()->withUserInfo(''), true);
        // The shopper's sign-in routes carry a one-time code and who is signing in. An upload
        // carries photos, up to 63 MB of them: an error tracker must not keep those.
        if (
            str_contains($request->getUri()->getPath(), '/shoppers/')
            || str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'multipart/')
        ) {
            $request = $request->withBody(Utils::streamFor(''));
        }
        $context = $error->getHandlerContext();
        unset($context['request_header']);
        // Guzzle masks a password in its message, but keeps the name, and curl's own `url` keeps both.
        $clean = static fn (string $text): string => preg_replace('~//[^/\s@]*@~', '//', $text) ?? '';
        $context = array_map(static fn (mixed $value): mixed => is_string($value) ? $clean($value) : $value, $context);

        $base = $error instanceof ConnectException ? ConnectException::class : RequestException::class;
        // A subclass with a constructor of its own can't be made again: it becomes its Guzzle parent.
        $declared = (new \ReflectionClass($error))->getConstructor()?->getDeclaringClass()->getName() ?? '';
        $class = str_starts_with($declared, 'GuzzleHttp\\') ? $error::class : $base;
        $response = $error instanceof RequestException ? $error->getResponse() : null;

        return [$class, $clean($error->getMessage()), $request, $response, $context];
    }

    /**
     * The same kind of error, holding the clean request.
     *
     * @param class-string<ConnectException|RequestException> $class
     * @param array<string, mixed> $context
     */
    public static function rebuild(
        string $class,
        string $message,
        RequestInterface $request,
        ?ResponseInterface $response,
        array $context,
    ): ConnectException|RequestException {
        // Their constructors differ: only `RequestException` takes a response.
        if (is_a($class, ConnectException::class, true)) {
            return new $class($message, $request, null, $context);
        }
        return is_a($class, RequestException::class, true)
            ? new $class($message, $request, $response, null, $context)
            : new RequestException($message, $request, $response, null, $context);
    }
}
