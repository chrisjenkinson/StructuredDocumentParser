<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Value;

use Generator;
use IteratorAggregate;
use JsonSerializable;
use OutOfBoundsException;
use stdClass;

/**
 * @implements IteratorAggregate<string, string|int|float|bool|JsonList|JsonMap|null>
 */
final class JsonMap implements IteratorAggregate, JsonSerializable
{
    /** @var array<array-key, string|int|float|bool|JsonList|JsonMap|null> */
    private array $values = [];

    /** @param array<array-key, mixed> $values */
    public function __construct(array $values = [], string $path = '', int $depth = 0)
    {
        foreach ($values as $name => $value) {
            $this->values[$name] = JsonValue::normalize($value, JsonValue::path($path, (string) $name), $depth);
        }
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->values);
    }

    public function get(string $name): string|int|float|bool|JsonList|JsonMap|null
    {
        if (!$this->has($name)) {
            throw new OutOfBoundsException('No such key: ' . $name);
        }

        return $this->values[$name];
    }

    public function with(string $name, string|int|float|bool|JsonList|JsonMap|null $value): self
    {
        $copy                = clone $this;
        $copy->values[$name] = JsonValue::normalize($value, JsonValue::path('', $name));

        return $copy;
    }

    public function without(string $name): self
    {
        if (!$this->has($name)) {
            return $this;
        }
        $copy = clone $this;
        unset($copy->values[$name]);

        return $copy;
    }

    public function equals(self $other): bool
    {
        if (count($this->values) !== count($other->values)) {
            return false;
        }
        foreach ($this->values as $key => $value) {
            if (!$other->has((string) $key) || !JsonValue::equal($value, $other->values[$key])) {
                return false;
            }
        }

        return true;
    }

    /** @return Generator<string, string|int|float|bool|JsonList|JsonMap|null> */
    public function getIterator(): Generator
    {
        foreach ($this->values as $key => $value) {
            yield (string) $key => $value;
        }
    }

    public function jsonSerialize(): stdClass
    {
        return (object) $this->values;
    }
}
