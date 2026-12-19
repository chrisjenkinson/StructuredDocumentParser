<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Serialization;

use chrisjenkinson\StructuredDocumentParser\Document\Document;
use chrisjenkinson\StructuredDocumentParser\Document\SourceReference;
use chrisjenkinson\StructuredDocumentParser\Node\Node;
use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use chrisjenkinson\StructuredDocumentParser\Value\JsonValue;
use InvalidArgumentException;
use JsonException;
use stdClass;
use Throwable;

final class DocumentSerializer
{
    public function serialize(Document $document): string
    {
        $document->validate();
        $payload = [
            'version'  => 1,
            'metadata' => $document->metadata,
            'sources'  => $document->sources,
            'root'     => $this->exportNode($document->root),
        ];

        try {
            return json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Unable to serialize document at /: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function deserialize(string $json, ?NodeRegistry $registry = null): Document
    {
        try {
            $value = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
            // PHP otherwise silently rounds integer literals outside its native range.
            if (preg_match('/[0-9]{' . strlen((string) PHP_INT_MAX) . ',}/', $json)) {
                $this->rejectOverflowIntegers($value, json_decode($json, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING), '');
            }
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Invalid JSON at /: ' . $exception->getMessage(), 0, $exception);
        }
        $envelope = $this->object($value, '', ['version', 'metadata', 'sources', 'root']);
        if (1 !== $envelope->version) {
            $this->fail('/version', 'Unsupported document version');
        }
        $metadata = $this->jsonMap($envelope->metadata, '/metadata');
        $sources  = $this->jsonMap($envelope->sources, '/sources');
        $root     = $this->restoreNode($envelope->root, '/root', $registry);

        return new Document($root, $metadata, $sources);
    }

    /** @return array{type: string, attributes: JsonMap, children: list<array{role?: string, node: array<string, mixed>}>, sources?: list<array{source: string, locator: JsonMap}>} */
    private function exportNode(NodeInterface $node): array
    {
        $children = [];
        foreach ($node->getChildren() as $child) {
            $entry = [];
            if (null !== $child->role) {
                $entry['role'] = $child->role;
            }
            $entry['node'] = $this->exportNode($child->node);
            $children[]    = $entry;
        }
        $sources = [];
        foreach ($node->getSourceReferences() as $reference) {
            $sources[] = ['source' => $reference->source, 'locator' => $reference->locator];
        }
        $result = [
            'type'       => $node->getType(),
            'attributes' => $node->getAttributes(),
            'children'   => $children,
        ];
        if ([] !== $sources) {
            $result['sources'] = $sources;
        }

        return $result;
    }

    private function restoreNode(mixed $value, string $path, ?NodeRegistry $registry): NodeInterface
    {
        $object = $this->object($value, $path, ['type', 'attributes', 'children'], ['sources']);
        if (!is_string($object->type) || '' === $object->type) {
            $this->fail($path . '/type', 'Expected a non-empty string');
        }
        $attributes = $this->jsonMap($object->attributes, $path . '/attributes');
        if (!is_array($object->children)) {
            $this->fail($path . '/children', 'Expected an array');
        }
        $node = $this->createNode($object->type, $attributes, $registry, $path);
        if (property_exists($object, 'sources')) {
            if (!is_array($object->sources)) {
                $this->fail($path . '/sources', 'Expected an array');
            }
            foreach ($object->sources as $index => $value) {
                $refPath = $path . '/sources/' . $index;
                $ref     = $this->object($value, $refPath, ['source', 'locator']);
                if (!is_string($ref->source) || '' === $ref->source) {
                    $this->fail($refPath . '/source', 'Expected a non-empty source identifier');
                }
                $node->addSourceReference(new SourceReference($ref->source, $this->jsonMap($ref->locator, $refPath . '/locator')));
            }
        }
        foreach ($object->children as $index => $entry) {
            $childPath = $path . '/children/' . $index;
            $child     = $this->object($entry, $childPath, ['node'], ['role']);
            $role      = null;
            if (property_exists($child, 'role')) {
                $role = $child->role;
                if (!is_string($role) || '' === $role) {
                    $this->fail($childPath . '/role', 'Expected a non-empty string');
                }
            }
            $node->appendChild($this->restoreNode($child->node, $childPath . '/node', $registry), $role);
        }

        return $node;
    }

    private function createNode(string $type, JsonMap $attributes, ?NodeRegistry $registry, string $path): NodeInterface
    {
        $factory = $registry?->lookup($type);
        if (null === $factory) {
            return new Node($type, $attributes);
        }
        try {
            $node = $factory->create($type, $attributes);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('Node factory failed at ' . $path . '/type: ' . $exception->getMessage(), 0, $exception);
        }
        if ($node->getType() !== $type) {
            $this->fail($path . '/type', 'Factory returned a node with a different type');
        }
        if (!$node->getAttributes()->equals($attributes)) {
            $this->fail($path . '/attributes', 'Factory returned different attributes');
        }
        if (0 !== $node->countChildren()) {
            $this->fail($path . '/children', 'Factory must return a node without children');
        }
        if ($node->getSourceReferences()->valid()) {
            $this->fail($path . '/sources', 'Factory must return a node without source references');
        }

        return $node;
    }

    private function jsonMap(mixed $value, string $path): JsonMap
    {
        if (!$value instanceof stdClass) {
            $this->fail($path, 'Expected an object');
        }

        return new JsonMap((array) $value, $path);
    }

    /**
     * @param list<string> $required
     * @param list<string> $optional
     */
    private function object(mixed $value, string $path, array $required, array $optional = []): stdClass
    {
        if (!$value instanceof stdClass) {
            $this->fail('' === $path ? '/' : $path, 'Expected an object');
        }
        foreach ($required as $key) {
            if (!property_exists($value, $key)) {
                $this->fail($path . '/' . $key, 'Required field is missing');
            }
        }
        foreach ((array) $value as $field => $_) {
            if (!in_array($field, $required, true) && !in_array($field, $optional, true)) {
                $this->fail(JsonValue::path($path, (string) $field), 'Unexpected field');
            }
        }

        return $value;
    }

    private function rejectOverflowIntegers(mixed $normal, mixed $big, string $path): void
    {
        if (is_float($normal) && is_string($big)) {
            $this->fail($path, 'Integer is outside the supported range');
        }
        if ($normal instanceof stdClass && $big instanceof stdClass) {
            foreach ((array) $normal as $key => $item) {
                $this->rejectOverflowIntegers($item, $big->{$key}, JsonValue::path($path, (string) $key));
            }
        } elseif (is_array($normal) && is_array($big)) {
            foreach ($normal as $index => $item) {
                $this->rejectOverflowIntegers($item, $big[$index], $path . '/' . $index);
            }
        }
    }

    private function fail(string $path, string $message): never
    {
        throw new InvalidArgumentException($message . ' at ' . $path);
    }
}
