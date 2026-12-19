<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\NodeTraverser;

use chrisjenkinson\StructuredDocumentParser\Node\Child;
use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use Generator;

interface SequenceTransformer
{
    /**
     * @param iterable<Child<NodeInterface>> $children
     *
     * @return Generator<int, Child<NodeInterface>>
     */
    public function transformChildren(NodeInterface $parent, iterable $children, TraversalContext $context): Generator;
}
