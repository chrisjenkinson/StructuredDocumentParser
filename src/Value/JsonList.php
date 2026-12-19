<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Value;

use Generator;
use InvalidArgumentException;
use IteratorAggregate;
use JsonSerializable;

/** @implements IteratorAggregate<int, string|int|float|bool|JsonList|JsonMap|null> */
final readonly class JsonList implements IteratorAggregate, JsonSerializable
{
    /** @var list<string|int|float|bool|JsonList|JsonMap|null> */
    private array $values;

    /** @param array<array-key, mixed> $values */
    public function __construct(array $values = [], string $path = '', int $depth = 0)
    {
        if (!array_is_list($values)) {
            throw new InvalidArgumentException($path . ': expected a list');
        }
        $items = [];
        foreach ($values as $index => $value) {
            $items[] = JsonValue::normalize($value, $path . '/' . $index, $depth);
        }
        $this->values = $items;
    }

    public function equals(self $other): bool
    {
        if (count($this->values) !== count($other->values)) {
            return false;
        }
        foreach ($this->values as $index => $value) {
            if (!JsonValue::equal($value, $other->values[$index])) {
                return false;
            }
        }

        return true;
    }

    /** @return Generator<int, string|int|float|bool|JsonList|JsonMap|null> */
    public function getIterator(): Generator
    {
        yield from $this->values;
    }

    /** @return list<string|int|float|bool|JsonList|JsonMap|null> */
    public function jsonSerialize(): array
    {
        return $this->values;
    }
}
