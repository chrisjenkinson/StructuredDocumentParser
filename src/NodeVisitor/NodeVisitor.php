<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\NodeVisitor;

use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\TraversalContext;

interface NodeVisitor
{
    public function enterNode(NodeInterface $node, TraversalContext $context): void;

    public function leaveNode(NodeInterface $node, TraversalContext $context): void;
}
