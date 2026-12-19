<?php

declare(strict_types=1);

namespace Test\Node;

use chrisjenkinson\StructuredDocumentParser\Document\Document;
use chrisjenkinson\StructuredDocumentParser\Document\SourceReference;
use chrisjenkinson\StructuredDocumentParser\Node\Child;
use chrisjenkinson\StructuredDocumentParser\Node\Node;
use chrisjenkinson\StructuredDocumentParser\Value\JsonList;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use Generator;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

final class NodeTest extends TestCase
{
    public function testRepeatedSiblingsHaveDistinctHandlesAndStableRoles(): void
    {
        $root        = new Node('document');
        $first       = $root->appendChild(new Node('line'), 'body');
        $second      = $root->appendChild(new Node('line'), 'body');
        $last        = $root->appendChild(new Node('line'), 'footer');
        $replacement = $root->replaceChild($second, new Node('section'));
        self::assertSame('body', $replacement->role);
        self::assertSame([$first, $replacement, $last], iterator_to_array($root->getChildren()));
        foreach ([$second, new Child($first->node, 'body')] as $invalid) {
            try {
                $root->removeChild($invalid);
                self::fail('Only current relationship handles may be removed');
            } catch (OutOfBoundsException) {
                self::assertSame(3, $root->countChildren());
            }
        }
        $root->removeChild($first);
        $root->spliceChildren(2, 0, [$first]);
        self::assertSame([$replacement, $last, $first], iterator_to_array($root->getChildren()));
    }

    public function testFailedGeneratorCannotPartiallyReplaceSiblings(): void
    {
        $root        = new Node('document');
        $a           = $root->appendChild(new Node('line'));
        $b           = $root->appendChild(new Node('line'));
        $replacement = static function () use ($a): Generator {
            yield $a;
            yield new Child(new Node('section'));
            throw new RuntimeException('conversion failed');
        };
        try {
            $root->spliceChildren(0, 2, $replacement());
            self::fail('Expected generator failure');
        } catch (RuntimeException $error) {
            self::assertSame('conversion failed', $error->getMessage());
            self::assertSame([$a, $b], iterator_to_array($root->getChildren()));
        }
        $root->spliceChildren(0, 1);
        self::assertSame([$b], iterator_to_array($root->getChildren()));
    }

    public function testRejectsInvalidRangesBeforeConsumingInput(): void
    {
        $node = new Node('document');
        $node->appendChild(new Node('line'));
        $invalid = static function (): Generator {
            yield new Child(new Node('line'));
            self::fail('Consumed replacement for invalid range');
        };
        foreach ([[-1, 0], [0, -1], [2, 0], [1, 1]] as [$offset, $length]) {
            try {
                $node->spliceChildren($offset, $length, $invalid());
                self::fail('Expected range error');
            } catch (OutOfBoundsException) {
                self::assertSame(1, $node->countChildren());
            }
        }
    }

    public function testSpliceRejectsReentrantStructureChanges(): void
    {
        $node        = new Node('document');
        $replacement = static function () use ($node): Generator {
            yield $node->appendChild(new Node('inner'));
        };
        $this->expectException(LogicException::class);
        $node->spliceChildren(0, 0, $replacement());
    }

    public function testDescendantsCanBeSelectedByClassOrStableType(): void
    {
        $root    = new Node('document');
        $line    = new class('line') extends Node {};
        $section = new Node('section');
        $root->appendChild($section);
        $section->appendChild($line);
        $other = new Node('line');
        $root->appendChild($other);
        self::assertSame([$line, $other], iterator_to_array($root->descendants('line')));
        self::assertSame([$line], iterator_to_array($root->descendantsOfType($line::class)));
    }

    public function testSnapshotsKeepNullAndNumericObjectKeysDistinctFromLists(): void
    {
        $node     = new Node('line', ['value' => null, 'nested' => [['0' => 1]], 'empty' => new JsonMap()]);
        $snapshot = $node->getAttributes();
        $node->setAttribute('value', new JsonMap(['0' => 1]));
        self::assertNull($snapshot->get('value'));
        self::assertSame('{"0":1}', json_encode($node->getAttribute('value')));
        self::assertInstanceOf(JsonList::class, $snapshot->get('nested'));
        self::assertTrue($snapshot->equals(new JsonMap(['empty' => new JsonMap(), 'nested' => [[1]], 'value' => null])));
        self::assertFalse($snapshot->equals(new JsonMap(['empty' => [], 'nested' => [[1]], 'value' => null])));
        $node->removeAttribute('value');
        $this->expectException(OutOfBoundsException::class);
        $node->getAttribute('value');
    }

    public function testTypedAccessRejectsCoercion(): void
    {
        $node = new Node('line', ['n' => 1, 's' => '1', 'f' => 1.0, 'b' => false]);
        self::assertSame(1, $node->getInt('n'));
        self::assertSame('1', $node->getString('s'));
        self::assertSame(1.0, $node->getFloat('f'));
        self::assertFalse($node->getBool('b'));
        $this->expectException(UnexpectedValueException::class);
        $node->getInt('s');
    }

    public function testNestedValuesRejectEmbeddedNodesInvalidTextAndNonFiniteNumbers(): void
    {
        foreach ([new Node('line'), NAN, INF, "\xFF"] as $invalid) {
            try {
                new Node('document', ['a/b' => [$invalid]]);
                self::fail('Expected invalid nested value');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('/attributes/a~1b/0', $error->getMessage());
            }
        }
    }

    public function testRejectsCyclesAndSharedDescendantsAtTheSecondOccurrence(): void
    {
        foreach ([true, false] as $cycle) {
            $root = new Node('root');
            $item = new Node('item');
            $root->appendChild($item);
            $root->appendChild($cycle ? $root : $item);
            try {
                new Document($root);
                self::fail('Expected invalid document tree');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('/root/children/1/node', $error->getMessage());
            }
        }
    }

    public function testDanglingReferenceAfterConstructionFailsValidation(): void
    {
        $document = new Document(new Node('root'));
        $document->root->addSourceReference(new SourceReference('missing', new JsonMap()));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('/root/sources/0/source');
        $document->validate();
    }
}
