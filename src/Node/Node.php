<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Node;

use chrisjenkinson\StructuredDocumentParser\Document\SourceReference;
use chrisjenkinson\StructuredDocumentParser\Document\Tree;
use chrisjenkinson\StructuredDocumentParser\Value\JsonList;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use chrisjenkinson\StructuredDocumentParser\Value\JsonValue;
use Generator;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;
use SplObjectStorage;
use UnexpectedValueException;

class Node implements NodeInterface
{
    private JsonMap $attributes;
    /** @var array<int, Child<NodeInterface>> */
    private array $children = [];
    /** @var list<SourceReference> */
    private array $sources = [];
    private bool $splicing = false;

    /** @param array<array-key, mixed>|JsonMap $attributes */
    public function __construct(private readonly string $type, array|JsonMap $attributes = [])
    {
        JsonValue::name($type, '/type');
        $this->attributes = $attributes instanceof JsonMap ? $attributes : new JsonMap($attributes, '/attributes');
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getAttributes(): JsonMap
    {
        return $this->attributes;
    }

    public function hasAttribute(string $name): bool
    {
        return $this->attributes->has($name);
    }

    public function getAttribute(string $name): string|int|float|bool|JsonList|JsonMap|null
    {
        return $this->attributes->get($name);
    }

    public function setAttribute(string $name, string|int|float|bool|JsonList|JsonMap|null $value): void
    {
        $this->attributes = $this->attributes->with($name, $value);
    }

    public function removeAttribute(string $name): void
    {
        $this->attributes = $this->attributes->without($name);
    }

    public function getString(string $name): string
    {
        $value = $this->getAttribute($name);

        return is_string($value) ? $value : throw new UnexpectedValueException($name . ': expected string');
    }

    public function getInt(string $name): int
    {
        $value = $this->getAttribute($name);

        return is_int($value) ? $value : throw new UnexpectedValueException($name . ': expected int');
    }

    public function getFloat(string $name): float
    {
        $value = $this->getAttribute($name);

        return is_float($value) ? $value : throw new UnexpectedValueException($name . ': expected float');
    }

    public function getBool(string $name): bool
    {
        $value = $this->getAttribute($name);

        return is_bool($value) ? $value : throw new UnexpectedValueException($name . ': expected bool');
    }

    public function getChildren(): Generator
    {
        yield from $this->children;
    }

    public function countChildren(): int
    {
        return count($this->children);
    }

    public function appendChild(NodeInterface $node, ?string $role = null): Child
    {
        $this->assertEditable();
        $child            = new Child($node, $role);
        $this->children[] = $child;

        return $child;
    }

    public function replaceChild(Child $child, NodeInterface $replacement): Child
    {
        $this->assertEditable();
        $index                  = $this->indexOf($child);
        $relationship           = new Child($replacement, $child->role);
        $this->children[$index] = $relationship;

        return $relationship;
    }

    public function removeChild(Child $child): void
    {
        $this->assertEditable();
        array_splice($this->children, $this->indexOf($child), 1);
    }

    public function spliceChildren(int $offset, int $length, iterable $replacement = []): void
    {
        $this->assertEditable();
        if ($offset < 0 || $length < 0 || $offset > $this->countChildren() - $length) {
            throw new OutOfBoundsException('Invalid child range.');
        }
        $this->splicing = true;
        try {
            $items = [];
            foreach ($replacement as $value) {
                $child = self::requireChild($value);
                // Avoid copying the unchanged prefix of a transformed sequence.
                if ([] === $items && $length > 0 && $child === $this->children[$offset]) {
                    ++$offset;
                    --$length;
                    continue;
                }
                $items[] = $child;
            }
            if (0 === $offset && $length === $this->countChildren()) {
                $this->children = $items;
            } elseif (0 !== $length || [] !== $items) {
                array_splice($this->children, $offset, $length, $items);
            }
        } finally {
            $this->splicing = false;
        }
    }

    /**
     * @template T of NodeInterface
     *
     * @param class-string<T> $class
     *
     * @return Generator<int, T>
     */
    public function descendantsOfType(string $class): Generator
    {
        foreach ($this->descendants() as $node) {
            if ($node instanceof $class) {
                yield $node;
            }
        }
    }

    /** @return Generator<int, NodeInterface> */
    public function descendants(?string $type = null): Generator
    {
        /** @var SplObjectStorage<NodeInterface, null> $seen */
        $seen        = new SplObjectStorage();
        $seen[$this] = null;
        foreach (self::walk($this, $seen) as $node) {
            if (null === $type || $node->getType() === $type) {
                yield $node;
            }
        }
    }

    public function getSourceReferences(): Generator
    {
        yield from $this->sources;
    }

    public function addSourceReference(SourceReference $reference): void
    {
        $this->sources[] = $reference;
    }

    /**
     * @param SplObjectStorage<NodeInterface, null> $seen
     *
     * @return Generator<int, NodeInterface>
     */
    private static function walk(NodeInterface $parent, SplObjectStorage $seen): Generator
    {
        foreach ($parent->getChildren() as $child) {
            if (isset($seen[$child->node])) {
                throw new InvalidArgumentException('Cycle or shared descendant.');
            }
            $seen[$child->node] = null;
            yield $child->node;
            yield from self::walk($child->node, $seen);
        }
    }

    /** @return Child<NodeInterface> */
    private static function requireChild(mixed $value): Child
    {
        // PHP does not enforce element types on caller-supplied iterables.
        return $value instanceof Child ? $value : throw new InvalidArgumentException('Expected a Child relationship.');
    }

    /** @param Child<NodeInterface> $child */
    private function indexOf(Child $child): int
    {
        $index = array_search($child, $this->children, true);
        if (false === $index) {
            throw new OutOfBoundsException('Stale or foreign child relationship.');
        }

        return $index;
    }

    private function assertEditable(): void
    {
        if ($this->splicing) {
            throw new LogicException('Cannot change children during a splice.');
        }
        Tree::assertEditable($this);
    }
}
