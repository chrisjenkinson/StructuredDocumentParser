<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\NodeTraverser;

use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use Generator;

final readonly class TraversalContext
{
    public function __construct(
        public ?NodeInterface $parent = null,
        public ?string $role = null,
        public ?int $index = null,
        private ?self $parentContext = null,
    ) {
    }

    /** @return Generator<int, NodeInterface> nearest ancestor first */
    public function getAncestors(): Generator
    {
        if (null !== $this->parent) {
            yield $this->parent;
        }

        $context = $this->parentContext;
        while (null !== $context) {
            if (null !== $context->parent) {
                yield $context->parent;
            }
            $context = $context->parentContext;
        }
    }

    public function child(NodeInterface $parent, ?string $role, int $index): self
    {
        return new self($parent, $role, $index, $this);
    }
}
