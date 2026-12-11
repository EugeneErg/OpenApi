<?php

declare(strict_types = 1);

namespace Tests;

use EugeneErg\OpenApi\Builder;
use EugeneErg\OpenApi\Components;
use EugeneErg\OpenApi\Components\RequestBodies;
use EugeneErg\OpenApi\Components\Responses;
use EugeneErg\OpenApi\Components\Schemas;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths;
use EugeneErg\OpenApi\Reader;
use EugeneErg\OpenApi\Version;
use PHPUnit\Framework\TestCase;

use function array_keys;
use function json_decode;
use function json_encode;

/**
 * A description split into files, as `redocly split` lays it out: the documents, and
 * files that hold a single object — a schema, a path item, a response — referred to by
 * the file name alone, relative to the file that refers to it.
 */
final class FragmentsTest extends TestCase
{
    /**
     * Read, written back: every file comes out where it was, the references between them
     * as they were. The two places that change are normalized the way the package always
     * writes them: a link names its operation by operationId, a discriminator mapping by
     * the reference.
     */
    public function testASplitDescriptionSurvivesRoundTrip(): void
    {
        $files = self::petstore();
        $read = Reader::readDescription($files);

        self::assertSame(array_keys($files), array_keys($read));
        self::assertInstanceOf(Openapi::class, $read['openapi.json'] ?? null);
        self::assertInstanceOf(Paths\Path::class, $read['paths/pets.json'] ?? null);
        self::assertInstanceOf(Schemas\Object\Schema::class, $read['components/schemas/Dog.json'] ?? null);
        self::assertInstanceOf(Components\Parameters\Parameter::class, $read['components/parameters/Id.json'] ?? null);
        self::assertInstanceOf(Responses\Response::class, $read['components/responses/Error.json'] ?? null);

        $expected = $files;
        $expected['paths/pets.json'] = str_replace(
            '"operationRef":"pets_{id}.json#/get"',
            '"operationId":"getPet"',
            $files['paths/pets.json'] ?? '',
        );
        $expected['components/schemas/Pet.json'] = str_replace(
            '"cat":"Cat"',
            '"cat":"Cat.json"',
            $files['components/schemas/Pet.json'] ?? '',
        );

        foreach ((new Builder(...$read))->encode() as $fileName => $content) {
            self::assertEquals(json_decode($expected[$fileName] ?? 'null'), json_decode($content), $fileName);
        }
    }

    /**
     * Every kind of object a reference may point at can live in a file of its own.
     */
    public function testEveryKindOfObjectMayLiveInAFile(): void
    {
        $files = [
            'openapi.json' => '{"openapi":"3.2.0","info":{"title":"T","version":"1"},"paths":{"/a":{"post":'
                . '{"operationId":"a","requestBody":{"$ref":"bodies/A.json"},"callbacks":{"cb":{"$ref":"callbacks/Cb.json"}},'
                . '"parameters":[{"$ref":"params/P.json"}],"responses":{"200":{"description":"A.","headers":'
                . '{"X-H":{"$ref":"headers/H.json"}},"links":{"l":{"$ref":"links/L.json"}},'
                . '"content":{"application/json":{"$ref":"media/M.json"}}}}}}}}',
            'bodies/A.json' => '{"content":{"application/json":{"schema":{"type":"string"},'
                . '"examples":{"e":{"$ref":"../examples/E.json"}}}}}',
            'examples/E.json' => '{"value":"x"}',
            'callbacks/Cb.json' => '{"{$request.body#/url}":{"post":{"responses":{"204":{"description":"Ok."}}}}}',
            'params/P.json' => '{"name":"q","in":"query","schema":{"type":"string"}}',
            'headers/H.json' => '{"schema":{"type":"integer"}}',
            'links/L.json' => '{"operationId":"a"}',
            'media/M.json' => '{"schema":{"type":"object"}}',
        ];

        foreach ((new Builder(...Reader::readDescription($files)))->encode() as $fileName => $content) {
            self::assertEquals(json_decode($files[$fileName] ?? 'null'), json_decode($content), $fileName);
        }
    }

    /**
     * The file and its declaration in components are one object, and so are all the
     * references to the file: identity is what the writer deduplicates by.
     */
    public function testAFileIsOneObjectWhereverItIsReferred(): void
    {
        $read = Reader::readDescription(self::petstore());
        $document = $read['openapi.json'] ?? null;
        $dog = $read['components/schemas/Dog.json'] ?? null;

        self::assertInstanceOf(Openapi::class, $document);
        self::assertSame($dog, $document->components?->schemas?->items['Dog'] ?? null);
        self::assertSame($read['paths/pets.json'] ?? null, $document->paths?->items['/pets'] ?? null);
    }

    /**
     * readAll keeps only the documents: the objects of the other files live on inside
     * them, and writing them back gives one self-contained file — a bundle.
     */
    public function testReadAllBundlesASplitDescription(): void
    {
        $documents = Reader::readAll(self::petstore());

        self::assertSame(['openapi.json'], array_keys($documents));

        $written = (string) json_encode((new Builder(...$documents))->prepareToSave()['openapi.json'] ?? null);

        self::assertStringNotContainsString('.json', $written);
        self::assertStringContainsString('"Dog":{"type":"object"', $written);
    }

    /**
     * Builder lays the description out the same way: the objects passed as files of
     * their own are referred to by file, relative to the file that refers to them.
     */
    public function testBuilderWritesObjectsToFilesOfTheirOwn(): void
    {
        $built = (new Builder(...BuilderCases::load(__DIR__ . '/Cases/BuilderTest/Objects/split.php')))->encode();
        $again = (new Builder(...Reader::readDescription($built)))->encode();

        self::assertSame($built, $again);
    }

    public function testASchemaFileMayReferToItself(): void
    {
        $node = null;
        $node = new Schemas\Object\Schema(properties: new Schemas\Object\Properties(
            child: new Schemas\Object\Property(
                schema: new Schemas\Abstract\DeferredSchema(static function () use (&$node): Schemas\Object\Schema {
                    return $node ?? throw new InvalidArgumentOpenapiException('Not built yet.');
                }),
            ),
        ));

        $built = (new Builder(...[
            'api/openapi.json' => self::documentWith($node),
            'api/schemas/Node.json' => $node,
        ]))->prepareToSave();

        self::assertSame(
            '{"type":"object","properties":{"child":{"$ref":"#"}}}',
            json_encode($built['api/schemas/Node.json'] ?? null),
        );
        self::assertStringContainsString('"$ref":"schemas\/Node.json"', (string) json_encode($built['api/openapi.json'] ?? null));
    }

    /**
     * A file nothing refers to is written in the one dialect of the description.
     */
    public function testBuilderWritesAFileNothingRefersTo(): void
    {
        $built = (new Builder(...[
            'openapi.json' => new Openapi(info: new Info(title: 'Unused', version: '1.0.0')),
            'unused.json' => new Responses\Response(description: 'Nobody needs it.'),
        ]))->prepareToSave();

        self::assertSame('{"description":"Nobody needs it."}', json_encode($built['unused.json'] ?? null));
    }

    public function testBuilderRejectsAFileNothingRefersToAmongTwoDialects(): void
    {
        $this->expectException(InvalidArgumentOpenapiException::class);
        $this->expectExceptionMessage('Nothing refers to "unused.json", and the documents speak different versions');

        (new Builder(...[
            'a.json' => new Openapi(info: new Info(title: 'A', version: '1.0.0'), version: Version::V310),
            'b.json' => new Openapi(info: new Info(title: 'B', version: '1.0.0'), version: Version::V304),
            'unused.json' => new Responses\Response(description: 'Nobody needs it.'),
        ]))->prepareToSave();
    }

    /**
     * `redocly split` keeps no declarations in the document: a component nobody used
     * becomes a file nothing refers to, and its directory says what it holds.
     */
    public function testAFileNothingRefersToIsReadByItsDirectory(): void
    {
        $read = Reader::readDescription([
            'openapi.json' => '{"openapi":"3.1.0","info":{"title":"T","version":"1"}}',
            'components/schemas/Unused.json' => '{"type":"string"}',
            'components/responses/Unused.json' => '{"description":"Nobody needs it."}',
        ]);

        self::assertInstanceOf(Schemas\String\Schema::class, $read['components/schemas/Unused.json'] ?? null);
        self::assertInstanceOf(Responses\Response::class, $read['components/responses/Unused.json'] ?? null);
    }

    /**
     * A file that is nothing but a reference to another is a schema of its own — an alias —
     * so the two names do not merge into one.
     */
    public function testAnAliasFileStaysASchemaOfItsOwn(): void
    {
        $read = Reader::readDescription([
            'openapi.json' => '{"openapi":"3.1.0","info":{"title":"T","version":"1"}}',
            'components/schemas/Alias.json' => '{"$ref":"./Target.json"}',
            'components/schemas/Target.json' => '{"type":"string"}',
        ]);

        self::assertNotSame($read['components/schemas/Alias.json'] ?? null, $read['components/schemas/Target.json'] ?? null);
        self::assertSame(
            '{"$ref":"Target.json"}',
            json_encode((new Builder(...$read))->prepareToSave()['components/schemas/Alias.json'] ?? null),
        );
    }

    /**
     * A dynamic anchor is looked for in the file the reference names: `#node` in the file
     * itself, `Tree.json#node` in the neighbouring one.
     */
    public function testADynamicReferenceReachesAFileOfItsOwn(): void
    {
        $files = [
            'openapi.json' => '{"openapi":"3.1.0","info":{"title":"T","version":"1"},"components":{"schemas":'
                . '{"Tree":{"$ref":"schemas/Tree.json"},"Forest":{"$ref":"schemas/Forest.json"}}}}',
            'schemas/Tree.json' => '{"type":"object","$dynamicAnchor":"node","properties":{"children":'
                . '{"type":"array","items":{"$dynamicRef":"#node"}}}}',
            'schemas/Forest.json' => '{"type":"array","items":{"$dynamicRef":"Tree.json#node"}}',
        ];

        foreach ((new Builder(...Reader::readDescription($files)))->encode() as $fileName => $content) {
            self::assertEquals(json_decode($files[$fileName] ?? 'null'), json_decode($content), $fileName);
        }
    }

    /**
     * An operation without an id is named by its place: in a split description, by the
     * file of its path item.
     */
    public function testAnOperationIsNamedByTheFileOfItsPathItem(): void
    {
        $files = [
            'openapi.json' => '{"openapi":"3.1.0","info":{"title":"T","version":"1"},'
                . '"paths":{"/a":{"$ref":"paths/a.json"},"/b":{"$ref":"paths/b.json"}}}',
            'paths/a.json' => '{"get":{"responses":{"200":{"description":"A.","links":'
                . '{"toB":{"operationRef":"b.json#/get"}}}}}}',
            'paths/b.json' => '{"get":{"responses":{"200":{"description":"B."}}}}',
        ];

        foreach ((new Builder(...Reader::readDescription($files)))->encode() as $fileName => $content) {
            self::assertEquals(json_decode($files[$fileName] ?? 'null'), json_decode($content), $fileName);
        }
    }

    /**
     * One object passed as two files: the first holds it, the second is an alias, as
     * `redocly split` writes a component that is nothing but a reference to another.
     */
    public function testOneObjectAsTwoFilesIsAnAlias(): void
    {
        $schema = new Schemas\String\Schema();
        $built = (new Builder(...[
            'openapi.json' => self::documentWith($schema),
            'schemas/a.json' => $schema,
            'schemas/b.json' => $schema,
        ]))->prepareToSave();

        self::assertSame('{"type":"string"}', json_encode($built['schemas/a.json'] ?? null));
        self::assertSame('{"$ref":"a.json"}', json_encode($built['schemas/b.json'] ?? null));
    }

    public function testBuilderRejectsFilesWithoutADocument(): void
    {
        $this->expectException(InvalidArgumentOpenapiException::class);
        $this->expectExceptionMessage('pass that document too');

        new Builder(...['schema.json' => new Schemas\String\Schema()]);
    }

    public function testBuilderRejectsAFileSharedByTwoDialects(): void
    {
        $schema = new Schemas\String\Schema();

        $this->expectException(InvalidArgumentOpenapiException::class);
        $this->expectExceptionMessage('"schema.json" is used by documents of OpenAPI 3.1.0 and 3.0.4');

        (new Builder(...[
            'a.json' => self::documentWith($schema),
            'b.json' => self::documentWith($schema, Version::V304),
            'schema.json' => $schema,
        ]))->prepareToSave();
    }

    /**
     * @dataProvider provideRejectsABrokenSplitDescriptionCases
     *
     * @param array<string, string> $files
     */
    public function testRejectsABrokenSplitDescription(array $files, string $expected): void
    {
        $this->expectException(InvalidDocumentOpenapiException::class);
        $this->expectExceptionMessage($expected);

        Reader::readDescription($files);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function provideRejectsABrokenSplitDescriptionCases(): iterable
    {
        $document = static fn (string $schema): string => '{"openapi":"3.1.0","info":{"title":"T","version":"1"},'
            . '"paths":{"/a":{"get":{"responses":{"200":{"description":"A.","content":{"application/json":'
            . '{"schema":' . $schema . '}}}}}}}}';

        yield 'a file nothing refers to, outside components' => [
            ['openapi.json' => $document('{"type":"string"}'), 'unused.json' => '{"type":"string"}'],
            'Nothing refers to "unused.json"',
        ];

        yield 'a file used as two kinds of object' => [
            [
                'openapi.json' => '{"openapi":"3.1.0","info":{"title":"T","version":"1"},"paths":{"/a":{"get":'
                    . '{"responses":{"200":{"$ref":"thing.json"},"201":{"description":"B.","content":'
                    . '{"application/json":{"schema":{"$ref":"thing.json"}}}}}}}}}',
                'thing.json' => '{"description":"Both?"}',
            ],
            'is referred to as schema here and as response elsewhere',
        ];

        yield 'no document at all' => [
            ['schema.json' => '{"type":"string"}'],
            'None of the files is an OpenAPI document',
        ];

        yield 'a file that was not passed' => [
            ['openapi.json' => $document('{"$ref":"schemas/Missing.json"}')],
            'reference "schemas/Missing.json" points at a file that was not passed to the reader',
        ];

        yield 'a file shared by two dialects' => [
            [
                'a.json' => $document('{"$ref":"schema.json"}'),
                'b.json' => str_replace('3.1.0', '3.0.4', $document('{"$ref":"schema.json"}')),
                'schema.json' => '{"type":"string"}',
            ],
            '"schema.json" is used by documents of OpenAPI 3.1.0 and 3.0.4',
        ];
    }

    /**
     * A reference is relative to the file it stands in: `Dog.json` next to
     * `components/schemas/Pet.json` is `components/schemas/Dog.json`.
     *
     * @return array<string, string>
     */
    private static function petstore(): array
    {
        return [
            'openapi.json' => '{"openapi":"3.1.0","info":{"title":"Pets","version":"1.0.0"},'
                . '"paths":{"/pets":{"$ref":"paths/pets.json"},"/pets/{id}":{"$ref":"paths/pets_{id}.json"}},'
                . '"components":{"schemas":{"Pet":{"$ref":"components/schemas/Pet.json"},'
                . '"Dog":{"$ref":"components/schemas/Dog.json"},"Cat":{"$ref":"components/schemas/Cat.json"}},'
                . '"parameters":{"Id":{"$ref":"components/parameters/Id.json"}},'
                . '"securitySchemes":{"key":{"type":"apiKey","name":"X-Key","in":"header"}}}}',
            // the security scheme is the document's: a file of its own is read for that document
            'paths/pets.json' => '{"get":{"operationId":"listPets","security":[{"key":[]}],"responses":{"200":'
                . '{"description":"Pets.","content":{"application/json":{"schema":{"type":"array","items":'
                . '{"$ref":"../components/schemas/Pet.json"}}}},"links":{"first":{"operationRef":"pets_{id}.json#/get",'
                . '"parameters":{"id":"$response.body#/0/id"}}}},'
                . '"default":{"$ref":"../components/responses/Error.json"}}}}',
            'paths/pets_{id}.json' => '{"parameters":[{"$ref":"../components/parameters/Id.json"}],"get":'
                . '{"operationId":"getPet","responses":{"200":{"description":"A pet.","content":{"application/json":'
                . '{"schema":{"$ref":"../components/schemas/Pet.json"}}}},'
                . '"default":{"$ref":"../components/responses/Error.json"}}}}',
            // a mapping value without "#" is a schema name if there is one, a file otherwise
            'components/schemas/Pet.json' => '{"oneOf":[{"$ref":"Dog.json"},{"$ref":"Cat.json"}],'
                . '"discriminator":{"propertyName":"kind","mapping":{"dog":"Dog.json","cat":"Cat"}}}',
            'components/schemas/Dog.json' => '{"type":"object","required":["kind"],"properties":'
                . '{"kind":{"type":"string"},"barks":{"type":"boolean"}}}',
            'components/schemas/Cat.json' => '{"type":"object","required":["kind"],"properties":'
                . '{"kind":{"type":"string"},"parent":{"$ref":"Pet.json"}}}',
            'components/parameters/Id.json' => '{"name":"id","in":"path","required":true,"schema":{"type":"integer"}}',
            'components/responses/Error.json' => '{"description":"An error.","content":{"application/json":'
                . '{"schema":{"type":"object","properties":{"message":{"type":"string"}}}}}}',
        ];
    }

    private static function documentWith(Schemas\Abstract\AbstractSchema $schema, Version $version = Version::V310): Openapi
    {
        return new Openapi(
            info: new Info(title: 'Fragments', version: '1.0.0'),
            paths: new Paths(...['/items' => new Paths\Path(get: new Paths\Operation(
                responses: new Responses(x200: new Responses\Response(
                    description: 'An item.',
                    content: new RequestBodies\Contents(...[
                        'application/json' => new RequestBodies\Content(schema: $schema),
                    ]),
                )),
                id: 'getItem',
            ))]),
            version: $version,
        );
    }
}
