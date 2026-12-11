<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi;

use EugeneErg\OpenApi\Building\RelativePath;
use EugeneErg\OpenApi\Components\Examples\Example;
use EugeneErg\OpenApi\Components\Headers;
use EugeneErg\OpenApi\Components\Links\Link;
use EugeneErg\OpenApi\Components\Parameters\Abstract\AbstractSchemaParameter;
use EugeneErg\OpenApi\Components\Parameters\ContentParameter;
use EugeneErg\OpenApi\Components\Parameters\CustomParameter;
use EugeneErg\OpenApi\Components\Parameters\Header\SchemaParameter as HeaderSchemaParameter;
use EugeneErg\OpenApi\Components\RequestBodies\Content;
use EugeneErg\OpenApi\Components\RequestBodies\RequestBody;
use EugeneErg\OpenApi\Components\Responses\Response;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Components\Schemas\Abstract\DeferredSchema;
use EugeneErg\OpenApi\Components\SecuritySchemes;
use EugeneErg\OpenApi\Components\SecuritySchemes\AbstractSecurityScheme;
use EugeneErg\OpenApi\Components\SecuritySchemes\Oauth2Security\Flows\Scope;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Exceptions\InvalidSchemaOpenapiException;
use EugeneErg\OpenApi\Exceptions\OperationNotFoundOpenapiException;
use EugeneErg\OpenApi\Paths\Path;
use stdClass;

use function sprintf;

/**
 * The context in which one document is built.
 *
 * Every toObject() is handed a Process and asks it: is this object already sitting in
 * some components? If it is, a $ref stands in its place — local, or carrying the name of
 * a neighbouring file. If it is not, the object is written out where it is used.
 */
final readonly class Process
{
    public function __construct(
        public Builder $builder,
        public Openapi $openapi,
        /**
         * Print the values that equal their default. The document does not change because
         * of it: the verbose form is the same specification, written out in full.
         */
        public bool $verbose = false,
        /**
         * The file being written, when it is not the document itself but a fragment built
         * in its dialect: references are then relative to the fragment.
         */
        public ?string $file = null,
    ) {
    }

    public function version(): Version
    {
        return $this->openapi->version;
    }

    /**
     * The things that appeared in 3.1 only: the JSON Schema 2020-12 vocabulary (a 3.0
     * schema is a trimmed Draft 4) and the Reference Object's own fields.
     */
    public function assertV31(string $feature): void
    {
        if (!$this->version()->isV31()) {
            throw new InvalidSchemaOpenapiException(sprintf(
                '%s is only available in OpenAPI 3.1, got %s.',
                $feature,
                $this->version()->value,
            ));
        }
    }

    /**
     * The things that appeared in 3.2: the fields around the schemas — a schema itself is
     * the same JSON Schema 2020-12 as in 3.1.
     */
    public function assertV32(string $feature): void
    {
        if (!$this->version()->isV32()) {
            throw new InvalidArgumentOpenapiException(sprintf(
                '%s is only available since OpenAPI 3.2, got %s.',
                $feature,
                $this->version()->value,
            ));
        }
    }

    /**
     * The single place where a reference is resolved: the kind of target picks the lookup.
     * Used by Reference Object; there is no separate, "manual" $ref in the package.
     */
    public function refTo(
        AbstractSchema|AbstractSchemaParameter|ContentParameter|Example|Link|Path|PathItems|RequestBody|Response $target,
    ): ?stdClass {
        return match (true) {
            $target instanceof AbstractSchema => $this->findSchema($target),
            $target instanceof Response => $this->findResponse($target),
            $target instanceof RequestBody => $this->findRequestBody($target),
            $target instanceof Link => $this->findLink($target),
            $target instanceof Example => $this->findExample($target),
            $target instanceof Path => $this->findPathItem($target),
            $target instanceof PathItems => $this->findCallback($target),
            // a ContentParameter does not know its own in: that comes from where it is
            // used, so as a component such a parameter is addressed through headers only
            $target instanceof ContentParameter => $this->findHeader($target),
            $target instanceof HeaderSchemaParameter => $this->findHeader($target) ?? $this->findParameter($target),
            default => $this->findParameter($target),
        };
    }

    public function findResponse(Response $value): ?stdClass
    {
        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findResponse($value), 'responses');
    }

    public function findRequestBody(RequestBody $value): ?stdClass
    {
        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findRequestBody($value), 'requestBodies');
    }

    public function findLink(Link $value): ?stdClass
    {
        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findLink($value), 'links');
    }

    public function findMediaType(Content $value): ?stdClass
    {
        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findMediaType($value), 'mediaTypes');
    }

    public function findHeader(ContentParameter|HeaderSchemaParameter $value): ?stdClass
    {
        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findHeader($value), 'headers');
    }

    public function findSchema(AbstractSchema $value): ?stdClass
    {
        // a deferred reference from a recursion points at the same registered schema
        if ($value instanceof DeferredSchema) {
            $value = $value->resolve();
        }

        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findSchema($value), 'schemas');
    }

    public function findPathItem(Path $value): ?stdClass
    {
        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findPathItem($value), 'pathItems');
    }

    public function findCallback(PathItems $value): ?stdClass
    {
        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findCallback($value), 'callbacks');
    }

    public function findExample(Example $value): ?stdClass
    {
        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findExample($value), 'examples');
    }

    public function findParameter(AbstractSchemaParameter|CustomParameter $value): ?stdClass
    {
        return $this->toRef($value, static fn (Openapi $openapi) => $openapi->findParameter($value), 'parameters');
    }

    /**
     * The pointer a Link writes as `operationRef`. The section is part of what the
     * document says, because a Path Item Object lives in four of them: `paths`,
     * `webhooks`, `components.pathItems` and a Callback Object.
     */
    public function findOperation(Paths\Operation $value): string
    {
        return $this->operationPointer($value) ?? throw new OperationNotFoundOpenapiException(
            'Operation is not registered in any document passed to the Builder.',
        );
    }

    /**
     * A Link may name its target by `operationId` instead of a pointer, and then nothing
     * in the written document says where that operation is. The specification requires
     * the id to be resolvable, so it is checked here: otherwise the build would quietly
     * write a link that leads nowhere.
     */
    public function assertOperation(Paths\Operation $value): void
    {
        if ($this->operationPointer($value) === null) {
            throw new OperationNotFoundOpenapiException(sprintf(
                'Operation "%s" is not registered in any document passed to the Builder.',
                $value->id ?? '',
            ));
        }
    }

    /**
     * A Security Requirement Object refers to the securitySchemes of its own document, so
     * the scope and the scheme are looked up without reaching the neighbouring files.
     */
    public function findScope(Scope $value): stdClass
    {
        return $this->openapi->findScope($value);
    }

    public function findSecurity(AbstractSecurityScheme $value): stdClass
    {
        return (object) [$this->openapi->findSecurity($value) => []];
    }

    /**
     * The file whose document declares a schema as a component: '' for the document being
     * built, and null when no document does.
     *
     * A dynamic anchor is found by name rather than by pointer, and a name only reaches
     * across a file boundary when the reference carries the file.
     */
    public function fileOfSchema(AbstractSchema $schema): ?string
    {
        if ($this->file === null && $this->openapi->findSchema($schema) !== null) {
            return '';
        }

        $fragment = $this->builder->fragments->fileOf($schema);

        if ($fragment !== null) {
            $this->builder->fragments->use($fragment, $this->openapi);

            return $this->relativeTo($fragment);
        }

        foreach ($this->builder->openapi as $fileName => $item) {
            if (($item !== $this->openapi || $this->file !== null) && $item->findSchema($schema) !== null) {
                $this->assertSameVersion($fileName, $item);

                return $this->relativeTo($fileName);
            }
        }

        return null;
    }

    /**
     * A components entry that is kept in a file of its own is written as a reference to
     * that file: the declaration stays where it was, and its content in the file.
     */
    public function fragmentRef(object $value): ?stdClass
    {
        $file = $this->builder->fragments->fileOf($value);

        if ($file === null) {
            return null;
        }

        $this->builder->fragments->use($file, $this->openapi);

        return (object) ['$ref' => $this->relativeTo($file) ?: '#'];
    }

    private function operationPointer(Paths\Operation $value): ?string
    {
        // a document names it by its own path; a file of its own, by the file of the path
        // item, the way a split description refers to it
        if ($this->file !== null) {
            $result = $this->operationInFragment($value);

            if ($result !== null) {
                return $result;
            }
        }

        return $this->toPointer($value, static fn (Openapi $openapi) => $openapi->findOperation($value), '')
            ?? $this->operationInFragment($value);
    }

    /**
     * An operation of a path item kept in a file of its own: `paths/users.yaml#/get`.
     */
    private function operationInFragment(Paths\Operation $value): ?string
    {
        foreach ($this->builder->fragments->items as $fileName => $fragment) {
            $path = $fragment->object;

            if ($path instanceof Path) {
                foreach (Openapi::operationsOf($path) as $field => $operation) {
                    if ($operation === $value) {
                        $this->builder->fragments->use($fileName, $this->openapi);

                        return $this->relativeTo($fileName) . '#/' . $field;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param callable(Openapi): ?string $callback
     */
    private function toRef(object $value, callable $callback, string $component): ?stdClass
    {
        $result = $this->toPointer($value, $callback, 'components/' . $component);

        return $result === null ? null : (object) ['$ref' => $result];
    }

    /**
     * The name the file being written gives to another file of the description.
     */
    private function relativeTo(string $fileName): string
    {
        return RelativePath::between($this->file ?? $this->fileOf($this->openapi), $fileName);
    }

    private function fileOf(Openapi $openapi): string
    {
        return (string) array_search($openapi, $this->builder->openapi, true);
    }

    /**
     * The current document first (a local reference), then the rest (a reference carrying
     * a file name, or the `$self` of the target when it has one).
     *
     * @param callable(Openapi): ?string $callback
     */
    private function toPointer(object $value, callable $callback, string $component): ?string
    {
        // an empty section means the callback returns the whole path: an operation names
        // its own section, because a Path Item Object lives in several of them
        $prefix = $component === '' ? '#/' : '#/' . $component . '/';
        $inFragment = $this->file !== null;

        if (!$inFragment) {
            $result = $callback($this->openapi);

            if ($result !== null) {
                return $prefix . $result;
            }
        }

        // an object kept in a file of its own is named by that file
        $fragment = $this->builder->fragments->fileOf($value);

        if ($fragment !== null) {
            $this->builder->fragments->use($fragment, $this->openapi);

            return $this->relativeTo($fragment) ?: '#';
        }

        foreach ($this->builder->openapi as $fileName => $item) {
            // from a fragment, the document it is built for is a neighbour as well
            if ($item !== $this->openapi || $inFragment) {
                $result = $callback($item);

                if ($result !== null) {
                    $this->assertSameVersion($fileName, $item);

                    // a document that names its own URI is addressed by it: a relative file
                    // name is resolved against the $self of the referring document, which
                    // need not be the place the target is published at
                    return ($item->self ?? $this->relativeTo($fileName)) . $prefix . $result;
                }
            }
        }

        return null;
    }

    /**
     * A reference reaching into another document requires that document to be written to
     * the same version of the specification.
     *
     * "An OpenAPI Description is composed of an entry document and any/all of its
     * referenced documents", and it "uses and conforms to the OpenAPI Specification" —
     * one version of it. A document of 3.0 pointing into a document of 3.1 gets whatever
     * 3.1 wrote there: `{"type": "null"}` is a legal target and an illegal schema on the
     * side that reads it, and nothing in the written text says so.
     */
    private function assertSameVersion(string $fileName, Openapi $target): void
    {
        // the patch version names no feature set: 3.1.0 and 3.1.1 are one dialect
        if ($target->version->featureSet() === $this->openapi->version->featureSet()) {
            return;
        }

        throw new InvalidArgumentOpenapiException(sprintf(
            'A reference into "%s" crosses a version boundary: that document is OpenAPI %s while this '
            . 'one is OpenAPI %s. One OpenAPI Description is written to one version of the '
            . 'specification, so the documents that refer to each other have to agree on it.',
            $fileName,
            $target->version->value,
            $this->openapi->version->value,
        ));
    }
}
