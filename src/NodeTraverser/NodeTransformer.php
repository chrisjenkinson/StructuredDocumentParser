<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\NodeTraverser;

use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use Generator;

interface NodeTransformer
{
    /** @return Generator<int, NodeInterface> */
    public function transform(NodeInterface $node, TraversalContext $context): Generator;
}
