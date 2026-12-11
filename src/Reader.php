<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi;

use EugeneErg\OpenApi\Components\Examples\Example;
use EugeneErg\OpenApi\Components\Links\Link;
use EugeneErg\OpenApi\Components\Parameters\ContentParameter;
use EugeneErg\OpenApi\Components\Parameters\Header\SchemaParameter as HeaderSchemaParameter;
use EugeneErg\OpenApi\Components\Parameters\Parameter;
use EugeneErg\OpenApi\Components\RequestBodies\Content;
use EugeneErg\OpenApi\Components\RequestBodies\RequestBody;
use EugeneErg\OpenApi\Components\Responses\Response;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Components\Schemas\Abstract\DeferredSchema;
use EugeneErg\OpenApi\Components\Schemas\String\Strings;
use EugeneErg\OpenApi\Components\Schemas\Untyped\Schemas as UntypedSchemas;
use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use EugeneErg\OpenApi\Paths\Path;
use EugeneErg\OpenApi\Reader\ComponentsReader;
use EugeneErg\OpenApi\Reader\Node;
use EugeneErg\OpenApi\Reader\PathsReader;
use EugeneErg\OpenApi\Reader\Reads;
use EugeneErg\OpenApi\Reader\References;
use EugeneErg\OpenApi\Reader\Registry;
use EugeneErg\OpenApi\Reader\SchemaReader;
use EugeneErg\OpenApi\Serialization\DecoderInterface;
use EugeneErg\OpenApi\Serialization\JsonDecoder;

use function array_slice;
use function count;
use function implode;
use function sprintf;
use function strlen;

/**
 * Reads an existing specification back into objects.
 *
 * The inverse of Builder: the same reference yields the same object, so building the
 * document back produces the same `$ref` again.
 *
 * File names are passed as keys, and cross-file references are resolved by them:
 *
 *     Reader::readAll(['openapi.yaml' => $content], new YamlDecoder());
 */
final readonly class Reader
{
    /** The components sections except the schemas: the name in the document and how to read it. */
    private const array SECTIONS = [
        'examples' => 'example',
        'parameters' => 'parameterComponent',
        'headers' => 'header',
        'requestBodies' => 'requestBody',
        'responses' => 'response',
        'links' => 'link',
        'securitySchemes' => 'securityScheme',
        'mediaTypes' => 'mediaType',
    ];

    private const array METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace', 'query'];

    /** How many unread places to name in the message; the rest are only counted. */
    private const int UNREAD_SHOWN = 5;

    /**
     * The documents of a description. Files that are not documents but a single object —
     * `schemas/User.yaml`, as `redocly split` lays a description out — are read where
     * they are referred to and are not returned: their objects live on inside the
     * documents, and writing those back gives one self-contained file per document. To
     * keep the layout, read with readDescription().
     *
     * @param array<string, string> $contents a map of file name => contents
     * @param bool $strict complain about whatever the package did not understand
     *
     * @return array<string, Openapi>
     */
    public static function readAll(array $contents, ?DecoderInterface $decoder = null, bool $strict = true): array
    {
        return array_filter(
            self::readDescription($contents, $decoder, $strict),
            static fn (object $item): bool => $item instanceof Openapi,
        );
    }

    /**
     * Every file of a description: the documents, and the files that hold a single
     * object — a schema, a path item, a response… The result is what Builder accepts, so
     * a split description is written back split the same way:
     *
     *     new Builder(...Reader::readDescription($files, new YamlDecoder()));
     *
     * A file of one object has no version of its own: it is read in the dialect of the
     * document that refers to it, and what it holds is what the reference expects there.
     *
     * @param array<string, string> $contents a map of file name => contents
     * @param bool $strict complain about whatever the package did not understand
     *
     * @return array<string, AbstractSchema|Content|ContentParameter|Example|HeaderSchemaParameter|Link|Openapi|Parameter|Path|PathItems|RequestBody|Response>
     */
    public static function readDescription(array $contents, ?DecoderInterface $decoder = null, bool $strict = true): array
    {
        $decoder ??= new JsonDecoder();
        $documents = [];
        $reads = new Reads();

        foreach ($contents as $fileName => $content) {
            $documents[$fileName] = new Node($decoder->decode($content), $fileName, reads: $reads);
        }

        $reader = new self();
        $references = new References();
        $registry = new Registry($documents, array_key_first($documents) ?? '', $references);
        $references->fragmentDeclarer = static function (Registry $scoped, string $file, string $kind) use (
            $reader,
            $documents,
        ): void {
            $reader->declareFragment($scoped, $file, $kind, $documents[$file] ?? new Node(null, $file));
        };

        // One registry for every file: a schema referred to from a neighbouring document
        // has to be the same object, or the reference unfolds into a copy.
        foreach ($documents as $name => $document) {
            if (!$registry->isFragment($name)) {
                $scoped = $registry->withFile($name);

                $reader->readTags($scoped, $document->get('tags'));
                $reader->declare($scoped, $document, $name);
            }
        }

        $result = [];

        foreach (array_keys($documents) as $fileName) {
            if (!$registry->isFragment($fileName)) {
                $result[$fileName] = $reader->readDocument($registry->withFile($fileName), $documents, $fileName);
            }
        }

        if ($result === [] && $documents !== []) {
            throw new InvalidDocumentOpenapiException(
                'None of the files is an OpenAPI document: a file without the "openapi" field is read '
                . 'in the dialect of the document that refers to it, so pass that document too.',
            );
        }

        // `redocly split` moves every component into a file and keeps no declaration of it,
        // so a component nothing used becomes a file nothing refers to; its directory says
        // what it holds
        foreach ($registry->unreferencedFragments() as $file) {
            $registry->adopt($file, self::kindByDirectory($file) ?? throw new InvalidDocumentOpenapiException(sprintf(
                'Nothing refers to "%s": a file without the "openapi" field is read where a document refers '
                . 'to it, as what that place expects — or, in a components/<section>/ directory, as a component.',
                $file,
            )), self::soleDialect($registry, $result, $file));
        }

        // in the order the files were passed
        $ordered = [];

        foreach (array_keys($documents) as $fileName) {
            $ordered[$fileName] = $registry->isFragment($fileName)
                ? self::fragmentOf($registry->fragment($fileName), $fileName)
                : $result[$fileName] ?? throw new InvalidDocumentOpenapiException(
                    sprintf('Document "%s" could not be read.', $fileName),
                );
        }

        if ($strict) {
            self::assertEverythingRead($reads, $documents);
        }

        return $ordered;
    }

    public static function read(string $content, ?DecoderInterface $decoder = null, bool $strict = true): Openapi
    {
        $result = self::readAll(['openapi.json' => $content], $decoder, $strict);

        return $result['openapi.json'] ?? throw new InvalidDocumentOpenapiException('Document could not be read.');
    }

    /**
     * The specification allows an object only the fields it declares and the `x-*`
     * extensions, so anything else would be dropped and would silently disappear when the
     * document is written back. Strict reading names such places; `strict: false` allows
     * them.
     *
     * @param array<string, Node> $documents
     */
    private static function assertEverythingRead(Reads $reads, array $documents): void
    {
        $unread = [];

        foreach ($documents as $document) {
            $unread = [...$unread, ...$reads->unread($document->value, $document->path)];
        }

        if ($unread === []) {
            return;
        }

        $shown = array_slice($unread, 0, self::UNREAD_SHOWN);

        throw new InvalidDocumentOpenapiException(sprintf(
            'The specification does not define %s: %s%s. Pass strict: false to read the document without %s.',
            count($unread) === 1 ? 'this field' : 'these fields',
            implode(', ', $shown),
            count($unread) > count($shown) ? sprintf(' and %d more', count($unread) - count($shown)) : '',
            count($unread) === 1 ? 'it' : 'them',
        ));
    }

    /**
     * @param array<string, Node> $documents
     */
    private function readDocument(Registry $registry, array $documents, string $fileName): Openapi
    {
        $document = $documents[$fileName] ?? throw new InvalidDocumentOpenapiException(
            sprintf('Document "%s" was not passed to the reader.', $fileName),
        );

        $components = new ComponentsReader($registry, new SchemaReader($registry));
        $tags = $this->readTags($registry, $document->get('tags'));
        $paths = new PathsReader($registry, $components);

        return new Openapi(
            info: $this->readInfo($document->get('info')),
            components: $this->readComponents($registry, $components, $paths, $fileName),
            paths: $paths->paths($document->get('paths')),
            servers: $this->readServers($document->get('servers')),
            security: $paths->rootSecurity($document->get('security')),
            tags: $tags === [] ? null : new Tags(...array_values($tags)),
            externalDocs: $this->readExternalDocs($document->get('externalDocs')),
            version: $this->readVersion($document),
            jsonSchemaDialect: $document->get('jsonSchemaDialect')->stringOrNull(),
            webhooks: $document->has('webhooks') ? $paths->pathItems($document->get('webhooks')) : null,
            extensions: $document->extensions(),
            self: $document->get('$self')->stringOrNull(),
        );
    }

    private function declare(Registry $registry, Node $document, string $fileName): void
    {
        $components = $document->get('components');

        foreach ($components->get('schemas')->map() as $name => $node) {
            $this->declareSchema($registry, $fileName . '#/components/schemas/' . self::escape((string) $name), $node);
        }

        foreach (self::SECTIONS as $section => $method) {
            foreach ($components->get($section)->map() as $name => $node) {
                $registry->declare(
                    $fileName . '#/components/' . $section . '/' . self::escape((string) $name),
                    $node,
                    static fn (Node $item): object => self::readSection($registry, $method, $item),
                );
            }
        }

        foreach ($components->get('pathItems')->map() as $name => $node) {
            $this->declarePath($registry, $fileName . '#/components/pathItems/' . self::escape((string) $name), $node);
        }

        // A Callback Object is a map of expressions rather than a single object, so it is
        // declared here instead of among SECTIONS: the paths reader builds it
        foreach ($components->get('callbacks')->map() as $name => $node) {
            $this->declareCallbackComponent(
                $registry,
                $fileName . '#/components/callbacks/' . self::escape((string) $name),
                $node,
            );
        }

        foreach ($document->get('paths')->map() as $template => $node) {
            $this->declarePath($registry, $fileName . '#/paths/' . self::escape((string) $template), $node);
        }

        // A Path Item Object lives in four places, and an operation in any of them is an
        // operation of this document: a Link may name it, and `operationId` "MUST be
        // resolved within the scope of the OpenAPI Description".
        foreach ($document->get('webhooks')->map() as $name => $node) {
            $this->declarePath($registry, $fileName . '#/webhooks/' . self::escape((string) $name), $node);
        }
    }

    /**
     * What a file holds by the directory `redocly split` puts it in:
     * `components/schemas/User.yaml` is a schema.
     */
    private static function kindByDirectory(string $file): ?string
    {
        if (preg_match('{(?:^|/)components/([^/]+)/[^/]+$}', $file, $match) !== 1) {
            return null;
        }

        return [
            'schemas' => 'schema',
            'responses' => 'response',
            'parameters' => 'parameterComponent',
            'examples' => 'example',
            'requestBodies' => 'requestBody',
            'headers' => 'header',
            'links' => 'link',
            'callbacks' => 'callback',
            'pathItems' => 'path',
            'mediaTypes' => 'mediaType',
        ][$match[1]] ?? null;
    }

    /**
     * The document a file nothing refers to is read for: any, when they all speak one
     * version of OpenAPI.
     *
     * @param array<string, Openapi> $documents
     */
    private static function soleDialect(Registry $registry, array $documents, string $file): string
    {
        $result = null;

        foreach ($documents as $fileName => $document) {
            $result ??= [$fileName, $document->version->featureSet()];

            if ($document->version->featureSet() !== $result[1]) {
                throw new InvalidDocumentOpenapiException(sprintf(
                    'Nothing refers to "%s", and the documents speak different versions of OpenAPI: a file '
                    . 'without the "openapi" field is read in the dialect of the document that refers to it.',
                    $file,
                ));
            }
        }

        return $result[0] ?? $registry->documentFile();
    }

    /**
     * A file that holds one object is declared the way a component is: by what it holds.
     */
    private function declareFragment(Registry $registry, string $file, string $kind, Node $node): void
    {
        $pointer = $file . '#';

        match ($kind) {
            'schema' => $this->declareSchema($registry, $pointer, $node),
            'path' => $this->declarePath($registry, $pointer, $node),
            'callback' => $this->declareCallbackComponent($registry, $pointer, $node),
            'example', 'parameterComponent', 'header', 'requestBody', 'response', 'link', 'mediaType' => $registry->declare(
                $pointer,
                $node,
                static fn (Node $item): object => self::readSection($registry, $kind, $item),
            ),
            default => throw new InvalidDocumentOpenapiException(sprintf(
                'A reference points at "%s", but no file of its own can stand in that place.',
                $file,
            )),
        };
    }

    /**
     * @return AbstractSchema|Content|ContentParameter|Example|HeaderSchemaParameter|Link|Parameter|Path|PathItems|RequestBody|Response
     */
    private static function fragmentOf(object $item, string $file): object
    {
        if ($item instanceof DeferredSchema) {
            $item = $item->resolve();
        }

        return match (true) {
            $item instanceof AbstractSchema,
            $item instanceof Content,
            $item instanceof ContentParameter,
            $item instanceof Example,
            $item instanceof HeaderSchemaParameter,
            $item instanceof Link,
            $item instanceof Parameter,
            $item instanceof Path,
            $item instanceof PathItems,
            $item instanceof RequestBody,
            $item instanceof Response => $item,
            default => throw new InvalidDocumentOpenapiException(sprintf('"%s" holds %s.', $file, $item::class)),
        };
    }

    private function declareCallbackComponent(Registry $registry, string $pointer, Node $node): void
    {
        $registry->declare(
            $pointer,
            $node,
            static fn (Node $item): object => self::pathsReader($registry)->callback($item),
        );

        $this->declareCallback($registry, $pointer, $node);
    }

    /**
     * The Path Items of a Callback Object: their operations carry ids of their own.
     */
    private function declareCallback(Registry $registry, string $pointer, Node $node): void
    {
        foreach ($node->extensibleMap() as $expression => $item) {
            $this->declarePath($registry, $pointer . '/' . self::escape((string) $expression), $item);
        }
    }

    private function declarePath(Registry $registry, string $pointer, Node $node): void
    {
        $registry->declare(
            $pointer,
            $node,
            static fn (Node $item): object => self::pathsReader($registry)->buildPath($item),
        );

        $operations = [];

        foreach (self::METHODS as $method) {
            if ($node->has($method)) {
                $operations[$method] = $node->get($method);
            }
        }

        // 3.2: the methods without a field of their own
        foreach ($node->get('additionalOperations')->map() as $method => $operationNode) {
            $operations['additionalOperations/' . self::escape((string) $method)] = $operationNode;
        }

        foreach ($operations as $place => $operationNode) {
            $operationPointer = $pointer . '/' . $place;

            $registry->declare(
                $operationPointer,
                $operationNode,
                static fn (Node $item): object => self::pathsReader($registry)->buildOperation($item),
            );

            $id = $operationNode->get('operationId')->stringOrNull();

            if ($id !== null) {
                $registry->declareOperationId($id, $operationPointer);
            }

            // an operation's callbacks hold Path Items of their own, down to any depth
            foreach ($operationNode->get('callbacks')->extensibleMap() as $name => $callback) {
                $this->declareCallback(
                    $registry,
                    $operationPointer . '/callbacks/' . self::escape((string) $name),
                    $callback,
                );
            }
        }
    }

    private function declareSchema(Registry $registry, string $pointer, Node $node): void
    {
        $registry->declare(
            $pointer,
            $node,
            static fn (Node $item): AbstractSchema => (new SchemaReader($registry))->readComponentSchema($item),
        );

        foreach ($node->get('$defs')->map() as $name => $child) {
            $this->declareSchema($registry, $pointer . '/$defs/' . self::escape((string) $name), $child);
        }
    }

    private static function readSection(Registry $registry, string $method, Node $node): object
    {
        $reader = new ComponentsReader($registry, new SchemaReader($registry));

        return match ($method) {
            'example' => $reader->buildExample($node),
            'parameterComponent' => $reader->buildParameterComponent($node),
            'header' => $reader->buildHeader($node),
            'requestBody' => $reader->buildRequestBody($node),
            'response' => $reader->buildResponse($node),
            'link' => $reader->buildLink($node),
            'mediaType' => $reader->buildMediaType($node),
            default => $reader->buildSecurityScheme($node),
        };
    }

    private static function pathsReader(Registry $registry): PathsReader
    {
        return new PathsReader($registry, new ComponentsReader($registry, new SchemaReader($registry)));
    }

    private function readComponents(
        Registry $registry,
        ComponentsReader $components,
        PathsReader $paths,
        string $fileName,
    ): Components {
        $node = $registry->document($fileName)->get('components');

        return new Components(
            examples: $components->examples($node->get('examples')),
            pathItems: $node->has('pathItems') ? $paths->pathItems($node->get('pathItems')) : null,
            schemas: $this->readComponentSchemas($registry, $fileName),
            parameters: $components->parameterComponents($node->get('parameters')),
            headers: $components->headers($node->get('headers')),
            requestBodies: $components->requestBodies($node->get('requestBodies')),
            responses: $node->has('responses') ? $components->responses($node->get('responses')) : null,
            securitySchemes: $components->securitySchemes($node->get('securitySchemes')),
            links: $components->links($node->get('links')),
            callbacks: $components->callbacks($node->get('callbacks'), $paths),
            extensions: $node->extensions(),
            mediaTypes: $components->mediaTypes($node->get('mediaTypes')),
        );
    }

    private function readComponentSchemas(Registry $registry, string $fileName): ?UntypedSchemas
    {
        $prefix = $fileName . '#/components/schemas/';
        $items = [];

        foreach ($registry->pointers($prefix) as $pointer) {
            $name = substr($pointer, strlen($prefix));

            // nested $defs belong inside their own schema, not in components
            if (str_contains($name, '/')) {
                continue;
            }

            $schema = $registry->resolve($pointer);

            $items[$name] = $schema instanceof AbstractSchema
                ? $schema
                : throw new InvalidDocumentOpenapiException(sprintf('"%s" is not a schema.', $pointer));
        }

        return $items === [] ? null : UntypedSchemas::fromArray($items);
    }

    private function readVersion(Node $document): Version
    {
        $value = $document->get('openapi')->string();

        return Version::tryFrom($value) ?? throw $document->get('openapi')->unexpected(
            'a supported OpenAPI version (3.0.0-3.0.4, 3.1.0-3.1.2, 3.2.0, 3.2.1)',
        );
    }

    private function readInfo(Node $node): Info
    {
        if ($node->isMissing()) {
            throw $node->unexpected('an info object');
        }

        $contact = $node->get('contact');
        $license = $node->get('license');

        return new Info(
            title: $node->get('title')->string(),
            version: $node->get('version')->string(),
            summary: $node->get('summary')->stringOrNull(),
            description: $node->get('description')->stringOrNull(),
            termsOfService: $node->get('termsOfService')->stringOrNull(),
            contact: $contact->isMissing() ? null : new Info\Contact(
                name: $contact->get('name')->stringOrNull(),
                url: $contact->get('url')->stringOrNull(),
                email: $contact->get('email')->stringOrNull(),
                extensions: $contact->extensions(),
            ),
            license: $license->isMissing() ? null : new Info\License(
                name: $license->get('name')->string(),
                url: $license->get('url')->stringOrNull(),
                identifier: $license->get('identifier')->stringOrNull(),
                extensions: $license->extensions(),
            ),
            extensions: $node->extensions(),
        );
    }

    private function readServers(Node $node): ?Servers
    {
        $items = [];

        foreach ($node->list() as $item) {
            $variables = [];

            foreach ($item->get('variables')->map() as $name => $variable) {
                $enum = $variable->get('enum');

                $variables[$name] = new Servers\Variable(
                    default: $variable->get('default')->string(),
                    enum: $enum->isMissing() ? null : new Strings(...$enum->strings()),
                    description: $variable->get('description')->stringOrNull(),
                    extensions: $variable->extensions(),
                );
            }

            $items[] = new Servers\Server(
                url: $item->get('url')->string(),
                description: $item->get('description')->stringOrNull(),
                variables: $variables === [] ? null : Servers\Variables::fromArray($variables),
                extensions: $item->extensions(),
                name: $item->get('name')->stringOrNull(),
            );
        }

        return $items === [] ? null : new Servers(...$items);
    }

    /**
     * @return array<string, Tags\Tag>
     */
    private function readTags(Registry $registry, Node $node): array
    {
        $nodes = [];

        foreach ($node->list() as $item) {
            $nodes[$item->get('name')->string()] = $item;
        }

        $items = [];

        foreach (array_keys($nodes) as $name) {
            $this->readTag($registry, (string) $name, $nodes, $items, []);
        }

        return $items;
    }

    /**
     * A tag is built after its parent (3.2), which is written by name: the parent is a
     * tag of this document, or of another one, or — if nobody declares it — a bare tag
     * that the build then refuses.
     *
     * @param array<string, Node> $nodes
     * @param array<string, Tags\Tag> $items
     * @param array<string, true> $path the tags whose parents are being read, for cycles
     */
    private function readTag(Registry $registry, string $name, array $nodes, array &$items, array $path): Tags\Tag
    {
        if (isset($items[$name])) {
            return $items[$name];
        }

        $item = $nodes[$name] ?? null;

        if ($item === null) {
            return $registry->tag($name);
        }

        if (isset($path[$name])) {
            throw new InvalidDocumentOpenapiException(sprintf(
                '%s: tag "%s" is nested under itself; "circular references between parent and child tags MUST NOT be used".',
                $item->path,
                $name,
            ));
        }

        $parent = $item->get('parent')->stringOrNull();

        $registry->declareTag($name, new Tags\Tag(
            name: $name,
            description: $item->get('description')->stringOrNull(),
            externalDocs: $this->readExternalDocs($item->get('externalDocs')),
            extensions: $item->extensions(),
            summary: $item->get('summary')->stringOrNull(),
            parent: $parent === null ? null : $this->readTag($registry, $parent, $nodes, $items, [...$path, $name => true]),
            kind: $item->get('kind')->stringOrNull(),
        ));

        return $items[$name] = $registry->tag($name);
    }

    private function readExternalDocs(Node $node): ?ExternalDocs
    {
        if ($node->isMissing()) {
            return null;
        }

        return new ExternalDocs(
            url: $node->get('url')->string(),
            description: $node->get('description')->stringOrNull(),
            extensions: $node->extensions(),
        );
    }

    private static function escape(string $value): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $value);
    }
}
