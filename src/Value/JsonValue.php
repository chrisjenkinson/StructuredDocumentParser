<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Value;

use InvalidArgumentException;
use stdClass;

/** @internal */
final class JsonValue
{
    public static function name(string $value, string $path): void
    {
        if ('' === $value || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException($path . ': expected a non-empty UTF-8 string');
        }
    }

    public static function path(string $parent, string $key): string
    {
        if (!mb_check_encoding($key, 'UTF-8') || str_starts_with($key, "\0")) {
            throw new InvalidArgumentException($parent . ': invalid JSON object key');
        }

        return $parent . '/' . str_replace(['~', '/'], ['~0', '~1'], $key);
    }

    public static function normalize(mixed $value, string $path, int $depth = 0): string|int|float|bool|JsonList|JsonMap|null
    {
        if (is_array($value) || $value instanceof stdClass) {
            // Bound recursive PHP input as well as deeply nested external data.
            if ($depth >= 512) {
                throw new InvalidArgumentException($path . ': nesting limit exceeded');
            }

            return is_array($value) && array_is_list($value)
                ? new JsonList($value, $path, $depth + 1)
                : new JsonMap((array) $value, $path, $depth + 1);
        }

        if (null === $value || is_bool($value) || is_int($value)
            || (is_string($value) && mb_check_encoding($value, 'UTF-8'))
            || (is_float($value) && is_finite($value))
            || $value instanceof JsonList || $value instanceof JsonMap) {
            return $value;
        }

        throw new InvalidArgumentException($path . ': invalid JSON value of type ' . get_debug_type($value));
    }

    public static function equal(string|int|float|bool|JsonList|JsonMap|null $left, string|int|float|bool|JsonList|JsonMap|null $right): bool
    {
        return $left === $right
            || ($left instanceof JsonMap && $right instanceof JsonMap && $left->equals($right))
            || ($left instanceof JsonList && $right instanceof JsonList && $left->equals($right));
    }
}
