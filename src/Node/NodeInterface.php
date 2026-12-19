<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Node;

use chrisjenkinson\StructuredDocumentParser\Document\SourceReference;
use chrisjenkinson\StructuredDocumentParser\Value\JsonList;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use Generator;

interface NodeInterface
{
    public function getType(): string;

    public function getAttributes(): JsonMap;

    public function hasAttribute(string $name): bool;

    public function getAttribute(string $name): string|int|float|bool|JsonList|JsonMap|null;

    public function setAttribute(string $name, string|int|float|bool|JsonList|JsonMap|null $value): void;

    public function removeAttribute(string $name): void;

    /** @return Generator<int, Child<NodeInterface>> */
    public function getChildren(): Generator;

    public function countChildren(): int;

    /**
     * @template T of NodeInterface
     *
     * @param T $node
     *
     * @return Child<T>
     */
    public function appendChild(NodeInterface $node, ?string $role = null): Child;

    /**
     * @template T of NodeInterface
     *
     * @param Child<NodeInterface> $child
     * @param T                    $replacement
     *
     * @return Child<T>
     */
    public function replaceChild(Child $child, NodeInterface $replacement): Child;

    /** @param Child<NodeInterface> $child */
    public function removeChild(Child $child): void;

    /** @param iterable<Child<NodeInterface>> $replacement */
    public function spliceChildren(int $offset, int $length, iterable $replacement = []): void;

    /** @return Generator<int, SourceReference> */
    public function getSourceReferences(): Generator;

    public function addSourceReference(SourceReference $reference): void;
}
