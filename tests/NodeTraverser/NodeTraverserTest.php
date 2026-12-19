<?php

declare(strict_types=1);

namespace Test\NodeTraverser;

use chrisjenkinson\StructuredDocumentParser\Document\Document;
use chrisjenkinson\StructuredDocumentParser\Document\SourceReference;
use chrisjenkinson\StructuredDocumentParser\Node\Child;
use chrisjenkinson\StructuredDocumentParser\Node\Node;
use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\NodeTransformer;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\NodeTraverser;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\SequenceTransformer;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\TraversalContext;
use chrisjenkinson\StructuredDocumentParser\NodeVisitor\NodeVisitor;
use chrisjenkinson\StructuredDocumentParser\Pipeline\Pipeline;
use chrisjenkinson\StructuredDocumentParser\Pipeline\ProcessorInterface;
use chrisjenkinson\StructuredDocumentParser\Serialization\DocumentSerializer;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use Generator;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class NodeTraverserTest extends TestCase
{
    public function testVisitorReceivesDepthFirstContextsAndNearestFirstAncestors(): void
    {
        $root   = new Node('root');
        $parent = new Node('parent');
        $leaf   = new Node('leaf');
        $root->appendChild($parent);
        $parent->appendChild($leaf, 'text');
        $visitor = new class implements NodeVisitor {
            /** @var list<string> */
            public array $items = [];

            public function enterNode(NodeInterface $node, TraversalContext $context): void
            {
                $this->items[] = 'enter:' . $node->getType();
                if ('leaf' === $node->getType()) {
                    TestCase::assertSame('text', $context->role);
                    TestCase::assertSame(0, $context->index);
                    TestCase::assertSame(
                        ['parent', 'root'],
                        array_map(
                            static fn (NodeInterface $ancestor): string => $ancestor->getType(),
                            iterator_to_array($context->getAncestors()),
                        ),
                    );
                }
            }

            public function leaveNode(NodeInterface $node, TraversalContext $context): void
            {
                $this->items[] = 'leave:' . $node->getType();
            }
        };

        (new NodeTraverser())->traverse($root, $visitor);
        self::assertSame(['enter:root', 'enter:parent', 'enter:leaf', 'leave:leaf', 'leave:parent', 'leave:root'], $visitor->items);
    }

    public function testTransformerSplitsChildrenPreservingRoleAndUnchangedHandles(): void
    {
        $root        = new Node('root');
        $split       = new Node('split');
        $unchanged   = new Node('keep');
        $handle      = $root->appendChild($split, 'line');
        $keepHandle  = $root->appendChild($unchanged, 'keep');
        $transformer = new class implements NodeTransformer {
            public function transform(NodeInterface $node, TraversalContext $context): Generator
            {
                if ('split' === $node->getType()) {
                    yield new Node('part-a');
                    yield new Node('part-b');
                } else {
                    yield $node;
                }
            }
        };

        (new NodeTraverser())->traverse($root, $transformer);
        $children = iterator_to_array($root->getChildren());
        self::assertSame(['part-a', 'part-b', 'keep'], array_map(static fn (Child $c): string => $c->node->getType(), $children));
        self::assertSame(['line', 'line', 'keep'], array_map(static fn (Child $c): ?string => $c->role, $children));
        self::assertSame($keepHandle, $children[2]);
        self::assertNotSame($handle, $children[0]);
    }

    public function testAdjacentRemovalsAndRootArityAreHandled(): void
    {
        $root = new Node('root');
        $root->appendChild(new Node('remove'));
        $root->appendChild(new Node('remove'));
        $root->appendChild(new Node('retain'));
        $remove = new class implements NodeTransformer {
            public function transform(NodeInterface $node, TraversalContext $context): Generator
            {
                if ('remove' !== $node->getType()) {
                    yield $node;
                }
            }
        };
        (new NodeTraverser())->traverse($root, $remove);
        self::assertSame(['retain'], array_map(static fn (Child $c): string => $c->node->getType(), iterator_to_array($root->getChildren())));

        $invalidRootPass = new class implements NodeTransformer {
            public function transform(NodeInterface $node, TraversalContext $context): Generator
            {
                yield $node;
                yield new Node('extra');
            }
        };
        $this->expectException(InvalidArgumentException::class);
        (new NodeTraverser())->traverse(new Node('root'), $invalidRootPass);
    }

    public function testStaleHandlesAndFailingSequenceGeneratorsDoNotCommit(): void
    {
        $root  = new Node('root');
        $stale = $root->appendChild(new Node('old'));
        $root->replaceChild($stale, new Node('new'));
        try {
            $root->removeChild($stale);
            self::fail('Expected stale child handle rejection.');
        } catch (OutOfBoundsException) {
        }

        $first = $root->getChildren()->current();
        $pass  = new class implements SequenceTransformer {
            /** @param iterable<Child<NodeInterface>> $children
             * @return Generator<int, Child<NodeInterface>>
             */
            public function transformChildren(NodeInterface $parent, iterable $children, TraversalContext $context): Generator
            {
                yield new Child(new Node('partial'));
                throw new RuntimeException('generator failed');
            }
        };
        try {
            (new NodeTraverser())->traverse($root, $pass);
            self::fail('Expected the sequence generator to fail.');
        } catch (RuntimeException $exception) {
            self::assertSame('generator failed', $exception->getMessage());
        }
        self::assertSame($first, $root->getChildren()->current());
    }

    public function testPipelineRunsProcessorsInOrderAndPreservesDocumentMetadata(): void
    {
        $metadata = new JsonMap(['language' => 'en-NZ']);
        $document = new Document(new Node('initial'), $metadata);
        $result   = (new Pipeline([
            new ChangeRoot('initial', 'middle'),
            new ChangeRoot('middle', 'final'),
        ]))->process($document);
        self::assertSame('final', $result->root->getType());
        self::assertTrue($metadata->equals($result->metadata));
    }

    public function testGroupLinesAcrossPagesAfterACheckpointWithoutATrailingSeparator(): void
    {
        $root = new Node('document');
        foreach (['first', '', 'second', 'paragraph'] as $index => $text) {
            $line = new Node('line', ['text' => $text]);
            $line->addSourceReference(new SourceReference('pdf', new JsonMap(['page' => $index < 3 ? 1 : 2])));
            $root->appendChild($line, 'line');
        }
        $document   = new Document($root, sources: new JsonMap(['pdf' => ['mediaType' => 'application/pdf']]));
        $serializer = new DocumentSerializer();
        $restored   = $serializer->deserialize($serializer->serialize($document));
        $pipeline   = new Pipeline([new class implements SequenceTransformer {
            public function transformChildren(NodeInterface $parent, iterable $children, TraversalContext $context): Generator
            {
                $paragraph = null;
                foreach ($children as $child) {
                    if ('' === $child->node->getAttribute('text')) {
                        if (null !== $paragraph) {
                            yield new Child($paragraph, 'body');
                            $paragraph = null;
                        }
                        continue;
                    }
                    $paragraph ??= new Node('paragraph');
                    $paragraph->appendChild($child->node, $child->role);
                    foreach ($child->node->getSourceReferences() as $reference) {
                        $paragraph->addSourceReference($reference);
                    }
                }
                if (null !== $paragraph) {
                    yield new Child($paragraph, 'body');
                }
            }
        }]);

        $direct = $pipeline->process($document);
        $result = $pipeline->process($restored);
        self::assertSame($serializer->serialize($direct), $serializer->serialize($result));
        $children = iterator_to_array($result->root->getChildren());
        self::assertCount(2, $children);
        self::assertSame('body', $children[1]->role);
        $paragraph = $children[1]->node;
        self::assertSame('paragraph', $paragraph->getType());
        $lines = iterator_to_array($paragraph->getChildren());
        self::assertSame('second', $lines[0]->node->getAttribute('text'));
        self::assertSame('paragraph', $lines[1]->node->getAttribute('text'));
        $references = iterator_to_array($paragraph->getSourceReferences());
        self::assertSame(1, $references[0]->locator->get('page'));
        self::assertSame(2, $references[1]->locator->get('page'));
    }

    public function testPipelineStopsBeforeNextPassForADanglingSource(): void
    {
        $pass = new class implements NodeTransformer {
            public function transform(NodeInterface $node, TraversalContext $context): Generator
            {
                $node->addSourceReference(new SourceReference('unknown', new JsonMap()));
                yield $node;
            }
        };
        $pipeline = new Pipeline([$pass, new ChangeRoot('initial', 'final')]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('/root/sources/0/source');
        $pipeline->process(new Document(new Node('initial')));
    }

    public function testRootCannotBeRemoved(): void
    {
        $remove = new class implements NodeTransformer {
            public function transform(NodeInterface $node, TraversalContext $context): Generator
            {
                yield from [];
            }
        };
        $this->expectException(InvalidArgumentException::class);
        (new NodeTraverser())->traverse(new Node('root'), $remove);
    }

    public function testIllegalVisitorEditsFailAndReleaseTheTraversalGuard(): void
    {
        $root = new Node('root');
        $root->appendChild(new Node('item'));
        $edit = new class implements NodeVisitor {
            public function enterNode(NodeInterface $node, TraversalContext $context): void
            {
                $context->parent?->appendChild(new Node('illegal'));
            }

            public function leaveNode(NodeInterface $node, TraversalContext $context): void
            {
            }
        };
        try {
            (new NodeTraverser())->traverse($root, $edit);
            self::fail('Expected structural edits to be refused');
        } catch (LogicException) {
            $root->appendChild(new Node('after'));
            self::assertSame(2, $root->countChildren());
        }
    }
}

/** @implements ProcessorInterface<NodeInterface, Node> */
final readonly class ChangeRoot implements ProcessorInterface
{
    public function __construct(private string $expected, private string $output)
    {
    }

    public function process(NodeInterface $input): Node
    {
        TestCase::assertSame($this->expected, $input->getType());

        return new Node($this->output);
    }
}
