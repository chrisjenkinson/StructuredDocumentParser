<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\NodeTraverser;

use chrisjenkinson\StructuredDocumentParser\Document\Document;
use chrisjenkinson\StructuredDocumentParser\Document\Tree;
use chrisjenkinson\StructuredDocumentParser\Node\Child;
use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\NodeVisitor\NodeVisitor;
use Generator;
use InvalidArgumentException;

final class NodeTraverser
{
    public function traverse(NodeInterface $root, NodeVisitor|NodeTransformer|SequenceTransformer $pass): NodeInterface
    {
        $result = $this->run($root, $pass);
        Tree::validate($result);

        return $result;
    }

    public function traverseDocument(Document $document, NodeVisitor|NodeTransformer|SequenceTransformer $pass): Document
    {
        return new Document($this->run($document->root, $pass), $document->metadata, $document->sources);
    }

    private function run(NodeInterface $root, NodeVisitor|NodeTransformer|SequenceTransformer $pass): NodeInterface
    {
        return Tree::duringTraversal($root, function () use ($root, $pass): NodeInterface {
            $context = new TraversalContext();
            $this->walk($root, $context, $pass);
            if (!$pass instanceof NodeTransformer) {
                return $root;
            }

            return $this->singleRoot($pass->transform($root, $context));
        });
    }

    /** @param iterable<mixed> $nodes */
    private function singleRoot(iterable $nodes): NodeInterface
    {
        $result = null;
        foreach ($nodes as $node) {
            if (null !== $result || !$node instanceof NodeInterface) {
                throw new InvalidArgumentException('A root transformation must yield exactly one node');
            }
            $result = $node;
        }

        return $result ?? throw new InvalidArgumentException('A root transformation must yield exactly one node');
    }

    private function walk(NodeInterface $node, TraversalContext $context, NodeVisitor|NodeTransformer|SequenceTransformer $pass): void
    {
        if ($pass instanceof NodeTransformer) {
            if ($node->countChildren() > 0) {
                Tree::rewriteChildren($node, $this->rewriteChildren($node, $context, $pass));
            }

            return;
        }

        if ($pass instanceof NodeVisitor) {
            $pass->enterNode($node, $context);
        }
        foreach ($node->getChildren() as $index => $child) {
            $this->walk($child->node, $context->child($node, $child->role, $index), $pass);
        }
        if ($pass instanceof NodeVisitor) {
            $pass->leaveNode($node, $context);
        } else {
            Tree::rewriteChildren($node, $pass->transformChildren($node, $node->getChildren(), $context));
        }
    }

    /** @return Generator<int, Child<NodeInterface>> */
    private function rewriteChildren(NodeInterface $parent, TraversalContext $context, NodeTransformer $pass): Generator
    {
        foreach ($parent->getChildren() as $index => $child) {
            $childContext = $context->child($parent, $child->role, $index);
            $this->walk($child->node, $childContext, $pass);
            foreach ($pass->transform($child->node, $childContext) as $replacement) {
                yield $replacement === $child->node ? $child : new Child($replacement, $child->role);
            }
        }
    }
}
