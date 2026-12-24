<?php

/**
 * Writes the generated files of `src/Courier` from `contract/courier`: every method of
 * `CourierClient`, every type, error code and event type of the Courier API, with the
 * contract's own words as comments. A schema shape this file does not know is an error,
 * never a guess.
 *
 *     php contract/generate.php                                   # write the PHP files
 *     php contract/generate.php <waysdrop-api-spec> [<git ref>]   # copy the contract first (default HEAD)
 */

declare(strict_types=1);

namespace Waysdrop\Contract;

require_once __DIR__ . '/lib/Yaml.php';

final class Generator
{
    public const CONTRACT_DIR = __DIR__ . '/courier';
    public const CONTRACT_FILE = self::CONTRACT_DIR . '/openapi/courier-api.yaml';
    private const OUTPUT_DIR = __DIR__ . '/../src/Courier';
    private const SCHEMAS = 'schemas/webhooks/v2';
    private const FIXTURES = 'fixtures/webhooks/v2';
    private const ERROR_CODES = 'CourierErrorCode';
    /** The SDK opens these itself: a caller gets `data` or a `CourierError`. */
    private const ENVELOPES = ['ApiSuccessResponse', 'ApiErrorResponse'];
    private const HEADER = "<?php\n\n// Made by contract/generate.php from the API contract. Do not edit: run `php contract/generate.php`.\n\ndeclare(strict_types=1);\n\nnamespace Waysdrop\\Courier;\n";
    private const KNOWN_KEYS = [
        '$ref', 'type', 'const', 'enum', 'anyOf', 'oneOf', 'items', 'properties', 'required',
        'additionalProperties', 'contentMediaType', 'discriminator', 'description', 'example', 'examples',
        'default', 'format', 'pattern', 'minLength', 'maxLength', 'minimum', 'maximum', 'minItems',
        'maxItems', 'uniqueItems', 'minProperties',
    ];

    /** @var array<string, mixed> */
    private array $contract;

    /** @var array<string, true> the component schemas a request body reaches */
    private array $sent = [];

    public function __construct()
    {
        /** @var array<string, mixed> $contract */
        $contract = Yaml::parse(self::read(self::CONTRACT_FILE));
        $this->contract = $contract;
        foreach ($this->operations() as $operation) {
            $this->collectSent($operation['body']['schema'] ?? null);
        }
    }

    /** @return array<string, mixed> */
    public function contract(): array
    {
        return $this->contract;
    }

    /** @return array<string, string> absolute path => what the file must hold */
    public function files(): array
    {
        return [
            self::OUTPUT_DIR . '/CourierContract.php' => $this->constants(),
            self::OUTPUT_DIR . '/CourierTypes.php' => $this->types(),
            self::OUTPUT_DIR . '/CourierOperations.php' => $this->trait(),
        ];
    }

    // ------------------------------------------------------------- reading

    private static function read(string $file): string
    {
        $text = file_get_contents($file);
        if ($text === false) {
            throw new \RuntimeException("cannot read {$file}");
        }
        return $text;
    }

    /**
     * @param array<string, mixed> $node
     * @return array<string, mixed> with a local `$ref` followed
     */
    public function deref(array $node): array
    {
        if (!isset($node['$ref'])) {
            return $node;
        }
        $at = $this->contract;
        foreach (explode('/', substr((string) $node['$ref'], 2)) as $key) {
            $at = $at[$key] ?? throw new \RuntimeException("unresolved {$node['$ref']}");
        }
        return $at;
    }

    /**
     * Every operation, in the contract's order. O(operations).
     *
     * @return list<array{name: string, method: string, path: string, operation: array<string, mixed>,
     *   parameters: list<array<string, mixed>>, body: array{type: string, schema: array<string, mixed>, example: mixed}|null,
     *   answer: array{status: int, schema: array<string, mixed>, example: mixed}}>
     */
    public function operations(): array
    {
        $out = [];
        foreach ($this->contract['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                $body = null;
                foreach ($operation['requestBody']['content'] ?? [] as $type => $media) {
                    $body = ['type' => $type, 'schema' => $media['schema'], 'example' => $media['example'] ?? null];
                    break;
                }
                $answer = null;
                foreach ($operation['responses'] as $status => $response) {
                    if (str_starts_with((string) $status, '2')) {
                        $media = $response['content']['application/json'];
                        $answer = [
                            'status' => (int) $status,
                            'schema' => $media['schema']['allOf'][1]['properties']['data'],
                            'example' => $media['example'],
                        ];
                        break;
                    }
                }
                $out[] = [
                    'name' => $operation['operationId'],
                    'method' => strtoupper((string) $method),
                    'path' => $path,
                    'operation' => $operation,
                    'parameters' => array_map($this->deref(...), $operation['parameters'] ?? []),
                    'body' => $body,
                    'answer' => $answer ?? throw new \RuntimeException("{$operation['operationId']} has no success answer"),
                ];
            }
        }
        return $out;
    }

    /** @return list<array{type: string, summary: string, description: string}> */
    public function events(): array
    {
        $out = [];
        foreach ($this->contract['webhooks'] as $type => $hook) {
            $out[] = ['type' => $type, 'summary' => $hook['post']['summary'], 'description' => $hook['post']['description']];
        }
        return $out;
    }

    /** @return array<string, array{status: int, meaning: string, todo: string}> from the table in the contract */
    public function errorCodes(): array
    {
        $schema = $this->contract['components']['schemas'][self::ERROR_CODES];
        preg_match_all('/^\| `(\w+)` \| (\d+) \| (.+?) \| (.+?) \|$/m', $schema['description'], $rows, PREG_SET_ORDER);
        $table = [];
        foreach ($rows as [, $code, $status, $meaning, $todo]) {
            $table[$code] = ['status' => (int) $status, 'meaning' => $meaning, 'todo' => $todo];
        }
        $out = [];
        foreach ($schema['enum'] as $code) {
            $out[$code] = $table[$code] ?? throw new \RuntimeException("{$code} is not in the table");
        }
        return $out;
    }

    private function collectSent(mixed $node): void
    {
        if (!is_array($node)) {
            return;
        }
        if (isset($node['$ref'])) {
            $name = self::componentName($node['$ref']);
            if (isset($this->sent[$name])) {
                return;
            }
            $this->sent[$name] = true;
            $this->collectSent($this->contract['components']['schemas'][$name]);
            return;
        }
        foreach ($node as $child) {
            $this->collectSent($child);
        }
    }

    private static function componentName(string $ref): string
    {
        if (str_ends_with($ref, '/envelope.json')) {
            return 'CourierEvent';
        }
        if (preg_match('~\A#/components/schemas/(\w+)\z~', $ref, $m) !== 1) {
            throw new \RuntimeException("unknown \$ref {$ref}");
        }
        return $m[1];
    }

    // --------------------------------------------------------------- types

    /**
     * One schema as a PHPStan type. `$answer`: values we receive. Their enums stay open,
     * because a newer server may send a value this version does not know.
     *
     * @param array<string, mixed> $schema
     */
    private function type(array $schema, bool $answer, string $pad = ''): string
    {
        foreach (array_keys($schema) as $key) {
            if (!in_array($key, self::KNOWN_KEYS, true) && !str_starts_with((string) $key, 'x-')) {
                throw new \RuntimeException("unknown schema keyword {$key}");
            }
        }
        if (isset($schema['$ref'])) {
            $name = self::componentName($schema['$ref']);
            $isEnum = isset($this->contract['components']['schemas'][$name]['enum']);
            return $isEnum && $answer ? "{$name}|string" : $name;
        }
        if (array_key_exists('const', $schema)) {
            return self::literal($schema['const']);
        }
        if (isset($schema['enum'])) {
            $words = array_map(self::literal(...), array_values(array_filter($schema['enum'], static fn ($v) => $v !== null)));
            if ($answer) {
                $words[] = 'string';
            }
            if (in_array(null, $schema['enum'], true)) {
                $words[] = 'null';
            }
            return implode('|', $words);
        }
        $choice = $schema['anyOf'] ?? $schema['oneOf'] ?? null;
        if ($choice !== null) {
            return self::union(array_map(fn (array $s) => $this->type($s, $answer, $pad), $choice));
        }
        if (isset($schema['contentMediaType'])) {
            return 'CourierFile';
        }
        $type = $schema['type'] ?? null;
        if (is_array($type)) {
            return self::union(array_map(fn (string $t) => $this->type(['type' => $t] + $schema, $answer, $pad), $type));
        }
        return match ($type) {
            'string' => 'string',
            'integer' => 'int',
            'number' => 'float',
            'boolean' => 'bool',
            'null' => 'null',
            'array' => 'list<' . $this->type($schema['items'], $answer, $pad) . '>',
            'object' => isset($schema['properties']) ? $this->shape($schema, $answer, $pad) : 'array<string, mixed>',
            default => throw new \RuntimeException('unknown schema ' . json_encode($schema)),
        };
    }

    /** @param list<string> $parts */
    private static function union(array $parts): string
    {
        return implode('|', array_unique($parts));
    }

    private static function literal(mixed $value): string
    {
        return match (true) {
            is_string($value) => "'" . addcslashes($value, "'\\") . "'",
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            $value === null => 'null',
            default => throw new \RuntimeException('unknown literal'),
        };
    }

    /** @param array<string, mixed> $schema */
    private function shape(array $schema, bool $answer, string $pad): string
    {
        $required = array_flip($schema['required'] ?? []);
        $deeper = $pad . '  ';
        $out = "array{\n";
        foreach ($schema['properties'] as $name => $field) {
            $out .= $deeper . $name . (isset($required[$name]) ? '' : '?') . ': ' . $this->type($field, $answer, $deeper) . ",\n";
        }
        return $out . $pad . '}';
    }

    // ------------------------------------------------------------ comments

    /** Text that is safe inside a doc comment: no end of comment, no accidental tag or type continuation. */
    private static function safe(string $text): string
    {
        $lines = [];
        foreach (explode("\n", str_replace('*/', '* /', trim($text))) as $line) {
            $line = rtrim($line);
            if (preg_match('/\A\s*\|[-| :]+\|\z/', $line) === 1) {
                continue; // the rule under a table's heading
            }
            if (preg_match('/\A\s*\|(.+)\|\z/', $line, $m) === 1) {
                $line = '- ' . implode(' · ', array_map('trim', explode('|', $m[1])));
            }
            $lines[] = preg_replace('/\A(\s*)([|&@])/', '$1. $2', $line);
        }
        return implode("\n", $lines);
    }

    private static function docblock(string $text, string $pad = ''): string
    {
        $out = "{$pad}/**\n";
        foreach (explode("\n", $text) as $line) {
            $out .= rtrim("{$pad} * {$line}") . "\n";
        }
        return "{$out}{$pad} */\n";
    }

    /**
     * One line for each field with words of its own, nested objects by dot path
     * (`location.lat`). Fields of a named type are described on that type.
     *
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    private function fields(array $schema, bool $required = false, string $prefix = ''): array
    {
        $needed = array_flip($schema['required'] ?? []);
        $out = [];
        foreach ($schema['properties'] ?? [] as $name => $field) {
            $path = $prefix . $name;
            $words = trim((string) preg_replace('/\s+/', ' ', $field['description'] ?? ''));
            $mark = $required ? (isset($needed[$name]) ? 'required' : 'optional') : '';
            if ($words !== '' || $mark !== '') {
                $out[] = self::safe("- `{$path}`" . ($mark === '' ? '' : " ({$mark})") . ($words === '' ? '' : ": {$words}"));
            }
            $inner = ($field['type'] ?? null) === 'array' ? ($field['items'] ?? []) : $field;
            foreach ($inner['anyOf'] ?? $inner['oneOf'] ?? [$inner] as $option) {
                if (isset($option['properties'])) {
                    $suffix = ($field['type'] ?? null) === 'array' ? '[].' : '.';
                    $out = [...$out, ...$this->fields($option, $required, $path . $suffix)];
                }
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $schema */
    private function alias(string $name, array $schema, string $type, bool $request): string
    {
        $words = self::safe($schema['description'] ?? '');
        $fields = $this->fields($schema, $request);
        $text = implode("\n\n", array_filter(["`{$name}`" . ($words === '' ? '' : ": {$words}"), implode("\n", $fields)]));
        $lines = "{$text}\n\n@phpstan-type {$name} {$type}";
        $out = '';
        foreach (explode("\n", $lines) as $line) {
            $out .= rtrim(" * {$line}") . "\n";
        }
        return $out . " *\n";
    }

    private function types(): string
    {
        $aliases = '';
        foreach ($this->contract['components']['schemas'] as $name => $schema) {
            if ($name === self::ERROR_CODES || in_array($name, self::ENVELOPES, true)) {
                continue;
            }
            // A named enum is the list we know; `|string` is added where it is received.
            $request = isset($this->sent[$name]);
            $answer = !isset($schema['enum']) && !$request;
            $aliases .= $this->alias($name, $schema, $this->type($schema, $answer), $request);
        }
        $union = [];
        foreach ($this->events() as $event) {
            $schema = json_decode(self::read(self::CONTRACT_DIR . '/' . self::SCHEMAS . "/{$event['type']}.v1.json"), true, 64, JSON_THROW_ON_ERROR);
            $object = $schema['$defs']['Object'];
            $name = self::eventName($event['type']);
            $union[] = $name;
            $aliases .= $this->alias("{$name}Object", ['description' => "`data.object` of a `{$event['type']}` event.", 'properties' => $object['properties'], 'required' => $object['required'] ?? []], $this->shape($object, true, ''), false);
            $type = "array{\n  id: string,\n  type: " . self::literal($event['type']) . ",\n  apiVersion: string,\n  createdAt: string,\n  livemode: bool,\n  account: array{id: string},\n  sequence: int,\n  data: array{object: {$name}Object, previous?: array<string, mixed>}\n}";
            $aliases .= $this->alias($name, ['description' => "`{$event['type']}`: {$event['summary']}\n\n{$event['description']}"], $type, false);
        }
        $aliases .= $this->alias('CourierEvent', ['description' => "An event. Switch on `type`, and `data.object` has that event's fields. New types can appear: do nothing for one you don't know. Do nothing for `ping` (the website's test button) either.\n\nEvery event has:\n- `id`: `evt_` and a UUID. The same event can come twice with the same id: skip one you have handled.\n- `sequence`: goes up for each job, rider or vehicle (`data.object.id`). Skip an event lower than the last one you used. It can jump.\n- `livemode`: true for a real job, false for a practice job.\n- `data.previous`: only the changed fields, when known."], implode('|', $union), false);
        $aliases .= $this->alias('CourierFile', ['description' => "An image to upload, JPG, PNG, WebP or AVIF, up to 9 MB: its bytes as a string, an open stream (`fopen(\$path, 'rb')`), a PSR-7 stream, or `new \\SplFileInfo(\$path)` for a file on this computer. A plain string is never read as a path."], 'string|resource|\Psr\Http\Message\StreamInterface|\SplFileInfo', false);
        $options = "array{timeout?: int|float, correlationId?: string, shouldStop?: callable(): bool}";
        $aliases .= $this->alias('CourierRequestOptions', ['description' => "Options of one call:\n- `timeout`: how long one try may take, in seconds. Default: the client's.\n- `correlationId`: your own id for the call, to find it in your logs and ours. A UUID is best. Left out: Waysdrop makes one.\n- `shouldStop`: asked before each try, during each wait and while a call is under way; return true to stop, and the call throws `CallStopped`. With your own `http` client a try under way ends by its `timeout`."], $options, false);
        $aliases .= $this->alias('CourierWriteOptions', ['description' => "Options of one call that changes something: those of `CourierRequestOptions`, and\n- `idempotencyKey`: for 24 hours, the same key never acts twice. The client makes one for each call and uses it again on its own retries. Pass your own, saved with the action, to repeat the call after your program restarts. 1 to 255 letters, digits, `_`, `.`, `:` or `-`."], substr($options, 0, -1) . ', idempotencyKey?: string}', false);

        return self::HEADER . "\n/**\n * The shapes of the Courier API for PHPStan and editors, with the contract's own words.\n * Import one with `@phpstan-import-type Job from \\Waysdrop\\Courier\\CourierTypes`.\n *\n * Values you receive are open (`'A'|'B'|string`): a newer API can send one this version does\n * not know, so always handle \"something else\". Values you send are closed. A field the API\n * sends as `null` is `T|null`. Money is `MoneyWire` (integer minor units in a string): never\n * turn it into a float.\n *\n{$aliases} */\nfinal class CourierTypes\n{\n}\n";
    }

    private static function eventName(string $type): string
    {
        return str_replace(' ', '', ucwords(str_replace(['.', '_'], ' ', $type))) . 'Event';
    }

    // ------------------------------------------------------------ constants

    private function constants(): string
    {
        $events = '';
        foreach ($this->events() as $event) {
            $events .= '        ' . self::literal($event['type']) . ",\n";
        }
        $errors = '';
        foreach ($this->errorCodes() as $code => $row) {
            $errors .= "        '{$code}' => [\n            'status' => {$row['status']},\n            'meaning' => " . self::literal($row['meaning']) . ",\n            'todo' => " . self::literal($row['todo']) . ",\n        ],\n";
        }
        return self::HEADER . "\n/** Constants of the Courier API contract. Use `CourierError::CODES` and `CourierWebhooks::EVENT_TYPES`. */\nfinal class CourierContract\n{\n"
            . "    /** The ten event types Waysdrop sends a courier company, `ping` included. */\n    public const EVENT_TYPES = [\n{$events}    ];\n\n"
            . "    /** Every error code of the Courier API: its HTTP status, what it means and what to do. New codes can appear. */\n    public const ERROR_CODES = [\n{$errors}    ];\n}\n";
    }

    // -------------------------------------------------------------- methods

    private function trait(): string
    {
        $methods = [];
        $imports = [];
        foreach ($this->operations() as $operation) {
            $methods[] = $this->method($operation, $imports);
        }
        ksort($imports);
        $import = '';
        foreach (array_keys($imports) as $name) {
            $import .= " * @phpstan-import-type {$name} from CourierTypes\n";
        }
        return self::HEADER . "\n/**\n * The calls of `CourierClient`, one for each operation of the API, under the operation's own\n * name: an error or a guide that says `getPickupCode` means that method.\n *\n{$import} *\n * @internal use `CourierClient`\n */\ntrait CourierOperations\n{\n" . implode("\n", $methods) . "}\n";
    }

    /**
     * @param array<string, mixed> $operation one of `operations()`
     * @param array<string, true> $imports the aliases the trait must import
     */
    private function method(array $operation, array &$imports): string
    {
        ['name' => $name, 'method' => $method, 'path' => $path, 'operation' => $spec, 'body' => $body, 'answer' => $answer] = $operation;
        $use = static function (string $type) use (&$imports): string {
            preg_match_all("/'[^']*'|\\b([A-Z]\\w+)\\b/", $type, $m);
            foreach (array_filter($m[1]) as $word) {
                $imports[$word] = true;
            }
            return $type;
        };

        $arguments = [];
        $docs = [];
        $ids = [];
        $query = [];
        $keyed = false;
        foreach ($operation['parameters'] as $parameter) {
            if ($parameter['in'] === 'path') {
                $arguments[] = "string \${$parameter['name']}";
                $ids[] = "\${$parameter['name']}";
                $docs[] = "@param string \${$parameter['name']} " . self::safe($parameter['description']);
            } elseif ($parameter['in'] === 'query') {
                $query[] = $parameter;
            } elseif ($parameter['name'] === 'Idempotency-Key') {
                $keyed = true;
            }
        }

        $send = [];
        if ($body !== null) {
            $schemaName = self::componentName($body['schema']['$ref']);
            $use($schemaName);
            $arguments[] = 'array $body';
            $fields = $this->fields($this->contract['components']['schemas'][$schemaName], true);
            $docs[] = "@param {$schemaName} \$body The fields, as the API names them. Leave out what you don't send.\n  " . implode("\n  ", $fields);
            $send[] = ($body['type'] === 'multipart/form-data' ? 'form' : 'json') . ': $body';
        }

        $list = isset($this->deref($answer['schema'])['properties']['page']);
        if ($query !== []) {
            $required = array_values(array_filter($query, static fn (array $p) => $p['required'] ?? false));
            $shape = [];
            $lines = [];
            foreach ($query as $p) {
                $optional = ($p['required'] ?? false) ? '' : '?';
                $shape[] = "{$p['name']}{$optional}: " . $this->type($p['schema'], false);
                $lines[] = '  - `' . $p['name'] . '`: ' . self::safe($p['description']);
            }
            $arguments[] = 'array $query' . ($required === [] ? ' = []' : '');
            $docs[] = '@param array{' . implode(', ', $shape) . "} \$query\n" . implode("\n", $lines);
            if (!$list) {
                $send[] = 'query: $query';
            }
        }

        $optionsType = $use($keyed ? 'CourierWriteOptions' : 'CourierRequestOptions');
        $arguments[] = 'array $options = []';
        $docs[] = "@param {$optionsType} \$options " . ($keyed ? '`idempotencyKey`, `timeout` (seconds), `correlationId`, `shouldStop`' : '`timeout` (seconds), `correlationId`, `shouldStop`');

        $about = preg_split('/\n\n(?:\*\*Errors to handle\*\*|Any call can also)/', $spec['description'])[0];
        $codes = array_values(array_filter($spec['x-error-codes'], static fn (string $c) => preg_match('/^(API_KEY_|IDEMPOTENCY_)/', $c) !== 1));
        $errors = $codes === [] ? '' : "\n\n**Errors to handle:** " . implode(', ', array_map(static fn (string $c) => "`{$c}`", $codes)) . '.';

        $arg = $ids === [] ? "'" . substr($path, strlen('/api/courier')) . "'" : '$this->path(' . "'" . preg_replace('/\{\w+\}/', '%s', substr($path, strlen('/api/courier'))) . "', " . implode(', ', $ids) . ')';

        if ($list) {
            $item = $use($this->type($this->deref($answer['schema'])['properties']['items']['items'], true));
            $docs[] = "@return CourierList<{$item}> `foreach` it for every item, page after page, or call `page()` for one page";
            $return = 'CourierList';
            $line = "/** @var CourierList<{$item}> */\n        return \$this->list('{$name}', {$arg}, " . ($query === [] ? '[]' : '$query') . ', $options);';
        } else {
            $data = $use($this->type($answer['schema'], true, ''));
            $docs[] = "@return {$data}";
            $return = 'array';
            $call = ["'{$name}'", "'{$method}'", $arg, '$options', ...$send];
            if (!$keyed && $method !== 'GET') {
                $call[] = 'keyed: false';
            }
            $line = "/** @var {$data} */\n        return \$this->send(" . implode(', ', $call) . ');';
        }
        $docs[] = '@throws CourierError when the call does not work';
        $docs[] = '@throws \InvalidArgumentException for a wrong argument (nothing is sent)';

        $text = self::safe("{$spec['summary']}.\n\n{$about}{$errors}") . "\n\n" . implode("\n", $docs);
        return self::docblock($text, '    ')
            . "    public function {$name}(" . implode(', ', $arguments) . "): {$return}\n    {\n        {$line}\n    }\n";
    }

    // ---------------------------------------------------------------- copy

    /** Copies the contract's files from a commit of `waysdrop-api-spec`, and notes which. */
    public static function copyFrom(string $spec, string $ref): void
    {
        $git = static function (string ...$arguments) use ($spec): string {
            $process = proc_open(['git', '-C', $spec, ...$arguments], [1 => ['pipe', 'w']], $pipes);
            $out = $process === false ? '' : (string) stream_get_contents($pipes[1]);
            if ($process === false || proc_close($process) !== 0) {
                throw new \RuntimeException('git ' . implode(' ', $arguments) . ' failed');
            }
            return $out;
        };
        $commit = trim($git('rev-parse', '--verify', "{$ref}^{commit}"));
        $copy = static function (string $path) use ($git, $commit): void {
            $target = self::CONTRACT_DIR . "/{$path}";
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0o755, true)) {
                throw new \RuntimeException("cannot make the folder of {$path}");
            }
            if (file_put_contents($target, $git('show', "{$commit}:{$path}")) === false) {
                throw new \RuntimeException("cannot write {$path}");
            }
        };
        $copy('openapi/courier-api.yaml');
        $copy(self::SCHEMAS . '/envelope.json');
        $copy(self::FIXTURES . '/signature.json');
        foreach ((new self())->events() as ['type' => $type]) {
            $copy(self::SCHEMAS . "/{$type}.v1.json");
            $copy(self::FIXTURES . "/{$type}.json");
        }
        $source = ['repository' => 'waysdrop-api-spec', 'commit' => $commit];
        file_put_contents(self::CONTRACT_DIR . '/SOURCE.json', json_encode($source, JSON_PRETTY_PRINT) . "\n");
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (isset($argv[1])) {
        Generator::copyFrom($argv[1], $argv[2] ?? 'HEAD');
    }
    foreach ((new Generator())->files() as $file => $content) {
        file_put_contents($file, $content);
    }
}
