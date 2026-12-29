<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waysdrop\Client;
use Waysdrop\Tests\Support\StubServer;
use Waysdrop\WaysdropException;

/** `$client->uploadImages`: what is sent, and what is refused before sending. */
final class UploadImagesTest extends TestCase
{
    private const API_KEY = 'wsp_staging_' . 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const MB = 1024 * 1024;
    private const JPG = "\xFF\xD8\xFF\xE0 a photo";
    private const TOO_LARGE = 'Image 2 is over 9 MB. Make it smaller. Nothing was sent.';
    private const HEIC = 'Image 1 is a HEIC photo (the iPhone format). Turn it into a JPG or PNG. Nothing was sent.';
    private const NOT_IMAGE = 'Image 1 is not a JPG, PNG, WebP, GIF or AVIF image. Nothing was sent.';
    private const COUNT = 'files must be a list of 1 to 7 images. Nothing was sent.';

    private static function client(StubServer $server): Client
    {
        return new Client(self::API_KEY, $server->baseUrl, displayCurrency: 'NGN');
    }

    private static function stub(mixed $urls = ['https://shop.example/1']): StubServer
    {
        return StubServer::replies([StubServer::ok(['urls' => $urls])]);
    }

    /** An `ftyp` box: size, `ftyp`, brand, version, then the compatible brands. */
    private static function ftyp(string $brand, string ...$compatible): string
    {
        return pack('N', 16 + 4 * count($compatible)) . "ftyp{$brand}\0\0\0\0" . implode('', $compatible) . 'rest of the file';
    }

    /** @param array<mixed> $files */
    private static function refusal(StubServer $server, array $files): string
    {
        try {
            self::client($server)->uploadImages($files);
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }
        self::fail('expected an InvalidArgumentException');
    }

    /** @return list<string> the bytes of each part, in order */
    private static function parts(array $request): array
    {
        $boundary = explode('boundary=', $request['headers']['content-type'])[1];
        $parts = array_slice(explode("--{$boundary}", $request['body']), 1, -1);
        return array_map(static function (string $part): string {
            [$head, $content] = explode("\r\n\r\n", substr($part, 2, -2), 2);
            self::assertStringContainsString('name="files"; filename="image"', $head);
            self::assertStringContainsString('Content-Type: application/octet-stream', $head);
            return $content;
        }, $parts);
    }

    public function testTakesEveryKindOfInputInOrderAndWithoutNames(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ada-obi-passport-');
        file_put_contents($path, self::JPG . '4');
        $resource = fopen('php://memory', 'r+b');
        fwrite($resource, self::JPG . '2');
        rewind($resource);
        $urls = ['https://shop.example/1', ['error' => 'UPLOAD_FAILED'], 'https://shop.example/3', 'https://shop.example/4'];
        $server = self::stub($urls);

        $answer = self::client($server)->uploadImages([self::JPG . '1', $resource, Utils::streamFor(self::JPG . '3'), new \SplFileInfo($path)]);

        fclose($resource);
        unlink($path);
        $this->assertSame(['urls' => $urls], $answer); // a failed one stays between two addresses
        [$sent] = $server->requests();
        $this->assertSame(['POST', '/file/bulk-upload', 'use=delivery'], [$sent['method'], $sent['path'], $sent['rawQuery']]);
        $this->assertSame(self::API_KEY, $sent['headers']['api-key']);
        $this->assertArrayNotHasKey('idempotency-key', $sent['headers']);
        $this->assertStringStartsWith('multipart/form-data; boundary=', $sent['headers']['content-type']);
        $this->assertSame([self::JPG . '1', self::JPG . '2', self::JPG . '3', self::JPG . '4'], self::parts($sent));
        $this->assertStringNotContainsString('ada-obi', $sent['body']);
    }

    public function testTakesEveryTypeTheApiTakes(): void
    {
        $files = [
            self::JPG,
            "\x89PNG\r\n\x1A\n rest",
            "GIF87a\x01\x00\x01\x00 rest",
            "GIF89a\x01\x00\x01\x00 rest",
            "RIFF\0\0\0\0WEBPVP8 ",
            self::ftyp('avif'),
            self::ftyp('mif1', 'miaf', 'avif'),
        ];
        $server = self::stub();
        self::client($server)->uploadImages($files);

        $this->assertSame($files, self::parts($server->requests()[0]));
    }

    public function testNineMbIsTakenAndOneByteMoreIsRefused(): void
    {
        $big = str_pad(self::JPG, 9 * self::MB + 1, "\0");
        $server = self::stub();
        self::client($server)->uploadImages([substr($big, 0, 9 * self::MB)]);
        $this->assertCount(1, $server->requests());

        foreach ([$big, Utils::streamFor($big)] as $second) {
            $this->assertSame(self::TOO_LARGE, self::refusal($server, [self::JPG, $second]));
        }
        $this->assertCount(1, $server->requests());
    }

    public function testAnEndlessStreamIsNotReadToTheEnd(): void
    {
        $given = 0;
        $endless = new PumpStream(static function (int $length) use (&$given): string {
            $given += $length;
            return str_repeat("\0", $length);
        });
        $server = self::stub();

        $this->assertSame('Image 1 is over 9 MB. Make it smaller. Nothing was sent.', self::refusal($server, [$endless]));
        $this->assertLessThanOrEqual(9 * self::MB + 65536, $given);
        $this->assertSame([], $server->requests());
    }

    /**
     * Files as streams: a text passed as a string is refused earlier, see the next test.
     *
     * @return array<string, array{list<string>, string}>
     */
    public static function refusedFiles(): array
    {
        return [
            'heic' => [[self::ftyp('heic')], self::HEIC],
            'mif1 with heic' => [[self::ftyp('mif1', 'heic')], self::HEIC],
            'mif1 alone' => [[self::ftyp('mif1')], self::HEIC],
            'isom' => [[self::ftyp('isom')], self::NOT_IMAGE],
            'a PDF' => [['%PDF-1.7 a paper'], self::NOT_IMAGE],
            'an SVG' => [['<svg></svg>'], self::NOT_IMAGE],
            'a WAVE' => [["RIFF\0\0\0\0WAVE"], self::NOT_IMAGE],
            'nothing at all' => [[''], self::NOT_IMAGE],
            'no images' => [[], self::COUNT],
            'eight images' => [array_fill(0, 8, self::JPG), self::COUNT],
        ];
    }

    /** @param list<string> $contents */
    #[DataProvider('refusedFiles')]
    public function testWhatTheApiRefusesIsRefusedBeforeSending(array $contents, string $message): void
    {
        $server = self::stub();

        $this->assertSame($message, self::refusal($server, array_map(Utils::streamFor(...), $contents)));
        $this->assertSame([], $server->requests());
    }

    public function testWhatIsNoListOrNoFileIsRefusedBeforeSending(): void
    {
        $server = self::stub();

        $this->assertSame(self::COUNT, self::refusal($server, ['photo' => self::JPG]));
        foreach (['photo.jpg', '%PDF-1.7 a paper', ''] as $text) {
            $this->assertStringStartsWith('file is a text, not the bytes of an image.', self::refusal($server, [$text]));
        }
        foreach ([null, 42, [], new \stdClass()] as $file) {
            $this->assertStringStartsWith('file must be', self::refusal($server, [$file]));
        }
        $this->assertStringStartsWith('There is no file to read', self::refusal($server, [self::JPG, new \SplFileInfo('/no/such/photo.jpg')]));
        $this->assertSame([], $server->requests());
    }

    public function testTheApisOwnRefusalsAreAWaysdropExceptionWithOrWithoutACode(): void
    {
        $server = StubServer::replies([
            ['status' => 413, 'body' => ['statusCode' => 413, 'message' => 'File too large']],
            ['status' => 415, 'body' => ['statusCode' => 415, 'message' => 'HEIC', 'details' => ['code' => 'UPLOAD_HEIC_UNSUPPORTED']]],
        ]);
        $client = self::client($server);
        $seen = [];
        foreach ([1, 2] as $ignored) {
            try {
                $client->uploadImages([self::JPG]);
            } catch (WaysdropException $e) {
                $seen[] = [$e->statusCode, $e->apiCode()];
            }
        }

        $this->assertSame([[413, null], [415, 'UPLOAD_HEIC_UNSUPPORTED']], $seen);
    }

    /** An error tracker keeps the request of a network error: the photos must not be in it. */
    public function testANetworkErrorCarriesNoPhoto(): void
    {
        try {
            (new Client(self::API_KEY, 'http://127.0.0.1:1'))->uploadImages([self::JPG]);
            self::fail('expected a ConnectException');
        } catch (ConnectException $e) {
            $this->assertStringEndsWith('/file/bulk-upload', $e->getRequest()->getUri()->getPath());
            $this->assertSame('', (string) $e->getRequest()->getBody());
        }
    }
}
