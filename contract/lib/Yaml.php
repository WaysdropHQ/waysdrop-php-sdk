<?php

declare(strict_types=1);

namespace Waysdrop\Contract;

/**
 * Reader for the YAML subset the API spec uses, a port of the spec repo's
 * `scripts/lib/yaml.js`: PHP has no YAML extension by default, and the SDK takes
 * no new dependency for one file. Block mappings and sequences, plain, single and
 * double quoted scalars, block scalars (`|` and `>`), flow collections, comments
 * and multi-line plain scalars. Anything else is an error, never a guess.
 *
 * Mappings and sequences are both PHP arrays; numeric keys such as `200` become ints.
 * O(n) in the length of the file.
 */
final class Yaml
{
    private const NONE = "\0none";

    /** @var list<array{src: string, text: string}> */
    private array $lines = [];

    private int $pos = 0;

    public static function parse(string $text): mixed
    {
        return (new self())->document($text);
    }

    private function document(string $text): mixed
    {
        $raw = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        foreach ($raw as $i => $line) {
            if ($i > 0 && preg_match('/^(---|\.\.\.)(\s|$)/', $line) === 1) {
                throw new \RuntimeException('multi-document streams are not supported');
            }
        }
        if (preg_match('/^---\s*$/', $raw[0]) === 1) {
            $raw[0] = '';
        }
        // Block scalars read the source; everything else reads the line without its comment.
        $this->lines = array_map(
            fn (string $src): array => ['src' => $src, 'text' => self::stripComment($src)],
            $raw,
        );
        $doc = $this->node(0);
        $this->skipBlank();
        if ($this->pos < count($this->lines)) {
            throw $this->fail('unexpected content');
        }
        return $doc;
    }

    private function fail(string $message): \RuntimeException
    {
        return new \RuntimeException('line ' . ($this->pos + 1) . ": {$message}");
    }

    private static function stripComment(string $line): string
    {
        $quote = null;
        $length = strlen($line);
        for ($i = 0; $i < $length; $i++) {
            $c = $line[$i];
            if ($quote !== null) {
                if ($quote === '"' && $c === '\\') {
                    $i++;
                } elseif ($c === $quote) {
                    if ($quote === "'" && ($line[$i + 1] ?? '') === "'") {
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
            } elseif ($c === '"' || $c === "'") {
                // A quote opens a quoted scalar only at the start of a token.
                if (preg_match('/[\s:\[{,\-]/', $i === 0 ? ' ' : $line[$i - 1]) === 1) {
                    $quote = $c;
                }
            } elseif ($c === '#' && ($i === 0 || ctype_space($line[$i - 1]))) {
                return rtrim(substr($line, 0, $i));
            }
        }
        return rtrim($line);
    }

    private function indentOf(string $line): int
    {
        $n = strspn($line, ' ');
        if (($line[$n] ?? '') === "\t") {
            throw $this->fail('tab in indentation');
        }
        return $n;
    }

    private function skipBlank(): void
    {
        while ($this->pos < count($this->lines) && trim($this->lines[$this->pos]['text']) === '') {
            $this->pos++;
        }
    }

    private static function isSequenceItem(string $body): bool
    {
        return $body === '-' || str_starts_with($body, '- ');
    }

    private function node(int $indent): mixed
    {
        $this->skipBlank();
        if ($this->pos >= count($this->lines)) {
            return null;
        }
        $text = $this->lines[$this->pos]['text'];
        $n = $this->indentOf($text);
        if ($n < $indent) {
            return null;
        }
        $body = substr($text, $n);
        if (self::isSequenceItem($body)) {
            return $this->sequence($n);
        }
        if ($this->splitKey($body) !== null) {
            return $this->mapping($n);
        }
        $this->pos++;
        return $this->inlineValue($body, $n - 1);
    }

    /** @return array<array-key, mixed> */
    private function mapping(int $indent): array
    {
        $out = [];
        for (;;) {
            $this->skipBlank();
            if ($this->pos >= count($this->lines)) {
                break;
            }
            $text = $this->lines[$this->pos]['text'];
            $n = $this->indentOf($text);
            if ($n < $indent) {
                break;
            }
            if ($n > $indent) {
                throw $this->fail('bad indentation');
            }
            $body = substr($text, $n);
            if (self::isSequenceItem($body)) {
                break;
            }
            $pair = $this->splitKey($body) ?? throw $this->fail('expected "key: value"');
            [$key, $rest] = $pair;
            $this->pos++;
            $value = $this->inlineValue($rest, $indent);
            if ($value === self::NONE) {
                $value = null;
                $this->skipBlank();
                if ($this->pos < count($this->lines)) {
                    $next = $this->lines[$this->pos]['text'];
                    $nn = $this->indentOf($next);
                    if ($nn > $indent || ($nn === $indent && self::isSequenceItem(substr($next, $nn)))) {
                        $value = $this->node($nn);
                    }
                }
            }
            if (array_key_exists($key, $out)) {
                throw $this->fail("duplicate key \"{$key}\"");
            }
            $out[$key] = $value;
        }
        return $out;
    }

    /** @return list<mixed> */
    private function sequence(int $indent): array
    {
        $out = [];
        for (;;) {
            $this->skipBlank();
            if ($this->pos >= count($this->lines)) {
                break;
            }
            $text = $this->lines[$this->pos]['text'];
            $n = $this->indentOf($text);
            if ($n !== $indent) {
                if ($n > $indent) {
                    throw $this->fail('bad indentation in sequence');
                }
                break;
            }
            $body = substr($text, $n);
            if (!self::isSequenceItem($body)) {
                break;
            }
            $rest = ltrim(substr($body, 1));
            if ($rest === '') {
                $this->pos++;
                $out[] = $this->node($indent + 1);
                continue;
            }
            $column = $n + strlen($body) - strlen($rest);
            if (str_starts_with($rest, '- ') || $this->splitKey($rest) !== null) {
                // `- key: v`: read the line again as a nested block at the item's column.
                $this->lines[$this->pos]['text'] = str_repeat(' ', $column) . $rest;
                $out[] = $this->node($column);
                continue;
            }
            $this->pos++;
            $out[] = $this->inlineValue($rest, $indent);
        }
        return $out;
    }

    /** @return array{0: string, 1: string}|null `key: rest`, split at the first mapping colon */
    private function splitKey(string $text): ?array
    {
        if ($text[0] === '"' || $text[0] === "'") {
            [$key, $i] = $this->quoted($text, 0);
            if (($text[$i] ?? '') !== ':') {
                return null;
            }
        } else {
            $length = strlen($text);
            for ($i = 0; $i < $length; $i++) {
                if ($text[$i] === ':' && ($i + 1 === $length || $text[$i + 1] === ' ')) {
                    break;
                }
                if ($i === 0 && ($text[$i] === '[' || $text[$i] === '{')) {
                    return null;
                }
            }
            if ($i === $length) {
                return null;
            }
            $key = trim(substr($text, 0, $i));
            if ($key === '' || str_starts_with($key, '? ')) {
                return null;
            }
        }
        return [$key, trim(substr($text, $i + 1))];
    }

    private function plainScalar(string $raw): mixed
    {
        $s = trim($raw);
        if (in_array($s, ['', '~', 'null', 'Null', 'NULL'], true)) {
            return null;
        }
        if (in_array($s, ['true', 'True', 'TRUE'], true)) {
            return true;
        }
        if (in_array($s, ['false', 'False', 'FALSE'], true)) {
            return false;
        }
        if (preg_match('/\A[-+]?(0|[1-9][0-9]*)\z/', $s) === 1) {
            return (int) $s;
        }
        if (preg_match('/\A[-+]?(\.[0-9]+|[0-9]+(\.[0-9]*)?)([eE][-+]?[0-9]+)?\z/', $s) === 1) {
            return (float) $s;
        }
        if (preg_match('/^[&*!%@`|>]/', $s) === 1) {
            throw $this->fail('unsupported YAML construct: ' . substr($s, 0, 20));
        }
        // Every real YAML reader refuses this; quote the value.
        if (preg_match('/:(\s|$)/', $s) === 1) {
            throw $this->fail('unquoted ": " in ' . substr($s, 0, 40));
        }
        return $s;
    }

    /** @return array{0: string, 1: int} the text and the index after the closing quote */
    private function quoted(string $s, int $i): array
    {
        $q = $s[$i];
        $length = strlen($s);
        for ($j = $i + 1; $j < $length; $j++) {
            if ($q === '"' && $s[$j] === '\\') {
                $j++;
            } elseif ($s[$j] === $q) {
                if ($q === "'" && ($s[$j + 1] ?? '') === "'") {
                    $j++;
                } else {
                    break;
                }
            }
        }
        if ($j >= $length) {
            throw $this->fail('unterminated quoted scalar');
        }
        $body = substr($s, $i + 1, $j - $i - 1);
        if ($q === "'") {
            return [str_replace("''", "'", $body), $j + 1];
        }
        // YAML's double quoted escapes are JSON's and a few more.
        $json = str_replace(['\\/', '\\0', '\\e', '\\ '], ['/', '\\u0000', '\\u001b', ' '], $body);
        $json = (string) preg_replace('/\\\\x([0-9a-fA-F]{2})/', '\\\\u00$1', $json);
        return [(string) json_decode("\"{$json}\"", false, 2, JSON_THROW_ON_ERROR), $j + 1];
    }

    private static function skipSpaces(string $s, int $i): int
    {
        return $i + strspn($s, ' ', $i);
    }

    /** @return array{0: mixed, 1: int} one flow value starting at `$i`, and the index after it */
    private function flowValue(string $s, int $i): array
    {
        $i = self::skipSpaces($s, $i);
        $c = $s[$i] ?? '';
        if ($c === '[' || $c === '{') {
            $close = $c === '[' ? ']' : '}';
            $out = [];
            $i++;
            for (;;) {
                $i = self::skipSpaces($s, $i);
                if (($s[$i] ?? '') === $close) {
                    return [$out, $i + 1];
                }
                if ($c === '[') {
                    [$value, $i] = $this->flowValue($s, $i);
                    $out[] = $value;
                } else {
                    if ($s[$i] === '"' || $s[$i] === "'") {
                        [$key, $i] = $this->quoted($s, $i);
                    } else {
                        $n = strcspn($s, ':,}', $i);
                        $key = trim(substr($s, $i, $n));
                        $i += $n;
                    }
                    $i = self::skipSpaces($s, $i);
                    if (($s[$i] ?? '') !== ':') {
                        throw $this->fail('bad flow mapping');
                    }
                    [$value, $i] = $this->flowValue($s, $i + 1);
                    $out[$key] = $value;
                }
                $i = self::skipSpaces($s, $i);
                if (($s[$i] ?? '') === ',') {
                    $i++;
                } elseif (($s[$i] ?? '') !== $close) {
                    throw $this->fail('bad flow collection');
                }
            }
        }
        if ($c === '"' || $c === "'") {
            return $this->quoted($s, $i);
        }
        $n = strcspn($s, ',]}', $i);
        return [$this->plainScalar(substr($s, $i, $n)), $i + $n];
    }

    /** The value after `key:` or `- `; may read more lines of a scalar or collection. */
    private function inlineValue(string $rest, int $ownIndent): mixed
    {
        if ($rest === '') {
            return self::NONE;
        }
        if ($rest[0] === '|' || $rest[0] === '>') {
            return $this->blockScalar($rest, $ownIndent);
        }
        if (str_contains('[{"\'', $rest[0])) {
            $text = $rest;
            for (;;) {
                try {
                    [$value, $end] = $this->flowValue($text, 0);
                    if (trim(substr($text, $end)) !== '') {
                        throw $this->fail('trailing text after value');
                    }
                    return $value;
                } catch (\RuntimeException | \JsonException $e) {
                    // Flow collections and quoted scalars may span lines.
                    if ($this->pos >= count($this->lines) || $this->indentOf($this->lines[$this->pos]['src']) <= $ownIndent) {
                        throw $e;
                    }
                    $last = substr($text, -1);
                    $text .= ($last === '[' || $last === '{' ? '' : ' ') . trim($this->lines[$this->pos]['text']);
                    $this->pos++;
                }
            }
        }
        $s = $rest;
        while ($this->pos < count($this->lines)) {
            $text = $this->lines[$this->pos]['text'];
            if (trim($text) === '' || $this->indentOf($text) <= $ownIndent) {
                break;
            }
            $s .= ' ' . trim($text);
            $this->pos++;
        }
        return $this->plainScalar($s);
    }

    private function blockScalar(string $header, int $parentIndent): string
    {
        if (preg_match('/\A([|>])([+-]?)\z/', $header, $m) !== 1) {
            throw $this->fail("unsupported block scalar header {$header}");
        }
        [, $style, $chomp] = $m;
        $body = [];
        $indent = -1;
        while ($this->pos < count($this->lines)) {
            $src = $this->lines[$this->pos]['src'];
            if (trim($src) === '') {
                $body[] = '';
                $this->pos++;
                continue;
            }
            $n = $this->indentOf($src);
            if ($n <= $parentIndent) {
                break;
            }
            if ($indent === -1) {
                $indent = $n;
            }
            if ($n < $indent) {
                break;
            }
            $body[] = substr($src, $indent);
            $this->pos++;
        }
        // Trailing blank lines belong to chomping, not to the next node.
        $trailing = 0;
        while ($body !== [] && $body[count($body) - 1] === '') {
            array_pop($body);
            $trailing++;
        }
        if ($body === []) {
            return '';
        }
        if ($style === '|') {
            $out = implode("\n", $body);
        } else {
            $out = $body[0];
            for ($k = 1, $count = count($body); $k < $count; $k++) {
                $line = $body[$k];
                $previous = $body[$k - 1];
                if ($line === '') {
                    $out .= "\n";
                } elseif ($previous === '') {
                    $out .= $line;
                } elseif (ctype_space($line[0]) || ctype_space($previous[0])) {
                    $out .= "\n" . $line;
                } else {
                    $out .= ' ' . $line;
                }
            }
        }
        return match ($chomp) {
            '-' => $out,
            '+' => $out . str_repeat("\n", $trailing + 1),
            default => $out . "\n",
        };
    }
}
