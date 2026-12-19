<?php

declare(strict_types=1);

namespace Test\Serialization;

use chrisjenkinson\StructuredDocumentParser\Document\Document;
use chrisjenkinson\StructuredDocumentParser\Document\SourceReference;
use chrisjenkinson\StructuredDocumentParser\Node\Node;
use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\TraversalContext;
use chrisjenkinson\StructuredDocumentParser\NodeVisitor\NodeVisitor;
use chrisjenkinson\StructuredDocumentParser\Pipeline\Pipeline;
use chrisjenkinson\StructuredDocumentParser\Serialization\DocumentSerializer;
use chrisjenkinson\StructuredDocumentParser\Serialization\NodeFactory;
use chrisjenkinson\StructuredDocumentParser\Serialization\NodeRegistry;
use chrisjenkinson\StructuredDocumentParser\Value\JsonList;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use InvalidArgumentException;
use JsonSerializable;
use PHPUnit\Framework\TestCase;

final class DocumentSerializerTest extends TestCase
{
    public function testCheckpointRestoresTypedTreeAndDistinguishesNullAndMissingAttributes(): void
    {
        $root = new Node('root', ['nullable' => null, 'integer' => 1, 'float' => 1.0, 'nested' => new JsonMap(['list' => new JsonList([true, null])])]);
        $root->appendChild(new Node('leaf', ['emptyMap' => new JsonMap(), 'emptyList' => new JsonList()]), 'item');
        $document   = new Document($root);
        $serializer = new DocumentSerializer();
        $json       = $serializer->serialize($document);
        $restored   = $serializer->deserialize($json);

        self::assertSame($json, $serializer->serialize($restored));
        self::assertTrue($restored->root->hasAttribute('nullable'));
        self::assertNull($restored->root->getAttribute('nullable'));
        self::assertFalse($restored->root->hasAttribute('missing'));
        self::assertSame(1, $restored->root->getAttribute('integer'));
        self::assertSame(1.0, $restored->root->getAttribute('float'));
    }

    public function testCheckpointResumesTypedProcessingIndependentlyOfScalarExports(): void
    {
        $serializer = new DocumentSerializer();
        $registry   = new NodeRegistry();
        $registry->register('line', new class implements NodeFactory {
            public function create(string $type, JsonMap $attributes): NodeInterface
            {
                return new TextLine($attributes);
            }
        });
        $root = new Node('document');
        $line = new TextLine(new JsonMap(['text' => 'Notes:']));
        $line->addSourceReference(new SourceReference('text', new JsonMap(['page' => 1])));
        $line->addSourceReference(new SourceReference('text', new JsonMap(['page' => 2])));
        $root->appendChild($line, 'line');
        $root->appendChild(new TextLine(new JsonMap(['text' => 'Body'])), 'line');
        $original = new Document($root, new JsonMap(['language' => 'en']), new JsonMap(['text' => ['uri' => 'notes.txt']]));
        self::assertSame('"Notes:"', json_encode($line));
        $checkpoint = $serializer->serialize($original);
        $generic    = $serializer->deserialize($checkpoint);
        self::assertSame($checkpoint, $serializer->serialize($generic));
        $restored = $serializer->deserialize($checkpoint, $registry);
        self::assertSame($checkpoint, $serializer->serialize($restored));
        $first = $restored->root->getChildren()->current()->node;
        self::assertInstanceOf(TextLine::class, $first);
        $references = iterator_to_array($first->getSourceReferences());
        self::assertSame(2, $references[1]->locator->get('page'));

        $pipeline = new Pipeline([new class implements NodeVisitor {
            public function enterNode(NodeInterface $node, TraversalContext $context): void
            {
                if ($node instanceof TextLine && 'line' === $context->role) {
                    $node->setAttribute('length', strlen($node->getString('text')));
                }
            }

            public function leaveNode(NodeInterface $node, TraversalContext $context): void
            {
            }
        }]);
        $result = $pipeline->process($restored);
        self::assertSame(6, $first->getInt('length'));
        self::assertSame($serializer->serialize($pipeline->process($original)), $serializer->serialize($result));
    }

    public function testRejectsMismatchedFactoryResult(): void
    {
        $serializer = new DocumentSerializer();

        $badRegistry = new NodeRegistry();
        $badRegistry->register('typed', new class implements NodeFactory {
            public function create(string $type, JsonMap $attributes): NodeInterface
            {
                return new Node('wrong');
            }
        });
        $this->expectException(InvalidArgumentException::class);
        $serializer->deserialize('{"version":1,"metadata":{},"sources":{},"root":{"type":"typed","attributes":{},"children":[]}}', $badRegistry);
    }

    public function testMalformedStructuralFieldsAndExplicitNullRoleAreRejectedWithPath(): void
    {
        $serializer = new DocumentSerializer();
        foreach ([
            '/unexpected'           => '{"version":1,"metadata":{},"sources":{},"unexpected":true,"root":{}}',
            '/version'              => '{"version":2,"metadata":{},"sources":{},"root":{}}',
            '/metadata'             => '{"version":1,"sources":{},"root":{}}',
            '/root/attributes'      => '{"version":1,"metadata":{},"sources":{},"root":{"type":"x","attributes":[],"children":[]}}',
            '/root/children'        => '{"version":1,"metadata":{},"sources":{},"root":{"type":"x","attributes":{},"children":{}}}',
            '/root/children/0/role' => '{"version":1,"metadata":{},"sources":{},"root":{"type":"x","attributes":{},"children":[{"role":null,"node":{"type":"y","attributes":{},"children":[]}}]}}',
        ] as $path => $json) {
            try {
                $serializer->deserialize($json);
                self::fail('Malformed checkpoint should be rejected');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString($path, $exception->getMessage());
            }
        }
    }

    public function testFactoryMustStartWithoutChildrenOrReferencesAndRegistryRejectsDuplicateTypes(): void
    {
        $registry = new NodeRegistry();
        $factory  = new class implements NodeFactory {
            public function create(string $type, JsonMap $attributes): NodeInterface
            {
                $node = new Node($type, $attributes);
                $node->appendChild(new Node('existing'));

                return $node;
            }
        };
        $registry->register('x', $factory);
        try {
            $registry->register('x', $factory);
            self::fail('Duplicate type should fail');
        } catch (InvalidArgumentException) {
        }
        $this->expectException(InvalidArgumentException::class);
        (new DocumentSerializer())->deserialize('{"version":1,"metadata":{},"sources":{},"root":{"type":"x","attributes":{},"children":[]}}', $registry);
    }

    public function testFactoryFailureIsNotSilentlyReplacedByAGenericNode(): void
    {
        $registry = new NodeRegistry();
        $registry->register('line', new class implements NodeFactory {
            public function create(string $type, JsonMap $attributes): NodeInterface
            {
                throw new InvalidArgumentException('Missing text');
            }
        });
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('/root/type: Missing text');
        (new DocumentSerializer())->deserialize('{"version":1,"metadata":{},"sources":{},"root":{"type":"line","attributes":{},"children":[]}}', $registry);
    }

    public function testRejectsDanglingSourceReferenceAtItsStructuralPath(): void
    {
        $json = '{"version":1,"metadata":{},"sources":{},"root":{"type":"x","attributes":{},"children":[],"sources":[{"source":"missing","locator":{}}]}}';
        try {
            (new DocumentSerializer())->deserialize($json);
            self::fail('Dangling source reference should fail');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('/root/sources/0/source', $exception->getMessage());
        }
    }

    public function testRejectsIntegerOutsidePhpRangeRatherThanAcceptingOverflow(): void
    {
        $json = '{"version":1,"metadata":{},"sources":{},"root":{"type":"x","attributes":{"n":9223372036854775808},"children":[]}}';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('/root/attributes/n');
        (new DocumentSerializer())->deserialize($json);
    }
}

final class TextLine extends Node implements JsonSerializable
{
    public function __construct(JsonMap $attributes)
    {
        parent::__construct('line', $attributes);
    }

    public function jsonSerialize(): string
    {
        return $this->getString('text');
    }
}
