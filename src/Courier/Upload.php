<?php

declare(strict_types=1);

namespace Waysdrop\Courier;

use GuzzleHttp\Psr7\MultipartStream;
use Psr\Http\Message\StreamInterface;

/**
 * The form of an upload, made once so that every try sends the same bytes.
 *
 * @internal
 */
final class Upload
{
    private const MAX_BYTES = 9 * 1024 * 1024;
    private const CHUNK_BYTES = 65536;
    private const NOT_A_FILE = "file must be the image's bytes, an open stream (fopen), a PSR-7 stream, or new \\SplFileInfo(\$path)";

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
            'contents' => self::bytes($operation, $body['file'] ?? null),
            'headers' => ['Content-Type' => 'application/octet-stream'],
        ];
        $form = new MultipartStream($parts);
        return ['body' => (string) $form, 'contentType' => 'multipart/form-data; boundary=' . $form->getBoundary()];
    }

    /** The whole file, never more than 9 MB of it: an endless stream can't fill the memory. O(bytes). */
    private static function bytes(string $operation, #[\SensitiveParameter] mixed $file): string
    {
        if ($file instanceof \SplFileInfo) {
            $path = $file->getPathname();
            $handle = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;
            if ($handle === false) {
                // Not the path: it can name a person.
                throw new \InvalidArgumentException('There is no file to read at the path of your SplFileInfo.');
            }
            try {
                return self::bytes($operation, $handle);
            } finally {
                fclose($handle);
            }
        }
        if ($file instanceof StreamInterface) {
            $data = '';
            do {
                $chunk = $file->read(self::CHUNK_BYTES);
                $data .= $chunk;
            } while ($chunk !== '' && strlen($data) <= self::MAX_BYTES);
            if (strlen($data) <= self::MAX_BYTES && !$file->eof()) {
                throw new \InvalidArgumentException('The file stream stopped giving bytes before its end.');
            }
        } elseif (is_resource($file) && get_resource_type($file) === 'stream') {
            $data = stream_get_contents($file, self::MAX_BYTES + 1);
            if ($data === false || stream_get_meta_data($file)['timed_out']) {
                throw new \InvalidArgumentException('The file stream could not be read to its end.');
            }
        } elseif (is_string($file)) {
            // Every JPG, PNG, WebP and AVIF has a zero byte or is not UTF-8. A short text is a
            // path or a name passed by mistake, such as $_FILES['photo']['tmp_name'].
            if (strlen($file) <= 4096 && !str_contains($file, "\0") && preg_match('//u', $file) === 1) {
                throw new \InvalidArgumentException('file is a text, not the bytes of an image. For a file on your computer pass new \SplFileInfo($path).');
            }
            $data = $file;
        } else {
            throw new \InvalidArgumentException(self::NOT_A_FILE);
        }
        if (strlen($data) > self::MAX_BYTES) {
            throw new CourierError('UPLOAD_TOO_LARGE', 'The file is over 9 MB. It was not sent.', 'Make it smaller and send it again.', $operation);
        }
        return $data;
    }
}
