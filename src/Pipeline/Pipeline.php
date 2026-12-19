<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Pipeline;

use chrisjenkinson\StructuredDocumentParser\Document\Document;
use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\NodeTransformer;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\NodeTraverser;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\SequenceTransformer;
use chrisjenkinson\StructuredDocumentParser\NodeVisitor\NodeVisitor;

final class Pipeline
{
    /** @var list<NodeVisitor|NodeTransformer|SequenceTransformer|ProcessorInterface<NodeInterface, NodeInterface>> */
    private array $passes = [];

    /** @param iterable<NodeVisitor|NodeTransformer|SequenceTransformer|ProcessorInterface<NodeInterface, NodeInterface>> $passes */
    public function __construct(iterable $passes = [])
    {
        foreach ($passes as $pass) {
            $this->passes[] = $pass;
        }
    }

    public function process(Document $document): Document
    {
        $traverser = new NodeTraverser();
        foreach ($this->passes as $pass) {
            $document = $pass instanceof ProcessorInterface
                ? new Document($pass->process($document->root), $document->metadata, $document->sources)
                : $traverser->traverseDocument($document, $pass);
        }

        return $document;
    }
}
