<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Document;

use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use chrisjenkinson\StructuredDocumentParser\Value\JsonValue;
use InvalidArgumentException;

final readonly class Document
{
    public function __construct(
        public NodeInterface $root,
        public JsonMap $metadata = new JsonMap(),
        public JsonMap $sources = new JsonMap(),
    ) {
        $this->validate();
    }

    public function validate(): void
    {
        foreach ($this->sources as $id => $descriptor) {
            $path = JsonValue::path('/sources', $id);
            JsonValue::name($id, $path);
            if (!$descriptor instanceof JsonMap) {
                throw new InvalidArgumentException($path . ': expected a source descriptor object');
            }
        }
        Tree::validate($this->root, $this->sources);
    }
}
