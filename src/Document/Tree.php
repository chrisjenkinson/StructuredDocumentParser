<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Document;

use chrisjenkinson\StructuredDocumentParser\Node\Child;
use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use chrisjenkinson\StructuredDocumentParser\Value\JsonValue;
use Closure;
use InvalidArgumentException;
use LogicException;
use SplObjectStorage;

/** @internal */
final class Tree
{
    /** @var list<SplObjectStorage<NodeInterface, null>> */
    private static array $traversals = [];

    public static function validate(NodeInterface $root, ?JsonMap $sources = null): void
    {
        /** @var SplObjectStorage<NodeInterface, null> $nodes */
        $nodes = new SplObjectStorage();
        self::inspect($root, $sources, $nodes, '/root');
    }

    /** @param Closure(): NodeInterface $callback */
    public static function duringTraversal(NodeInterface $root, Closure $callback): NodeInterface
    {
        /** @var SplObjectStorage<NodeInterface, null> $nodes */
        $nodes = new SplObjectStorage();
        self::inspect($root, null, $nodes, '/root');
        self::$traversals[] = $nodes;
        try {
            return $callback();
        } finally {
            array_pop(self::$traversals);
        }
    }

    public static function assertEditable(NodeInterface $node): void
    {
        foreach (self::$traversals as $nodes) {
            if (isset($nodes[$node])) {
                throw new LogicException('Use a transformer to change children during traversal.');
            }
        }
    }

    /** @param iterable<Child<NodeInterface>> $children */
    public static function rewriteChildren(NodeInterface $parent, iterable $children): void
    {
        $nodes = self::$traversals[array_key_last(self::$traversals)] ?? null;
        if (null === $nodes || !isset($nodes[$parent])) {
            throw new LogicException('Only a traversed parent can be rewritten.');
        }
        // The parent guards against re-entry while it consumes the replacement.
        unset($nodes[$parent]);
        try {
            $parent->spliceChildren(0, $parent->countChildren(), $children);
        } finally {
            $nodes[$parent] = null;
        }
    }

    /** @param SplObjectStorage<NodeInterface, null> $seen */
    private static function inspect(NodeInterface $node, ?JsonMap $sources, SplObjectStorage $seen, string $path): void
    {
        if (isset($seen[$node])) {
            throw new InvalidArgumentException($path . ': cycle or shared node');
        }
        $seen[$node] = null;
        JsonValue::name($node->getType(), $path . '/type');
        if (null !== $sources) {
            foreach ($node->getSourceReferences() as $index => $reference) {
                if (!$sources->has($reference->source)) {
                    throw new InvalidArgumentException($path . '/sources/' . $index . '/source: unknown source ' . $reference->source);
                }
            }
        }
        foreach ($node->getChildren() as $index => $child) {
            self::inspect($child->node, $sources, $seen, $path . '/children/' . $index . '/node');
        }
    }
}
