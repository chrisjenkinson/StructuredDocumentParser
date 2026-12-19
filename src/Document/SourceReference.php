<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Document;

use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;
use chrisjenkinson\StructuredDocumentParser\Value\JsonValue;

final readonly class SourceReference
{
    public function __construct(public string $source, public JsonMap $locator)
    {
        JsonValue::name($source, '/source');
    }
}
