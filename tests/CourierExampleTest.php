<?php

declare(strict_types=1);

namespace Waysdrop\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waysdrop\Contract\Generator;
use Waysdrop\Tests\Support\StubServer;

require_once __DIR__ . '/../contract/generate.php';

/** The practice job example, run as a program against a stand-in for practice mode. */
final class CourierExampleTest extends TestCase
{
    private const EXAMPLE = __DIR__ . '/../examples/courier/practice-job.php';
    private const KEY = 'wsc_test_' . 'ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12ab12';

    private static function practice(int $drops): StubServer
    {
        $examples = [];
        foreach ((new Generator())->operations() as $operation) {
            $examples[$operation['name']] = $operation['answer']['example']['data'];
        }
        return StubServer::handler(__DIR__ . '/Support/practice-handler.php', ['examples' => $examples, 'drops' => $drops]);
    }

    /** @return array{int, string, string} exit code, output, errors */
    private static function php(string $code, StubServer $server, string $key, string ...$arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, $code, ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['WAYSDROP_COURIER_KEY' => $key, 'WAYSDROP_COURIER_BASE_URL' => $server->baseUrl] + getenv(),
        );
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        return [proc_close($process), $out, $errors];
    }

    /** @return iterable<string, array{string, int}> */
    public static function scenarios(): iterable
    {
        yield 'simple' => ['simple', 1];
        yield 'three_drops' => ['three_drops', 3];
    }

    #[DataProvider('scenarios')]
    public function testTheExampleRunsAWholeJobAndShowsNoCodeOrKey(string $scenario, int $drops): void
    {
        $server = self::practice($drops);
        [$exit, $out, $errors] = self::php(self::EXAMPLE, $server, self::KEY, $scenario);
        self::assertSame(0, $exit, $out . $errors);
        self::assertStringContainsString("PICKUP 1 done\n", $out);
        self::assertSame($drops, preg_match_all('/^DROPOFF \d done$/m', $out));
        self::assertStringContainsString("The job is DELIVERED\n", $out);
        self::assertStringNotContainsString('0482', $out . $errors);
        self::assertStringNotContainsString(self::KEY, $out);
    }

    public function testTheExampleSaysWhatToDoWhenACallFails(): void
    {
        $server = self::practice(1);
        [$exit, , $errors] = self::php(self::EXAMPLE, $server, 'wsc_test_another');
        self::assertSame(1, $exit);
        self::assertStringContainsString("getCourierAccount: Words about API_KEY_REVOKED. (API_KEY_REVOKED)\nWhat to do about API_KEY_REVOKED.\n", $errors);
    }

    public function testTheReadmesCourierCodeCompilesAndNamesRealMethods(): void
    {
        $readme = (string) file_get_contents(__DIR__ . '/../README.md');
        self::assertSame(1, preg_match('/^## Courier API.*?(?=^## )/ms', $readme, $section));
        preg_match_all('/^```php\n(.*?)^```$/ms', $section[0], $blocks);
        self::assertGreaterThanOrEqual(8, count($blocks[1]));
        $file = (string) tempnam(sys_get_temp_dir(), 'readme');
        foreach ($blocks[1] as $block) {
            file_put_contents($file, "<?php\n{$block}");
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $out, $exit);
            self::assertSame(0, $exit, $block . implode("\n", $out));
        }
        unlink($file);

        preg_match_all('/\$courier->(\w+)\(/', $section[0], $called);
        preg_match_all('/^\| (?:Your key|Jobs|Stops|Riders|Vehicles|Practice) +\|(.*)\|$/m', $section[0], $rows);
        preg_match_all('/`(\w+)`/', implode(' ', $rows[1]), $listed);
        $operations = array_column((new Generator())->operations(), 'name');
        self::assertSame([], array_diff($called[1], $operations));
        self::assertEqualsCanonicalizing($operations, $listed[1]);
    }

    /** The README's practice job, run as written, against the stand-in. */
    public function testTheReadmesPracticeJobRuns(): void
    {
        preg_match('/^### Run a practice job.*?^```php\n(.*?)^```$/ms', (string) file_get_contents(__DIR__ . '/../README.md'), $block);
        $file = (string) tempnam(sys_get_temp_dir(), 'readme');
        $autoload = var_export(dirname(__DIR__) . '/vendor/autoload.php', true);
        file_put_contents($file, "<?php\nrequire {$autoload};\n\$courier = new Waysdrop\\Courier\\CourierClient(getenv('WAYSDROP_COURIER_KEY'), getenv('WAYSDROP_COURIER_BASE_URL'));\n{$block[1]}");
        $server = self::practice(1);
        [$exit, $out, $errors] = self::php($file, $server, self::KEY);
        unlink($file);
        self::assertSame(0, $exit, $out . $errors);
        $last = $server->requests();
        self::assertSame('POST /api/courier/stops/stop-0/arrive', end($last)['method'] . ' ' . end($last)['path']);
    }
}
