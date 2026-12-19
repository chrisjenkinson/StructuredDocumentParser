# Structured Document Parser

A PHP library for constructing and transforming semi-structured documents. Define your own vocabulary, work with generic or typed nodes, and save a document as JSON between processing passes.

Use an external HTML, PDF or Markdown parser, build a tree directly, or use the included lexer for a custom text grammar. No particular input format or processing stages are required.

## Requirements

PHP 8.2 or later with the `mbstring` extension.

## Installation

```sh
composer require chrisjenkinson/structured-document-parser
```

## Build, save and transform a document

```php
require __DIR__ . '/vendor/autoload.php';

use chrisjenkinson\StructuredDocumentParser\Document\Document;
use chrisjenkinson\StructuredDocumentParser\Document\SourceReference;
use chrisjenkinson\StructuredDocumentParser\Node\Node;
use chrisjenkinson\StructuredDocumentParser\Node\NodeInterface;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\NodeTransformer;
use chrisjenkinson\StructuredDocumentParser\NodeTraverser\TraversalContext;
use chrisjenkinson\StructuredDocumentParser\Pipeline\Pipeline;
use chrisjenkinson\StructuredDocumentParser\Serialization\DocumentSerializer;
use chrisjenkinson\StructuredDocumentParser\Value\JsonMap;

$root = new Node('document');
$title = new Node('line', ['text' => 'Notes:']);
$title->addSourceReference(new SourceReference('text', new JsonMap([
    'unit' => 'byte', 'start' => 0, 'end' => 6,
])));
$root->appendChild($title, 'line');
$root->appendChild(new Node('line', ['text' => 'Keep the original formatting.']), 'line');

$document = new Document(
    $root,
    sources: new JsonMap(['text' => ['mediaType' => 'text/plain', 'uri' => 'notes.txt']]),
);
$serializer = new DocumentSerializer();
$checkpoint = $serializer->serialize($document);

// Resume in a separate process using just the saved JSON.
$pipeline = new Pipeline([new class implements NodeTransformer {
    public function transform(NodeInterface $node, TraversalContext $context): Generator
    {
        if ('line' === $context->role && 0 === $context->index) {
            $heading = new Node('heading', $node->getAttributes());
            foreach ($node->getSourceReferences() as $reference) {
                $heading->addSourceReference($reference);
            }
            yield $heading;
            return;
        }
        yield $node;
    }
}]);

$result = $pipeline->process($serializer->deserialize($checkpoint));
echo $serializer->serialize($result), "\n";
```

The first child now has type `heading`. Both children retain the role `line` and their original order. The source reference still identifies the original six bytes. Keep the original input separately if you need exact reproduction.

## Choose a pass

- Implement `NodeVisitor` to inspect nodes or edit attributes on entry and exit. The traversal context includes the parent, role, sibling index and ancestors.
- Implement `NodeTransformer` to replace nodes after their descendants. Yield nothing to remove a child, one node to retain or replace it, or multiple nodes to split it. Always yield exactly one root.
- Implement `SequenceTransformer` to combine siblings, wrap groups or change roles. Yield `Child` relationships in the desired order.
- Implement `ProcessorInterface` to process the whole root, including a change of root type.

Each pass finishes before the next starts. Nodes are mutable. Do not edit child collections directly during traversal. If a pass fails, resume from a saved checkpoint rather than assuming that earlier edits were rolled back.

## Typed nodes and application output

Extend `Node` to add domain methods. Register a `NodeFactory` for each stable type identifier that needs a custom PHP class, then pass the `NodeRegistry` to `DocumentSerializer::deserialize()`. Without a matching factory you get a generic `Node`. Factories must preserve all attributes and return a fresh node with no children or source references.

Use `DocumentSerializer` for portable checkpoints, not `json_encode($node)`. You can implement `JsonSerializable` independently for application output, including scalar values.

## Custom text grammars

For plain text, register matchers on an `InitialState` and call `Lexer::tokenise()`. Each token includes a line and column. Matcher callbacks can push or pop states. A zero-length lookahead must change state. If no matcher applies or several apply, expect `NoTokenFoundException` or `AmbiguousTokenFoundException`. Implement `ParserInterface::parse()` to turn the resulting `TokenStream` into a root `NodeInterface`.

## Migration

This is a breaking change from name-keyed children and nodes stored in attributes. See the [document model, JSON format and migration guide](ARCHITECTURE.md) before updating a consumer.

## Development

```sh
composer install
composer test     # phpspec, PHPUnit, PHPStan and the code style check
composer cs-fix   # fix code style
```

## Licence

GPL-3.0-or-later. See [LICENSE](LICENSE).
