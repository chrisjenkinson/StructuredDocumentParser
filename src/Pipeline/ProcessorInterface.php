<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Pipeline;

use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;

/**
 * @template TInput of NodeInterface
 *
 * @template-covariant TOutput of NodeInterface
 */
interface ProcessorInterface
{
    /**
     * @param TInput $input
     *
     * @return TOutput
     */
    public function process(NodeInterface $input): NodeInterface;
}
