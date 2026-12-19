# Document model and transformations

See the [README](README.md) for a runnable example. The signatures below omit namespaces and implementation details.

The central guarantee is **resumable processing**. A consumer can save a document as JSON, restore it in a different process and continue with the next pass. Given the same type registry, external inputs and deterministic passes, the result must be equivalent to processing the tree without that checkpoint.

## Scope

Consumers extract information from HTML, PDF, plain text, Markdown or other formats outside SDP. They can construct nodes directly, import an existing tree or use SDP's lexer and token-based parser. A token stream is not a prerequisite for working with a document.

SDP provides the tree, a portable JSON format, traversal and transformation. Consumers choose the vocabulary, schema, source locators and interpretation rules. There are no built-in types for paragraphs, headings or other content. Two adapters can agree on a vocabulary without making it mandatory for other consumers.

## Document and nodes

A `Document` has one root, a metadata map and a catalogue of source descriptors keyed by document-local identifiers. Consumers can register a captured file, extracted text or another representation as a source. A reference to extracted text is not a byte offset into the original PDF.

A `Node` is usable directly or as the base for a typed class. `new Node('line', ['text' => 'Notes:'])` and a consumer's `new Line('Notes:')` can have the same representation. Type identifiers are stable, non-empty strings, not PHP class names, unique keys or domain identifiers.

```php
/** @template-covariant TNode of NodeInterface */
final readonly class Child
{
    /** @param TNode $node */
    public function __construct(
        public NodeInterface $node,
        public ?string $role = null,
    ) {}
}

interface NodeInterface
{
    public function getType(): string;
    public function getAttributes(): JsonMap;
    public function hasAttribute(string $name): bool;
    public function getAttribute(string $name): string|int|float|bool|JsonList|JsonMap|null;
    public function setAttribute(string $name, string|int|float|bool|JsonList|JsonMap|null $value): void;
    public function removeAttribute(string $name): void;

    /** @return Generator<int, Child<NodeInterface>> */
    public function getChildren(): Generator;
    public function countChildren(): int;

    /**
     * @template T of NodeInterface
     * @param T $node
     * @return Child<T>
     */
    public function appendChild(NodeInterface $node, ?string $role = null): Child;

    /**
     * @template T of NodeInterface
     * @param Child<NodeInterface> $child
     * @param T $replacement
     * @return Child<T>
     */
    public function replaceChild(Child $child, NodeInterface $replacement): Child;

    /** @param Child<NodeInterface> $child */
    public function removeChild(Child $child): void;

    /** @param iterable<Child<NodeInterface>> $replacement */
    public function spliceChildren(int $offset, int $length, iterable $replacement = []): void;

    /** @return Generator<int, SourceReference> */
    public function getSourceReferences(): Generator;
    public function addSourceReference(SourceReference $reference): void;
}
```

### Values and typing

- Use native PHP 8.2 types and PHPStan templates. Reserve `mixed` for untyped external input, such as the result of `json_decode()`, and validate it before construction.
- `JsonList` and `JsonMap` are immutable containers of the same value union as `getAttribute()`. They distinguish `[]` from `{}`, including maps with numeric-looking keys. They represent JSON values, not arbitrary PHP objects. Accept convenient PHP arrays at construction, interpret lists as lists, and require an explicit map for ambiguous cases.
- Only finite floats, PHP integers, valid UTF-8 strings, booleans, null and recursively valid containers are permitted. Nodes belong in child relationships, never in attributes. Metadata, source descriptors and locators use the same value rules.
- A missing attribute raises an exception. An explicitly stored null is present. Typed accessors such as `getString()` and `getInt()` on `Node` reject incompatible values rather than coercing them. Typed subclasses may enforce additional constraints but must not keep essential state solely in PHP properties.

### Relationships and edits

The parent owns one ordered sequence of `Child` relationships. Roles are optional non-empty strings. Roles, node types and content can repeat, including interleaved roles. Position is the current zero-based index, not a persistent identifier. Consumers may store their own identifiers as attributes.

- Identify the relationship to edit by object identity. Replacement preserves position and role and returns a new relationship. Reject foreign or stale handles. To change a role, splice in a new relationship.
- A splice replaces exactly `length` entries beginning at `offset`, in iteration order. Zero length inserts, including at the end. Reject negative or out-of-bounds ranges. Consume replacement input once before committing the edit, so a failing generator cannot leave a partially replaced range.
- A node has no parent pointer. A valid tree has no cycles or shared node instances. Detach before moving a subtree, or use one sequence rewrite to regroup siblings. Use distinct instances for repeated identical content. Reject invalid trees at construction of a document, at pass boundaries and before export. Do not recurse indefinitely on invalid input.
- Store mutable children in an ordered collection. Return a fresh generator for each sequential read. Counting does not require iteration. A filtered query with `class-string<T>` yields `Generator<int, T>` for `T of NodeInterface`; a type identifier query also works on generic nodes.

## Portable JSON, version 1

This example uses a consumer-defined vocabulary. Both lines have the same type and role. The first range refers to the six UTF-8 bytes of `Notes:` in the retained text source.

```json
{
  "version": 1,
  "metadata": {"language": "en-NZ"},
  "sources": {
    "text": {"mediaType": "text/plain", "uri": "notes.txt"}
  },
  "root": {
    "type": "document",
    "attributes": {},
    "children": [
      {
        "role": "line",
        "node": {
          "type": "line",
          "attributes": {"text": "Notes:"},
          "children": [],
          "sources": [
            {"source": "text", "locator": {"unit": "byte", "start": 0, "end": 6}}
          ]
        }
      },
      {
        "role": "line",
        "node": {
          "type": "line",
          "attributes": {"text": "Keep the original formatting."},
          "children": []
        }
      }
    ]
  }
}
```

The envelope requires `version`, `metadata`, `sources` and `root`. Each node requires `type`, `attributes` and `children`. An omitted node `sources` means no references. A child requires `node`; omit `role` when unlabelled. Preserve the order of children, lists and references. Map key order and JSON formatting are not significant.

Each `SourceReference` has a source identifier and a locator map. Resolve identifiers against the document catalogue, not the network. Consumers specify locator semantics, including units and coordinate systems. For text ranges use zero-based, half-open intervals `[start, end)` and declare the unit. Consumers can also use page regions or native HTML identifiers.

References record origin, not a guarantee that edited content is verbatim. When splitting or merging material, retain the contributing references, narrowing them only where justified. New content can have none. For exact reproduction, retain the original source separately. Rendering an edited tree may normalise syntax.

### Encoding and restoration

Use `DocumentSerializer::serialize(Document $document): string` and `DocumentSerializer::deserialize(string $json, ?NodeRegistry $registry = null): Document`. Register a factory with `NodeRegistry::register(string $type, NodeFactory $factory)` to restore a particular PHP type.

```php
interface NodeFactory
{
    public function create(string $type, JsonMap $attributes): NodeInterface;
}
```

1. Validate the envelope, version, field shapes, values and references. Reject unsupported versions, unexpected structural fields, dangling references and invalid values with the offending path. Do not silently substitute invalid text or coerce out-of-range numbers. Preserve the distinction between integers and floats, including `1` and `1.0`.
2. For a registered type, call the consumer's factory with the type and attributes. Otherwise construct a generic `Node`. Never instantiate a class named by untrusted JSON. A registered factory failure is an error, not a reason to fall back to a generic node.
3. Require a fresh node of the requested type with equivalent attributes and no children or references. Restore references and child relationships in order. Validate the completed tree before use. Consumers can apply vocabulary-specific validation separately.

For an SDP checkpoint, use the structural contract rather than `jsonSerialize()` or `__toString()`. Neither `NodeInterface` nor the base `Node` requires a particular application export. A consumer may return just the text of a line from `jsonSerialize()` without losing the tree in an SDP checkpoint. Consumers must not treat such projections as restorable checkpoints.

## Traversal and transformation

Visitors inspect nodes or edit their attributes. Transformers rewrite structure. Both work on the same in-memory tree; neither requires a JSON encode/decode between passes.

```php
interface NodeVisitor
{
    public function enterNode(NodeInterface $node, TraversalContext $context): void;
    public function leaveNode(NodeInterface $node, TraversalContext $context): void;
}

interface NodeTransformer
{
    /** @return Generator<int, NodeInterface> */
    public function transform(NodeInterface $node, TraversalContext $context): Generator;
}

interface SequenceTransformer
{
    /**
     * @param iterable<Child<NodeInterface>> $children
     * @return Generator<int, Child<NodeInterface>>
     */
    public function transformChildren(
        NodeInterface $parent,
        iterable $children,
        TraversalContext $context,
    ): Generator;
}

/**
 * @template TInput of NodeInterface
 * @template TOutput of NodeInterface
 */
interface ProcessorInterface
{
    /**
     * @param TInput $input
     * @return TOutput
     */
    public function process(NodeInterface $input): NodeInterface;
}
```

### Pass semantics

- A pipeline runs complete passes in registration order. A processor can change the root type. Check the concrete input at the boundary; PHPStan templates do not perform runtime checks. Keep metadata and the source catalogue with the document when changing its root.
- Visit depth first in sibling order. Call `enterNode()` before descendants and `leaveNode()` afterwards. `TraversalContext` exposes the parent, role, original sibling index and a lazy sequence of ancestors, nearest first. At the root there is no parent, role or index. Context is valid for the callback, including consumption of its generator.
- Run structural rewrites bottom up. A node transformer yields nothing to remove a child, one node to retain or replace it, or several to split it. Each result inherits the input role. A root rewrite must yield exactly one node. Use a container root for multiple results.
- A sequence transformer receives a parent's ordered children after descendant processing. Yield existing relationships to retain them, or new relationships to change roles, merge lines, wrap a group or unwrap a container. Consume the input once and flush any pending group at the end, even without a trailing separator.
- Do not directly edit child collections under traversal. Apply a completed rewrite to its parent as one sequence. Do not revisit inserted nodes in the same pass. This preserves the input indices and prevents skipping siblings or repeatedly splitting new nodes. Buffer only where an edit or grouping requires it; generators do not imply that the tree is streamed from disk.
- Stop on failure. Earlier edits may already be visible in memory. Do not publish a failed pass or assume automatic rollback. Resume from the last successful checkpoint when isolation is needed.

## Consumer-defined stages

Consumers decide how to group passes into stages, which results to store and when to resume processing. For example, a consumer might use three stages:

1. **Conversion:** Preserve the text, order, formatting and source locations available from an external parser.
2. **Transformation:** Group lines into sections and assign roles such as `heading` and `body`.
3. **Enrichment:** Resolve citations against an external catalogue.

These stages are optional. Each can use a different vocabulary and type registry. With a checkpoint after transformation, the consumer can repeat enrichment when the catalogue changes without parsing the input again.

## Migrating from name-keyed children

- Replace children keyed by `getName()` and arrays of nodes stored in attributes with ordered relationships. Keep meaningful identifiers as attributes. Do not invent unique names for repeated siblings.
- Keep inspection and attribute edits in visitors. Move structural edits to transformers. Where an existing visitor returns `null` to retain a node, yield that node once. Where it returns `NodeVisitorAction::RemoveNode`, yield nothing. Use a sequence transformer for edits involving adjacent siblings.
- Keep application exports separate from SDP checkpoints. Read older data with its original decoder or regenerate it from retained sources. A scalar or summary alone cannot restore omitted structure.
- Treat the interface changes as a breaking release. Check existing consumer outputs before adopting the new API.

## Checking a migration

- Restore the example generically and with a registered `Line` class. Require equivalent exports and identical deterministic results with and without a checkpoint. Include empty maps and lists, nested values, absent versus null attributes, and a scalar application export.
- Reject malformed documents, invalid source references, invalid trees, stale child handles and zero or multiple roots. Report where the failure occurred.
- Preserve the order and roles of repeated siblings across replacement, removal, splitting and grouping. Exercise a failed replacement generator, adjacent removals, a final group without a trailing separator and a paragraph spanning pages.
