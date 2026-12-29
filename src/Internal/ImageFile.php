<?php

declare(strict_types=1);

namespace Waysdrop\Internal;

use GuzzleHttp\Psr7\MultipartStream;
use Psr\Http\Message\StreamInterface;

/**
 * Reading images from the caller, for every call that uploads one, and the photo upload's form.
 *
 * @internal
 */
final class ImageFile
{
    private const MAX_BYTES = 9 * 1024 * 1024;
    private const CHUNK_BYTES = 65536;
    private const NOT_A_FILE = "file must be the image's bytes, an open stream (fopen), a PSR-7 stream, or new \\SplFileInfo(\$path)";

    private const MAX_IMAGES = 7;
    /** The server reads no further than this for the file's own type. */
    private const HEADER_BYTES = 4096;
    private const AVIF = ['avif', 'avis'];
    private const HEIC = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'mif1', 'msf1'];

    private function __construct()
    {
    }

    /**
     * The form of a photo upload, checked against what the API takes. An
     * `\InvalidArgumentException` means nothing was sent. The files go without their names,
     * which can say something about a person. O(bytes).
     *
     * @param array<mixed> $files
     * @return array{body: string, contentType: string}
     */
    public static function form(#[\SensitiveParameter] array $files): array
    {
        if (!array_is_list($files) || $files === [] || count($files) > self::MAX_IMAGES) {
            throw new \InvalidArgumentException('files must be a list of 1 to ' . self::MAX_IMAGES . ' images. Nothing was sent.');
        }
        $parts = [];
        foreach ($files as $index => $file) {
            $number = $index + 1;
            $refused = static fn (string $why): \InvalidArgumentException => new \InvalidArgumentException("Image {$number} {$why} Nothing was sent.");
            $data = self::bytes(static fn (): \InvalidArgumentException => $refused('is over 9 MB. Make it smaller.'), $file);
            $kind = self::kind(substr($data, 0, self::HEADER_BYTES));
            if ($kind === 'heic') {
                throw $refused('is a HEIC photo (the iPhone format). Turn it into a JPG or PNG.');
            }
            if ($kind === 'other') {
                throw $refused('is not a JPG, PNG, WebP, GIF or AVIF image.');
            }
            $parts[] = [
                'name' => 'files',
                'filename' => 'image',
                'contents' => $data,
                'headers' => ['Content-Type' => 'application/octet-stream'],
            ];
        }
        $form = new MultipartStream($parts);
        return ['body' => (string) $form, 'contentType' => 'multipart/form-data; boundary=' . $form->getBoundary()];
    }

    /**
     * The whole file, never more than 9 MB of it: an endless stream can't fill the memory. O(bytes).
     *
     * @param \Closure(): \Throwable $tooLarge the error for a file over 9 MB
     */
    public static function bytes(\Closure $tooLarge, #[\SensitiveParameter] mixed $file): string
    {
        if ($file instanceof \SplFileInfo) {
            $path = $file->getPathname();
            $handle = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;
            if ($handle === false) {
                // Not the path: it can name a person.
                throw new \InvalidArgumentException('There is no file to read at the path of your SplFileInfo.');
            }
            try {
                return self::bytes($tooLarge, $handle);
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
            // Every JPG, PNG, WebP and AVIF has a zero byte or is not UTF-8, and so does a real
            // GIF. A short text is a path or a name passed by mistake, such as
            // $_FILES['photo']['tmp_name'].
            if (strlen($file) <= 4096 && !str_contains($file, "\0") && preg_match('//u', $file) === 1) {
                throw new \InvalidArgumentException('file is a text, not the bytes of an image. For a file on your computer pass new \SplFileInfo($path).');
            }
            $data = $file;
        } else {
            throw new \InvalidArgumentException(self::NOT_A_FILE);
        }
        if (strlen($data) > self::MAX_BYTES) {
            throw $tooLarge();
        }
        return $data;
    }

    /**
     * What the first bytes say the file is, by the server's own rules; its name and stated type
     * are never looked at. O(1): `$header` is at most 4 KiB.
     *
     * @return 'accepted'|'heic'|'other'
     */
    private static function kind(string $header): string
    {
        // JPG, PNG, GIF.
        foreach (["\xFF\xD8\xFF", "\x89PNG\r\n\x1A\n", 'GIF87a', 'GIF89a'] as $start) {
            if (str_starts_with($header, $start)) {
                return 'accepted';
            }
        }
        if (substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'WEBP') {
            return 'accepted';
        }
        if (strlen($header) < 16 || substr($header, 4, 4) !== 'ftyp') {
            return 'other';
        }

        // AVIF and HEIC share one container. It names its brand at 8, and the ones it is
        // compatible with from 16 to the end of the first box.
        $brand = substr($header, 8, 4);
        if (in_array($brand, self::AVIF, true)) {
            return 'accepted';
        }
        if (!in_array($brand, self::HEIC, true)) {
            return 'other';
        }
        if ($brand === 'mif1' || $brand === 'msf1') {
            $size = ((array) unpack('N', $header))[1];
            $end = min(strlen($header), max($size, 16));
            for ($at = 16; $at + 4 <= $end; $at += 4) {
                if (in_array(substr($header, $at, 4), self::AVIF, true)) {
                    return 'accepted';
                }
            }
        }
        return 'heic';
    }
}
