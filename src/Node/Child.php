<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Node;

use chrisjenkinson\StructuredDocumentParser\Value\JsonValue;

/** @template-covariant TNode of NodeInterface */
final readonly class Child
{
    /** @param TNode $node */
    public function __construct(public NodeInterface $node, public ?string $role = null)
    {
        if (null !== $role) {
            JsonValue::name($role, '/role');
        }
    }
}
