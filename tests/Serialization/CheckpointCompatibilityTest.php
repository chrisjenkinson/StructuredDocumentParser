<?php

declare(strict_types=1);

namespace Test\Serialization;

use chrisjenkinson\StructuredDocumentParser\Serialization\DocumentSerializer;
use chrisjenkinson\StructuredDocumentParser\Value\JsonList;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use PHPUnit\Framework\TestCase;

final class CheckpointCompatibilityTest extends TestCase
{
    public function testRestoresPortableNotesCheckpoint(): void
    {
        $path = __DIR__ . '/fixtures/v1/notes.json';
        $json = file_get_contents($path);
        self::assertNotFalse($json);

        $serializer = new DocumentSerializer();
        $document   = $serializer->deserialize($json);
        $children   = iterator_to_array($document->root->getChildren());

        self::assertSame(['line', 'line'], array_map(static fn ($child): ?string => $child->role, $children));
        self::assertSame('Notes:', $children[0]->node->getAttribute('text'));
        self::assertSame('Keep the original formatting.', $children[1]->node->getAttribute('text'));
        self::assertSame('en-NZ', $document->metadata->get('language'));
        $source = $document->sources->get('text');
        self::assertInstanceOf(JsonMap::class, $source);
        self::assertSame('text/plain', $source->get('mediaType'));
        self::assertSame('notes.txt', $source->get('uri'));
        $references = iterator_to_array($children[0]->node->getSourceReferences());
        self::assertCount(1, $references);
        self::assertSame('text', $references[0]->source);
        self::assertTrue($references[0]->locator->equals(new JsonMap(['unit' => 'byte', 'start' => 0, 'end' => 6])));
        self::assertCount(0, iterator_to_array($children[1]->node->getSourceReferences()));
        self::assertJsonStringEqualsJsonString($json, $serializer->serialize($document));
    }

    public function testRestoresPortableValuesCheckpoint(): void
    {
        $path = __DIR__ . '/fixtures/v1/values.json';
        $json = file_get_contents($path);
        self::assertNotFalse($json);

        $serializer = new DocumentSerializer();
        $document   = $serializer->deserialize($json);
        $children   = iterator_to_array($document->root->getChildren());

        self::assertCount(1, $children);
        self::assertNull($children[0]->role);
        $attributes = $children[0]->node->getAttributes();
        self::assertTrue($attributes->equals(new JsonMap([
            'emptyList'     => new JsonList(),
            'emptyObject'   => new JsonMap(),
            'numericKeyMap' => new JsonMap(['0' => 'zero', '2' => 'two']),
            'nested'        => [null, true, 1, 1.0],
        ])));
        self::assertCount(0, iterator_to_array($children[0]->node->getSourceReferences()));
        self::assertJsonStringEqualsJsonString($json, $serializer->serialize($document));
    }
}
