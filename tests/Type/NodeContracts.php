<?php

declare(strict_types=1);

namespace Test\Type;

use chrisjenkinson\StructuredDocumentParser\Node\Child;
use chrisjenkinson\StructuredDocumentParser\Node\Node;
use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\Pipeline\ProcessorInterface;

use function PHPStan\Testing\assertType;

final class Line extends Node
{
    public function __construct()
    {
        parent::__construct('line');
    }
}

final class Paragraph extends Node
{
    public function __construct()
    {
        parent::__construct('paragraph');
    }
}

/**
 * @param ProcessorInterface<Line, Paragraph> $processor
 */
function nodeContracts(
    Node $parent,
    Line $line,
    Paragraph $paragraph,
    NodeInterface $otherParent,
    ProcessorInterface $processor,
): void {
    $lineChild = $parent->appendChild($line);
    assertType(Child::class . '<' . Line::class . '>', $lineChild);
    assertType(Line::class, $lineChild->node);

    $paragraphChild = $parent->replaceChild($lineChild, $paragraph);
    assertType(Child::class . '<' . Paragraph::class . '>', $paragraphChild);
    assertType(Paragraph::class, $paragraphChild->node);

    $interfaceChild = $otherParent->appendChild($line);
    assertType(Child::class . '<' . Line::class . '>', $interfaceChild);
    assertType(Line::class, $interfaceChild->node);

    foreach ($parent->descendantsOfType(Line::class) as $descendantLine) {
        assertType(Line::class, $descendantLine);
    }

    foreach ($parent->descendants('line') as $descendant) {
        assertType(NodeInterface::class, $descendant);
    }

    assertType(Paragraph::class, $processor->process($line));
}
