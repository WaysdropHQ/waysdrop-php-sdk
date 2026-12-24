<?php

declare(strict_types=1);

namespace Waysdrop\Internal;

/**
 * Holds a key or secret, or something that carries one, so that it never shows when the
 * object that owns it is printed, dumped, exported, cast to an array or serialised.
 * The value lives in a static `WeakMap`, not on any object: `var_dump`, `print_r`,
 * `var_export`, `json_encode`, `(array)` and dumpers built on them find nothing here.
 *
 * @template T
 *
 * @internal
 */
final class Hidden
{
    /** @var \WeakMap<object, mixed>|null */
    private static ?\WeakMap $values = null;

    /** @param T $value */
    public function __construct(#[\SensitiveParameter] mixed $value)
    {
        self::$values ??= new \WeakMap();
        self::$values[$this] = $value;
        // Stack traces show what a parameter holds now.
        $value = null;
    }

    /** @return T */
    public function value(): mixed
    {
        return self::$values[$this];
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['value' => '[hidden]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('A Waysdrop client holds your key and cannot be serialised. Make a new one where you need it.');
    }

    public function __clone()
    {
        throw new \LogicException('A hidden value cannot be copied.');
    }
}
