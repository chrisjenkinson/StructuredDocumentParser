<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Serialization;

use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;

interface NodeFactory
{
    public function create(string $type, JsonMap $attributes): NodeInterface;
}
