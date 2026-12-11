<?php

declare(strict_types = 1);

namespace Tests;

use Closure;
use EugeneErg\OpenApi\Builder;
use EugeneErg\OpenApi\Components;
use EugeneErg\OpenApi\Components\Examples;
use EugeneErg\OpenApi\Components\Examples\Example;
use EugeneErg\OpenApi\Components\Parameters;
use EugeneErg\OpenApi\Components\RequestBodies;
use EugeneErg\OpenApi\Components\Responses;
use EugeneErg\OpenApi\Components\Schemas;
use EugeneErg\OpenApi\Components\Schemas\Abstract\Discriminator;
use EugeneErg\OpenApi\Components\Schemas\Abstract\NodeType;
use EugeneErg\OpenApi\Components\Schemas\Abstract\Xml;
use EugeneErg\OpenApi\Components\SecuritySchemes;
use EugeneErg\OpenApi\Components\SecuritySchemes\Oauth2Security;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Exceptions\OpenapiExceptionInterface;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths;
use EugeneErg\OpenApi\Reader;
use EugeneErg\OpenApi\Reader\Uri;
use EugeneErg\OpenApi\Servers;
use EugeneErg\OpenApi\Tags;
use EugeneErg\OpenApi\Version;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * What OpenAPI 3.2 added around the schemas: the schemas themselves are the same JSON
 * Schema 2020-12 as in 3.1, and are covered with it.
 */
final class Oas32Test extends TestCase
{
    public function testVersionsGroupIntoFeatureSets(): void
    {
        self::assertSame('3.2', Version::V321->featureSet());
        self::assertTrue(Version::V320->isV31());
        self::assertTrue(Version::V320->isV32());
        self::assertFalse(Version::V312->isV32());
        self::assertFalse(Version::V304->isV31());
    }

    public function testSelfIsRefusedBefore32(): void
    {
        $this->expectException(InvalidArgumentOpenapiException::class);
        $this->expectExceptionMessage('$self was introduced in OpenAPI 3.2 and cannot be used with 3.1.1');

        new Openapi(info: self::info(), version: Version::V311, self: 'https://example.com/openapi.json');
    }

    /**
     * "The patch version SHOULD NOT be considered by tooling": 3.2.0 and 3.2.1 are one
     * feature set, and documents of the two refer to each other freely.
     */
    public function testPatchVersionsReferToEachOther(): void
    {
        $user = new Schemas\Object\Schema();
        $built = (new Builder(...[
            'a.json' => new Openapi(
                info: self::info(),
                components: new Components(schemas: new Schemas\Untyped\Schemas(User: $user)),
                version: Version::V320,
            ),
            'b.json' => new Openapi(
                info: self::info(),
                components: new Components(schemas: new Schemas\Untyped\Schemas(
                    List: new Schemas\Array\Schema(items: $user),
                )),
                version: Version::V321,
            ),
        ]))->encode();

        self::assertStringContainsString('"$ref": "a.json#/components/schemas/User"', $built['b.json'] ?? '');
    }

    /**
     * A relative reference is resolved against the `$self` of the document it stands in,
     * and the target is the document whose `$self` it reaches — whatever the file name.
     */
    public function testReferencesAreResolvedAgainstSelf(): void
    {
        $documents = Reader::readAll([
            'one.json' => self::json([
                'openapi' => '3.2.0',
                '$self' => 'https://example.com/specs/common/types.json',
                'info' => ['title' => 'Types', 'version' => '1'],
                'components' => ['schemas' => ['Id' => ['type' => 'integer']]],
            ]),
            'two.json' => self::json([
                'openapi' => '3.2.0',
                '$self' => 'https://example.com/specs/v1/api.json',
                'info' => ['title' => 'Api', 'version' => '1'],
                'components' => ['schemas' => ['Pair' => ['type' => 'object', 'properties' => [
                    'relative' => ['$ref' => '../common/types.json#/components/schemas/Id'],
                    'absolute' => ['$ref' => 'https://example.com/specs/common/types.json#/components/schemas/Id'],
                ]]]],
            ]),
        ]);

        $id = ($documents['one.json'] ?? null)?->components->schemas->items['Id'] ?? null;
        $pair = ($documents['two.json'] ?? null)?->components->schemas->items['Pair'] ?? null;

        self::assertNotNull($id);
        self::assertInstanceOf(Schemas\Object\Schema::class, $pair);
        self::assertSame($id, $pair->properties->items['relative']->schema ?? null);
        self::assertSame($id, $pair->properties->items['absolute']->schema ?? null);
        self::assertSame('https://example.com/specs/v1/api.json', ($documents['two.json'] ?? null)?->self);
    }

    /**
     * @dataProvider provideRefusedCases
     *
     * @param Closure(): mixed $build
     */
    public function testRefused(Closure $build, string $message): void
    {
        $this->expectException(OpenapiExceptionInterface::class);
        $this->expectExceptionMessage($message);

        $build();
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function provideRefusedCases(): iterable
    {
        $operation = new Paths\Operation(responses: new Responses(x200: new Responses\Response(description: 'OK')));

        // "This map MUST NOT contain any entry for the methods that can be defined by
        // other fixed fields", whatever the capitalization
        yield 'a fixed method among the additional ones' => [
            static fn () => new Paths\Operations(Post: $operation),
            'Post has a field of its own in a Path Item, "post"',
        ];

        yield 'QUERY among the additional ones' => [
            static fn () => new Paths\Operations(QUERY: $operation),
            'QUERY has a field of its own in a Path Item, "query"',
        ];

        yield 'not a method' => [
            static fn () => Paths\Operations::fromArray(['GET ME' => $operation]),
            '"GET ME" is not an HTTP method',
        ];

        yield 'QUERY in 3.1' => [
            static fn () => self::build(new Paths\Path(query: $operation), Version::V311),
            'The QUERY method is only available since OpenAPI 3.2, got 3.1.1',
        ];

        yield 'additionalOperations in 3.1' => [
            static fn () => self::build(
                new Paths\Path(additionalOperations: new Paths\Operations(PURGE: $operation)),
                Version::V311,
            ),
            'additionalOperations is only available since OpenAPI 3.2',
        ];

        yield 'a response without a description in 3.1' => [
            static fn () => self::build(
                new Paths\Path(get: new Paths\Operation(responses: new Responses(x200: new Responses\Response()))),
                Version::V311,
            ),
            'A response must have a description in OpenAPI 3.1.1; it became optional in 3.2',
        ];

        yield 'a summary of a response in 3.0' => [
            static fn () => self::build(
                new Paths\Path(get: new Paths\Operation(responses: new Responses(
                    x200: new Responses\Response(description: 'OK', summary: 'OK'),
                ))),
                Version::V303,
            ),
            'The summary of a response is only available since OpenAPI 3.2, got 3.0.3',
        ];

        $whole = new Parameters\ContentParameter('application/json', new RequestBodies\Content());
        $part = new Parameters\Query\SchemaParameter(new Schemas\String\Schema());

        // "MUST NOT appear in the same operation (or in the operation's path-item) as any
        // `in: "query"` parameters"
        yield 'querystring beside query' => [
            static fn () => new Parameters\Parameters(
                queries: new Parameters\Query\Queries(name: $part),
                querystring: new Parameters\Querystring\Querystrings(all: $whole),
            ),
            'cannot be combined with query parameters',
        ];

        yield 'querystring on the operation, query on its path' => [
            static fn () => new Openapi(
                info: self::info(),
                paths: new Paths(...['/users' => new Paths\Path(
                    get: new Paths\Operation(
                        responses: new Responses(x200: new Responses\Response(description: 'OK')),
                        parameters: new Parameters\Parameters(
                            querystring: new Parameters\Querystring\Querystrings(all: $whole),
                        ),
                    ),
                    parameters: new Parameters\Parameters(queries: new Parameters\Query\Queries(name: $part)),
                )]),
                version: Version::V320,
            ),
            'cannot be combined with query parameters',
        ];

        // "MUST NOT appear more than once"
        yield 'two querystring parameters' => [
            static fn () => new Parameters\Querystring\Querystrings(one: $whole, two: $whole),
            'at most one of it',
        ];

        yield 'querystring in 3.1' => [
            static fn () => self::build(new Paths\Path(get: new Paths\Operation(
                responses: new Responses(x200: new Responses\Response(description: 'OK')),
                parameters: new Parameters\Parameters(querystring: new Parameters\Querystring\Querystrings(all: $whole)),
            )), Version::V311),
            'A querystring parameter is only available since OpenAPI 3.2',
        ];

        yield 'a querystring component in 3.1' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                components: new Components(parameters: new Parameters(
                    All: new Parameters\Parameter('all', new Parameters\CustomParameter(Parameters\In::Querystring, $whole)),
                )),
                version: Version::V311,
            )]))->prepareToSave(),
            'A querystring parameter is only available since OpenAPI 3.2',
        ];

        yield 'a querystring without content' => [
            static fn () => Reader::read(self::json([
                'openapi' => '3.2.0',
                'info' => ['title' => 'x', 'version' => '1'],
                'paths' => ['/a' => ['get' => [
                    'parameters' => [['name' => 'q', 'in' => 'querystring', 'schema' => ['type' => 'string']]],
                    'responses' => ['200' => ['description' => 'OK']],
                ]]],
            ])),
            'a querystring parameter "MUST be specified using the content field"',
        ];

        yield 'the cookie style in 3.1' => [
            static fn () => self::build(new Paths\Path(get: new Paths\Operation(
                responses: new Responses(x200: new Responses\Response(description: 'OK')),
                parameters: new Parameters\Parameters(cookies: new Parameters\Cookie\Cookies(
                    session: new Parameters\Cookie\SchemaParameter(
                        new Schemas\String\Schema(),
                        style: Parameters\Cookie\Style::Cookie,
                    ),
                )),
            )), Version::V311),
            'The cookie style is only available since OpenAPI 3.2',
        ];

        // it "only applies to in and style values that automatically percent-encode"
        yield 'allowReserved with the cookie style' => [
            static fn () => new Parameters\Cookie\SchemaParameter(
                new Schemas\String\Schema(),
                style: Parameters\Cookie\Style::Cookie,
                allowReserved: true,
            ),
            'allowReserved applies only to cookies of the form style',
        ];

        yield 'allowReserved on a path parameter in 3.1' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                paths: new Paths(...['/files/{path}' => new Paths\Path(
                    get: new Paths\Operation(responses: new Responses(x200: new Responses\Response(description: 'OK'))),
                    parameters: new Parameters\Parameters(paths: new Parameters\Path\Paths(
                        path: new Parameters\Path\SchemaParameter(new Schemas\String\Schema(), allowReserved: true),
                    )),
                )]),
                version: Version::V311,
            )]))->prepareToSave(),
            'allowReserved on a path parameter is only available since OpenAPI 3.2',
        ];

        $root = new Tags\Tag('accounts');
        $child = new Tags\Tag('users', parent: $root);

        // "The named tag MUST exist in the API description"
        yield 'a parent tag declared nowhere' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                tags: new Tags($child),
                version: Version::V320,
            )]))->prepareToSave(),
            'openapi.json/tags: Tag "users" is nested under "accounts", which is not declared',
        ];

        yield 'a parent tag in 3.1' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                tags: new Tags($root, $child),
                version: Version::V311,
            )]))->prepareToSave(),
            'The parent of a tag is only available since OpenAPI 3.2',
        ];

        // "circular references between parent and child tags MUST NOT be used": objects
        // cannot form a cycle, a document can
        yield 'tags nested under each other' => [
            static fn () => Reader::read(self::json([
                'openapi' => '3.2.0',
                'info' => ['title' => 'x', 'version' => '1'],
                'tags' => [['name' => 'a', 'parent' => 'b'], ['name' => 'b', 'parent' => 'a']],
            ])),
            'tag "a" is nested under itself',
        ];

        yield 'two servers of one name' => [
            static fn () => new Servers(
                new Servers\Server('https://a.example.com', name: 'main'),
                new Servers\Server('https://b.example.com', name: 'main'),
            ),
            'Two servers are named "main"',
        ];

        yield 'a named server in 3.1' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                servers: new Servers(new Servers\Server('https://a.example.com', name: 'main')),
                version: Version::V311,
            )]))->prepareToSave(),
            'openapi.json/servers: The name of a server is only available since OpenAPI 3.2',
        ];

        $byPosition = new RequestBodies\Content(
            prefixEncoding: new RequestBodies\PrefixEncoding(new RequestBodies\Encoding(contentType: 'image/png')),
        );

        // "SHALL only apply when the media type is multipart"
        yield 'prefixEncoding on JSON' => [
            static fn () => RequestBodies\Contents::fromArray(['application/json' => $byPosition]),
            'prefixEncoding and itemEncoding apply only to multipart content, not to "application/json"',
        ];

        // "This field MUST NOT be present if prefixEncoding or itemEncoding are present"
        yield 'encoding by name and by position at once' => [
            static fn () => new RequestBodies\Content(
                encoding: new RequestBodies\Encodings(file: new RequestBodies\Encoding(contentType: 'image/png')),
                itemEncoding: new RequestBodies\Encoding(contentType: 'image/png'),
            ),
            'use one or the other',
        ];

        yield 'nested encoding by name and by position at once' => [
            static fn () => new RequestBodies\Encoding(
                encoding: new RequestBodies\Encodings(file: new RequestBodies\Encoding(contentType: 'image/png')),
                prefixEncoding: new RequestBodies\PrefixEncoding(),
            ),
            'use one or the other',
        ];

        yield 'itemSchema in 3.1' => [
            static fn () => self::build(new Paths\Path(get: new Paths\Operation(responses: new Responses(
                x200: new Responses\Response(
                    description: 'OK',
                    content: RequestBodies\Contents::fromArray([
                        'application/jsonl' => new RequestBodies\Content(itemSchema: new Schemas\Object\Schema()),
                    ]),
                ),
            ))), Version::V311),
            'itemSchema is only available since OpenAPI 3.2',
        ];

        yield 'components.mediaTypes in 3.1' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                components: new Components(mediaTypes: new Components\MediaTypes(Batch: $byPosition)),
                version: Version::V311,
            )]))->prepareToSave(),
            'components.mediaTypes is only available since OpenAPI 3.2',
        ];

        yield 'a nested encoding in 3.1' => [
            static fn () => self::build(new Paths\Path(post: new Paths\Operation(
                responses: new Responses(x200: new Responses\Response(description: 'OK')),
                requestBody: new RequestBodies\RequestBody(RequestBodies\Contents::fromArray([
                    'multipart/form-data' => new RequestBodies\Content(encoding: new RequestBodies\Encodings(
                        parts: new RequestBodies\Encoding(encoding: new RequestBodies\Encodings(
                            inner: new RequestBodies\Encoding(contentType: 'text/plain'),
                        )),
                    )),
                ])),
            )), Version::V311),
            'A nested encoding is only available since OpenAPI 3.2',
        ];

        $device = Oauth2Security\Flows::createDeviceAuthorization(new Oauth2Security\Flows\DeviceAuthorizationFlow(
            deviceAuthorizationUrl: 'https://auth.example.com/device',
            tokenUrl: 'https://auth.example.com/token',
            scopes: new Oauth2Security\Flows\Scopes(),
        ));

        yield 'the device flow in 3.1' => [
            static fn () => new Openapi(
                info: self::info(),
                components: new Components(securitySchemes: new SecuritySchemes(tv: new Oauth2Security\Scheme($device))),
                version: Version::V311,
            ),
            'the deviceAuthorization flow was introduced in OpenAPI 3.2 and cannot be used with 3.1.1',
        ];

        yield 'a deprecated scheme and server metadata in 3.0' => [
            static fn () => new Openapi(
                info: self::info(),
                components: new Components(securitySchemes: new SecuritySchemes(
                    key: new SecuritySchemes\BasicHttpSecurityScheme(deprecated: true),
                    tv: new Oauth2Security\Scheme($device, oauth2MetadataUrl: 'https://auth.example.com/meta'),
                )),
            ),
            'deprecated security schemes, oauth2MetadataUrl, the deviceAuthorization flow were introduced in OpenAPI 3.2',
        ];

        $data = new Schemas\Untyped\Value('Tom');

        // dataValue: "If this field is present, value MUST be absent"
        yield 'value beside dataValue' => [
            static fn () => new Example(value: $data, dataValue: $data),
            'Example cannot have value beside dataValue or serializedValue',
        ];

        yield 'serializedValue beside externalValue' => [
            static fn () => new Example(externalValue: 'https://example.com/tom.xml', serializedValue: '<pet/>'),
            'Example cannot have both serializedValue and externalValue',
        ];

        yield 'dataValue in 3.1' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                components: new Components(examples: new Examples(Tom: new Example(dataValue: $data))),
                version: Version::V311,
            )]))->prepareToSave(),
            'dataValue of an example is only available since OpenAPI 3.2',
        ];

        // attribute and wrapped: "If nodeType is present, this field MUST NOT be present"
        yield 'nodeType beside attribute' => [
            static fn () => new Xml(attribute: true, nodeType: NodeType::Attribute),
            'An XML object with nodeType has no attribute or wrapped',
        ];

        yield 'nodeType in 3.1' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                components: new Components(schemas: new Schemas\Untyped\Schemas(
                    Name: new Schemas\String\Schema(xml: new Xml(nodeType: NodeType::Text)),
                )),
                version: Version::V311,
            )]))->prepareToSave(),
            'nodeType of an XML object is only available since OpenAPI 3.2',
        ];

        $cat = new Schemas\Object\Schema();
        $other = new Schemas\Object\Schema();

        yield 'defaultMapping to a schema registered nowhere' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                components: new Components(schemas: new Schemas\Untyped\Schemas(
                    Cat: $cat,
                    Pet: new Schemas\Untyped\Schema(
                        oneOf: new Schemas\Untyped\Schemas($cat, $other),
                        discriminator: new Discriminator('petType', defaultMapping: $other),
                    ),
                )),
                version: Version::V320,
            )]))->prepareToSave(),
            'defaultMapping must point to a schema registered in components.schemas',
        ];

        yield 'defaultMapping in 3.1' => [
            static fn () => (new Builder(...['openapi.json' => new Openapi(
                info: self::info(),
                components: new Components(schemas: new Schemas\Untyped\Schemas(
                    Cat: $cat,
                    Pet: new Schemas\Untyped\Schema(
                        oneOf: new Schemas\Untyped\Schemas($cat),
                        discriminator: new Discriminator('petType', defaultMapping: $cat),
                    ),
                )),
                version: Version::V311,
            )]))->prepareToSave(),
            'defaultMapping of a discriminator is only available since OpenAPI 3.2',
        ];

        // the template of the path holds for the additional methods as for the others
        yield 'a path parameter missing on an additional method' => [
            static fn () => new Openapi(
                info: self::info(),
                paths: new Paths(...['/users/{id}' => new Paths\Path(
                    additionalOperations: new Paths\Operations(PURGE: $operation),
                )]),
                version: Version::V320,
            ),
            'Operation PURGE /users/{id} has no path parameter for {id}',
        ];
    }

    /**
     * A tag may be nested under a tag of another document of the same description: the
     * parent is looked up by name among all of them.
     */
    public function testAParentTagMayLiveInAnotherDocument(): void
    {
        $documents = Reader::readAll([
            'a.json' => self::json([
                'openapi' => '3.2.0',
                'info' => ['title' => 'A', 'version' => '1'],
                'tags' => [['name' => 'users', 'parent' => 'accounts']],
            ]),
            'b.json' => self::json([
                'openapi' => '3.2.0',
                'info' => ['title' => 'B', 'version' => '1'],
                'tags' => [['name' => 'accounts', 'kind' => 'nav']],
            ]),
        ]);

        $built = (new Builder(...$documents))->encode();

        self::assertStringContainsString('"parent": "accounts"', $built['a.json'] ?? '');
    }

    /**
     * A value of `mapping` or `defaultMapping` may be a schema name: `defaultMapping:
     * OtherPet` is the example of the specification itself.
     */
    public function testMappingValuesMayBeSchemaNames(): void
    {
        $openapi = Reader::read(self::json([
            'openapi' => '3.2.0',
            'info' => ['title' => 'Pets', 'version' => '1'],
            'components' => ['schemas' => [
                'Cat' => ['type' => 'object'],
                'OtherPet' => ['type' => 'object'],
                'Pet' => [
                    'oneOf' => [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/OtherPet']],
                    'discriminator' => ['propertyName' => 'petType', 'mapping' => ['cat' => 'Cat'], 'defaultMapping' => 'OtherPet'],
                ],
            ]],
        ]));

        $schemas = $openapi->components->schemas->items;
        $pet = $schemas['Pet'] ?? null;

        self::assertInstanceOf(Schemas\Untyped\Schema::class, $pet);

        $discriminator = $pet->discriminator;

        self::assertNotNull($discriminator);
        self::assertSame($schemas['Cat'] ?? null, $discriminator->mapping->items['cat'] ?? null);
        self::assertSame($schemas['OtherPet'] ?? null, $discriminator->defaultMapping);
    }

    /**
     * @dataProvider provideUriResolutionCases
     */
    public function testUriResolution(string $reference, ?string $base, ?string $expected): void
    {
        self::assertSame($expected, Uri::resolve($reference, $base));
    }

    /**
     * @return iterable<string, array{string, ?string, ?string}>
     */
    public static function provideUriResolutionCases(): iterable
    {
        $base = 'https://example.com/a/b/c.json';

        yield 'sibling' => ['d.json', $base, 'https://example.com/a/b/d.json'];

        yield 'parent' => ['../d.json', $base, 'https://example.com/a/d.json'];

        yield 'dot' => ['./d.json', $base, 'https://example.com/a/b/d.json'];

        yield 'root' => ['/d.json', $base, 'https://example.com/d.json'];

        yield 'network path' => ['//other.org/d.json', $base, 'https://other.org/d.json'];

        yield 'absolute' => ['urn:example:types', $base, 'urn:example:types'];

        yield 'absolute with dots' => ['https://example.com/a/./x/../d.json', null, 'https://example.com/a/d.json'];

        yield 'nothing to resolve against' => ['d.json', null, null];

        yield 'relative base' => ['d.json', 'specs/c.json', null];
    }

    /**
     * @return array<string, stdClass>
     */
    private static function build(Paths\Path $path, Version $version): array
    {
        return (new Builder(...['openapi.json' => new Openapi(
            info: self::info(),
            paths: new Paths(...['/users' => $path]),
            version: $version,
        )]))->prepareToSave();
    }

    private static function info(): Info
    {
        return new Info(title: 'Example', version: '1.0.0');
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function json(array $document): string
    {
        return (string) json_encode($document);
    }
}
