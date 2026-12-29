<?php

declare(strict_types=1);

namespace Waysdrop\Courier;

use GuzzleHttp\Psr7\MultipartStream;
use Waysdrop\Internal\ImageFile;

/**
 * The form of an upload, made once so that every try sends the same bytes.
 *
 * @internal
 */
final class Upload
{
    private function __construct()
    {
    }

    /**
     * The fields first, the file last and always named `image`: its own name can say something
     * about a person.
     *
     * @param array<string, mixed> $body
     * @return array{body: string, contentType: string}
     */
    public static function form(string $operation, #[\SensitiveParameter] array $body): array
    {
        $parts = [];
        foreach ($body as $name => $value) {
            if ($name === 'file' || $value === null) {
                continue;
            }
            if (!is_scalar($value)) {
                throw new \InvalidArgumentException("{$name} must be a text or a number");
            }
            $parts[] = ['name' => (string) $name, 'contents' => is_bool($value) ? var_export($value, true) : (string) $value];
        }
        $parts[] = [
            'name' => 'file',
            'filename' => 'image',
            'contents' => ImageFile::bytes(
                static fn (): CourierError => new CourierError('UPLOAD_TOO_LARGE', 'The file is over 9 MB. It was not sent.', 'Make it smaller and send it again.', $operation),
                $body['file'] ?? null,
            ),
            'headers' => ['Content-Type' => 'application/octet-stream'],
        ];
        $form = new MultipartStream($parts);
        return ['body' => (string) $form, 'contentType' => 'multipart/form-data; boundary=' . $form->getBoundary()];
    }
}
