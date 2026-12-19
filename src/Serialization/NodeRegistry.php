<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Serialization;

use chrisjenkinson\StructuredDocumentParser\Value\JsonValue;
use InvalidArgumentException;

final class NodeRegistry
{
    /** @var array<string, NodeFactory> */
    private array $factories = [];

    public function register(string $type, NodeFactory $factory): void
    {
        JsonValue::name($type, '/type');
        if (array_key_exists($type, $this->factories)) {
            throw new InvalidArgumentException(sprintf('Factory already registered for node type at /type: %s', $type));
        }
        $this->factories[$type] = $factory;
    }

    public function lookup(string $type): ?NodeFactory
    {
        return $this->factories[$type] ?? null;
    }
}
