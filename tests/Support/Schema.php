<?php

declare(strict_types=1);

namespace Waysdrop\Tests\Support;

/**
 * Checks a decoded JSON value against a schema, with the keywords the courier contract uses.
 * A keyword it does not know is a problem of its own, so nothing passes unchecked.
 *
 * A PHP array stands for both a JSON object and a list, so an empty one matches either.
 */
final class Schema
{
    private const IGNORED = ['$schema', '$id', '$defs', 'title', 'description', 'example', 'examples', 'default', 'discriminator', 'contentMediaType'];

    /**
     * @param array<string, mixed> $root the document `$ref`s point into
     * @param string $folder where that document is, for `$ref`s to other files
     */
    public function __construct(private readonly array $root, private readonly string $folder = '')
    {
    }

    /**
     * @param array<string, mixed> $schema
     * @return list<string> what is wrong, empty when it fits
     */
    public function problems(mixed $value, array $schema, string $at = '$'): array
    {
        $out = [];
        foreach ($schema as $keyword => $rule) {
            if (in_array($keyword, self::IGNORED, true)) {
                continue;
            }
            $fits = match ($keyword) {
                '$ref' => $this->reference($value, $rule, $at),
                'type' => array_filter((array) $rule, static fn (string $type): bool => self::is($value, $type)) !== [],
                'enum' => in_array($value, $rule, true),
                'const' => $value === $rule,
                'anyOf', 'oneOf' => $this->matching($value, $rule) >= 1,
                'allOf' => $this->matching($value, $rule) === count($rule),
                'required' => !is_array($value) || array_diff($rule, array_keys($value)) === [],
                'properties' => $this->properties($value, $rule, $at),
                'additionalProperties' => $this->additional($value, $rule, $schema['properties'] ?? [], $at),
                'items' => $this->items($value, $rule, $at),
                'minLength' => !is_string($value) || mb_strlen($value) >= $rule,
                'maxLength' => !is_string($value) || mb_strlen($value) <= $rule,
                'pattern' => !is_string($value) || preg_match('~' . str_replace('~', '\~', $rule) . '~Du', $value) === 1,
                'format' => !is_string($value) || self::format($value, $rule),
                'minimum' => !is_int($value) && !is_float($value) || $value >= $rule,
                'maximum' => !is_int($value) && !is_float($value) || $value <= $rule,
                'minItems', 'minProperties' => !is_array($value) || count($value) >= $rule,
                'maxItems' => !is_array($value) || count($value) <= $rule,
                'uniqueItems' => !$rule || !is_array($value) || count(array_unique(array_map('json_encode', $value))) === count($value),
                default => ["{$at}: the checker does not know `{$keyword}`"],
            };
            if (is_array($fits)) {
                array_push($out, ...$fits);
            } elseif (!$fits) {
                $out[] = "{$at}: does not fit `{$keyword}`";
            }
        }
        return $out;
    }

    /**
     * `#/a/b` in this document, or `file.json#/a/b` next to it.
     *
     * @return list<string>
     */
    private function reference(mixed $value, string $ref, string $at): array
    {
        [$file, $pointer] = explode('#', $ref, 2) + [1 => ''];
        $checker = $this;
        if ($file !== '') {
            $path = "{$this->folder}/{$file}";
            $root = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
            $checker = new self($root, dirname($path));
        }
        $node = $checker->root;
        foreach (array_filter(explode('/', $pointer), 'strlen') as $part) {
            $node = $node[$part] ?? throw new \RuntimeException("no {$ref}");
        }
        return $checker->problems($value, $node, $at);
    }

    /** @param list<array<string, mixed>> $schemas */
    private function matching(mixed $value, array $schemas): int
    {
        return count(array_filter($schemas, fn (array $schema): bool => $this->problems($value, $schema) === []));
    }

    /**
     * @param array<string, array<string, mixed>> $properties
     * @return list<string>
     */
    private function properties(mixed $value, array $properties, string $at): array
    {
        $out = [];
        foreach (is_array($value) ? array_intersect_key($properties, $value) : [] as $name => $schema) {
            array_push($out, ...$this->problems($value[$name], $schema, "{$at}.{$name}"));
        }
        return $out;
    }

    /**
     * @param array<string, mixed>|bool $rule
     * @param array<string, mixed> $known
     * @return list<string>
     */
    private function additional(mixed $value, array|bool $rule, array $known, string $at): array
    {
        $out = [];
        foreach (is_array($value) ? array_diff_key($value, $known) : [] as $name => $extra) {
            if ($rule === false) {
                $out[] = "{$at}: has the unknown field {$name}";
            } elseif (is_array($rule)) {
                array_push($out, ...$this->problems($extra, $rule, "{$at}.{$name}"));
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    private function items(mixed $value, array $schema, string $at): array
    {
        $out = [];
        foreach (is_array($value) ? $value : [] as $i => $item) {
            array_push($out, ...$this->problems($item, $schema, "{$at}[{$i}]"));
        }
        return $out;
    }

    private static function is(mixed $value, string $type): bool
    {
        return match ($type) {
            'null' => $value === null,
            'boolean' => is_bool($value),
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'array' => is_array($value) && array_is_list($value),
            'object' => is_array($value) && ($value === [] || !array_is_list($value)),
            default => false,
        };
    }

    private static function format(string $value, string $format): bool
    {
        return match ($format) {
            'uuid' => preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $value) === 1,
            'date-time' => preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?(Z|[+-]\d\d:\d\d)\z/', $value) === 1,
            'date' => preg_match('/\A\d{4}-\d\d-\d\d\z/', $value) === 1,
            'uri', 'email' => $value !== '',
            default => false,
        };
    }
}
