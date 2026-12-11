<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Reader;

use Closure;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Components\Schemas\Abstract\DeferredSchema;
use EugeneErg\OpenApi\Components\SecuritySchemes\AbstractSecurityScheme;
use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use EugeneErg\OpenApi\Paths\DeferredOperation;
use EugeneErg\OpenApi\Paths\Operation;
use EugeneErg\OpenApi\Tags\Tag;
use EugeneErg\OpenApi\Version;
use stdClass;

use function is_string;
use function sprintf;
use function strlen;

/**
 * Resolves $ref into objects.
 *
 * The one requirement that matters: two references to the same pointer must yield the
 * **same** instance. All deduplication in the package rests on that, so the result is
 * remembered and reused.
 *
 * Cycles are possible among schemas only — a recursive tree is an everyday thing — and
 * there a DeferredSchema is returned. A cycle among any other components means a broken
 * document, and it is reported as one.
 */
final class Registry
{
    private readonly References $references;

    /**
     * The document the current file is read for: the file itself, or — for a fragment —
     * the document that referred to it. Its version is the dialect, its components hold
     * the security schemes.
     */
    private string $documentFile;

    /**
     * @param array<string, Node> $documents a map of file name => the document's root
     */
    public function __construct(
        private readonly array $documents,
        private string $currentFile,
        ?References $references = null,
    ) {
        $this->references = $references ?? new References();
        $this->documentFile = $currentFile;
    }

    /**
     * The same registry, reading another document of the description.
     */
    public function withFile(string $fileName): self
    {
        $clone = clone $this;
        $clone->currentFile = $fileName;
        $clone->documentFile = $fileName;

        return $clone;
    }

    /**
     * A file that is not a document but a single object — a schema, a path item, a
     * response… — as `redocly split` lays a description out. It has no `openapi` field.
     */
    public function isFragment(string $fileName): bool
    {
        $value = ($this->documents[$fileName] ?? null)?->value;

        return isset($this->documents[$fileName]) && !($value instanceof stdClass && isset($value->openapi));
    }

    /**
     * In 3.1 and later a `$ref` in a schema is an ordinary keyword; in 3.0 its siblings do not apply.
     */
    public function isV31(): bool
    {
        $version = $this->versionOf($this->documentFile);

        return $version !== null && !str_starts_with($version, '3.0.');
    }

    public function documentFile(): string
    {
        return $this->documentFile;
    }

    /**
     * The fragment files no reference has reached.
     *
     * @return list<string>
     */
    public function unreferencedFragments(): array
    {
        return array_values(array_filter(
            array_map(strval(...), array_keys($this->documents)),
            fn (string $fileName): bool => $this->isFragment($fileName)
                && !isset($this->references->fragmentKinds[$fileName]),
        ));
    }

    /**
     * Declares a file nothing has referred to, as what it is known to hold otherwise, read
     * for the given document.
     */
    public function adopt(string $file, string $kind, string $documentFile): void
    {
        $this->withFile($documentFile)->declareFragment($file, $this->document($file), $kind);
    }

    /**
     * The object a fragment file holds; it exists once something has referred to the file.
     */
    public function fragment(string $fileName): object
    {
        return $this->resolve($fileName . '#');
    }

    public function currentFile(): string
    {
        return $this->currentFile;
    }

    /**
     * Registers how to build the object a pointer addresses. The object itself is not
     * built until somebody refers to it, or until its turn comes.
     *
     * @param Closure(Node): object $factory
     */
    public function declare(string $pointer, Node $node, Closure $factory): void
    {
        $this->references->nodes[$pointer] = $node;
        $this->references->factories[$pointer] = $factory;
    }

    public function declareOperationId(string $operationId, string $pointer): void
    {
        $this->references->operationIds[$operationId] = $pointer;
    }

    /**
     * The target of a Link: by operationId or by operationRef.
     *
     * An operation is an ordinary object rather than a deferred reference, so two
     * operations pointing at each other cannot be expressed; such a cycle is reported.
     */
    public function operation(Node $link): DeferredOperation|Operation
    {
        $id = $link->get('operationId')->stringOrNull();
        $ref = $link->get('operationRef')->stringOrNull();

        if ($id !== null) {
            $pointer = $this->references->operationIds[$id]
                ?? throw $link->get('operationId')->unexpected(sprintf('a declared operationId, got "%s"', $id));
        } elseif ($ref !== null) {
            $pointer = $this->pointerOf($ref, $link, 'operation');
        } else {
            throw $link->unexpected('either operationId or operationRef');
        }

        // an operation may point at itself: that is how pagination is described
        if (isset($this->references->building[$pointer])) {
            return new DeferredOperation(fn (): Operation => $this->builtOperation($pointer));
        }

        return $this->builtOperation($pointer);
    }

    public function declareTag(string $name, Tag $tag): void
    {
        $this->references->tags[$name] = $tag;
    }

    /**
     * An operation's tag is a name; the object is the one the top level declares. A tag
     * nobody declared is created on the spot: the specification allows that too.
     */
    public function tag(string $name): Tag
    {
        return $this->references->tags[$name] ??= new Tag(name: $name);
    }

    public function securityScheme(string $name, Node $at): AbstractSecurityScheme
    {
        $pointer = $this->documentFile . '#/components/securitySchemes/' . $name;

        if (!$this->has($pointer)) {
            // the only thing the specification requires of a Security Requirement;
            // the message speaks of the scheme itself, not of the type of the value beside it
            throw new InvalidDocumentOpenapiException(sprintf(
                '%s: security scheme "%s" is not declared in components.securitySchemes.',
                $at->path === '' ? 'Document root' : $at->path,
                $name,
            ));
        }

        $result = $this->resolve($pointer);

        return $result instanceof AbstractSecurityScheme
            ? $result
            : throw $at->unexpected(sprintf('a security scheme named "%s"', $name));
    }

    public function has(string $pointer): bool
    {
        return isset($this->references->factories[$pointer]);
    }

    /**
     * @return list<string>
     */
    public function pointers(string $prefix): array
    {
        return array_values(array_filter(
            array_keys($this->references->factories),
            static fn (string $pointer): bool => str_starts_with($pointer, $prefix),
        ));
    }

    public function resolve(string $pointer): object
    {
        if (isset($this->references->resolved[$pointer])) {
            return $this->references->resolved[$pointer];
        }

        if (!isset($this->references->factories[$pointer])) {
            throw new InvalidDocumentOpenapiException(sprintf(
                'Reference "%s" does not point at anything in the document.',
                $pointer,
            ));
        }

        if (isset($this->references->building[$pointer])) {
            throw new InvalidDocumentOpenapiException(sprintf(
                'Reference "%s" is part of a cycle that only schemas may form.',
                $pointer,
            ));
        }

        $this->references->building[$pointer] = true;

        try {
            $node = $this->references->nodes[$pointer] ?? throw new InvalidDocumentOpenapiException(
                sprintf('Reference "%s" has no node.', $pointer),
            );
            $result = ($this->references->factories[$pointer])($node);
        } finally {
            unset($this->references->building[$pointer]);
        }

        return $this->references->resolved[$pointer] = $result;
    }

    /**
     * The schema a pointer addresses. If it is being built right now, that is a cycle and
     * a deferred reference is returned: otherwise the object would have to be passed to its
     * own constructor.
     */
    public function resolveSchema(string $pointer): AbstractSchema
    {
        if (isset($this->references->building[$pointer])) {
            return new DeferredSchema(fn (): AbstractSchema => $this->schema($pointer));
        }

        return $this->schema($pointer);
    }

    /**
     * The pointer a $ref string denotes: `#/components/schemas/User`,
     * `other.yaml#/components/schemas/User`, or `schemas/User.yaml` — a whole file that
     * holds one object.
     *
     * The kind is what the place of the reference expects — `schema`, `response`,
     * `path`… A fragment file has no kind of its own: the first reference to it gives it
     * one, and every other reference has to agree.
     */
    public function pointerOf(string $ref, Node $at, string $kind): string
    {
        $position = strpos($ref, '#');
        $file = $position === false ? $ref : substr($ref, 0, $position);
        $fragment = $position === false ? '' : substr($ref, $position + 1);
        $file = $this->fileOf($file, $at, $ref);

        if (!$this->isFragment($file)) {
            if ($position === false) {
                throw new InvalidDocumentOpenapiException(sprintf(
                    '%s: reference "%s" points at a whole document rather than at an object in it.',
                    $at->path,
                    $ref,
                ));
            }

            return $file . '#' . $fragment;
        }

        $this->declareFragment($file, $at, $kind === 'operation' ? 'path' : $kind);

        return $file . '#' . $fragment;
    }

    /**
     * The file of the description a reference names. A relative reference is resolved
     * against the directory of the file it stands in, as RFC 3986 resolves any; a name
     * that is a key as it is, and a `$self` (3.2), are understood as well.
     */
    public function fileOf(string $reference, Node $at, ?string $ref = null): string
    {
        if ($reference === '') {
            return $this->currentFile;
        }

        $relative = Uri::resolve($reference, 'file:///' . $this->currentFile);

        if ($relative !== null && str_starts_with($relative, 'file:///') && isset($this->documents[substr($relative, 8)])) {
            return substr($relative, 8);
        }

        if (isset($this->documents[$reference])) {
            return $reference;
        }

        return $this->fileBySelf($reference) ?? throw new InvalidDocumentOpenapiException(sprintf(
            '%s: reference "%s" points at a file that was not passed to the reader.',
            $at->path,
            $ref ?? $reference,
        ));
    }

    /**
     * The pointer that matches a node: a node's path starts with the file name, while a
     * pointer has a "#" in that place.
     */
    public function pointerOfNode(Node $node): ?string
    {
        foreach (array_keys($this->documents) as $fileName) {
            if ($node->path === $fileName) {
                return $fileName . '#';
            }

            if (str_starts_with($node->path, $fileName . '/')) {
                return $fileName . '#' . substr($node->path, strlen($fileName));
            }
        }

        return null;
    }

    /**
     * The node a pointer addresses; needed to declare components while walking the document.
     */
    public function node(string $pointer): ?Node
    {
        return $this->references->nodes[$pointer] ?? null;
    }

    /**
     * @return array<string, Node>
     */
    public function documents(): array
    {
        return $this->documents;
    }

    public function document(string $fileName): Node
    {
        return $this->documents[$fileName] ?? new Node(new stdClass(), $fileName);
    }

    /**
     * The file whose `$self` a reference denotes (3.2): the reference is resolved against
     * the `$self` of the current document, as RFC 3986 resolves any relative reference.
     */
    private function fileBySelf(string $reference): ?string
    {
        $target = Uri::resolve($reference, $this->selfOf($this->currentFile));

        if ($target === null) {
            return null;
        }

        foreach (array_keys($this->documents) as $fileName) {
            $self = $this->selfOf($fileName);

            if ($self !== null && Uri::resolve($self, null) === $target) {
                return $fileName;
            }
        }

        return null;
    }

    /**
     * The first reference to a fragment says what it holds and in which dialect it is
     * read; the others have to agree, or the one object would have two meanings.
     */
    private function declareFragment(string $file, Node $at, string $kind): void
    {
        $known = $this->references->fragmentKinds[$file] ?? null;

        if ($known !== null) {
            if ($known !== $kind) {
                throw new InvalidDocumentOpenapiException(sprintf(
                    '%s: "%s" is referred to as %s here and as %s elsewhere; one file holds one object.',
                    $at->path,
                    $file,
                    $kind,
                    $known,
                ));
            }

            $context = $this->references->fragmentContexts[$file] ?? $this->documentFile;

            if (!$this->sameDialect($context, $this->documentFile)) {
                throw new InvalidDocumentOpenapiException(sprintf(
                    '%s: "%s" is used by documents of OpenAPI %s and %s: a file without a version of its own '
                    . 'is read in the dialect of the documents that refer to it, and they have to agree on it.',
                    $at->path,
                    $file,
                    (string) $this->versionOf($context),
                    (string) $this->versionOf($this->documentFile),
                ));
            }

            return;
        }

        $declarer = $this->references->fragmentDeclarer ?? throw new InvalidDocumentOpenapiException(sprintf(
            '%s: reference "%s" points at a file that is not a document.',
            $at->path,
            $file,
        ));

        $this->references->fragmentKinds[$file] = $kind;
        $this->references->fragmentContexts[$file] = $this->documentFile;

        $scoped = clone $this;
        $scoped->currentFile = $file;

        $declarer($scoped, $file, $kind);
    }

    /**
     * Patch versions are one dialect: 3.1.0 and 3.1.1 describe the same fields.
     */
    private function sameDialect(string $first, string $second): bool
    {
        $a = Version::tryFrom((string) $this->versionOf($first));
        $b = Version::tryFrom((string) $this->versionOf($second));

        return $a === null || $b === null || $a->featureSet() === $b->featureSet();
    }

    private function versionOf(string $fileName): ?string
    {
        return ($this->documents[$fileName] ?? new Node(null))->get('openapi')->stringOrNull();
    }

    private function selfOf(string $fileName): ?string
    {
        $value = $this->documents[$fileName]->value ?? null;

        return $value instanceof stdClass && isset($value->{'$self'}) && is_string($value->{'$self'})
            ? $value->{'$self'}
            : null;
    }

    private function builtOperation(string $pointer): Operation
    {
        $result = $this->resolve($pointer);

        return $result instanceof Operation
            ? $result
            : throw new InvalidDocumentOpenapiException(sprintf('"%s" is not an operation.', $pointer));
    }

    private function schema(string $pointer): AbstractSchema
    {
        $result = $this->resolve($pointer);

        if (!$result instanceof AbstractSchema) {
            throw new InvalidDocumentOpenapiException(sprintf(
                'Reference "%s" points at %s, but a schema was expected.',
                $pointer,
                $result::class,
            ));
        }

        return $result;
    }
}
