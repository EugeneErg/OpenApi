<?php

declare(strict_types = 1);

namespace Tests;

use EugeneErg\OpenApi\Builder;
use EugeneErg\OpenApi\Components\Examples\Example;
use EugeneErg\OpenApi\Components\Links\Link;
use EugeneErg\OpenApi\Components\Parameters\ContentParameter;
use EugeneErg\OpenApi\Components\Parameters\Header\SchemaParameter;
use EugeneErg\OpenApi\Components\Parameters\Parameter;
use EugeneErg\OpenApi\Components\RequestBodies\Content;
use EugeneErg\OpenApi\Components\RequestBodies\RequestBody;
use EugeneErg\OpenApi\Components\Responses\Response;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\PathItems;
use EugeneErg\OpenApi\Paths\Path;
use EugeneErg\OpenApi\Reader;
use EugeneErg\OpenApi\Serialization\JsonDecoder;
use EugeneErg\OpenApi\Serialization\JsonEncoder;
use EugeneErg\OpenApi\Serialization\YamlDecoder;
use EugeneErg\OpenApi\Serialization\YamlEncoder;
use PHPUnit\Framework\TestCase;

use function extension_loaded;

final class DecoderTest extends TestCase
{
    /**
     * @dataProvider provideDocumentCases
     *
     * @param array<string, AbstractSchema|Content|ContentParameter|Example|Link|Openapi|Parameter|Path|PathItems|RequestBody|Response|SchemaParameter> $documents
     */
    public function testJsonRoundTripIsExact(array $documents): void
    {
        foreach ((new Builder(...$documents))->prepareToSave() as $document) {
            $encoded = (new JsonEncoder())->encode($document);

            self::assertEquals($document, (new JsonDecoder())->decode($encoded));
        }
    }

    /**
     * As exact as JSON: ext-yaml returns `{}` and `[]` alike, but YamlDecoder marks every map.
     *
     * @dataProvider provideDocumentCases
     *
     * @param array<string, AbstractSchema|Content|ContentParameter|Example|Link|Openapi|Parameter|Path|PathItems|RequestBody|Response|SchemaParameter> $documents
     */
    public function testYamlRoundTripIsExact(array $documents): void
    {
        if (!YamlDecoder::isAvailable()) {
            self::markTestSkipped('ext-yaml is not installed.');
        }

        foreach ((new Builder(...$documents))->prepareToSave() as $document) {
            $encoded = (new YamlEncoder())->encode($document);

            self::assertEquals($document, (new YamlDecoder())->decode($encoded));
        }
    }

    /**
     * @return iterable<string, array{array<string, AbstractSchema|Content|ContentParameter|Example|Link|Openapi|Parameter|Path|PathItems|RequestBody|Response|SchemaParameter>}>
     */
    public static function provideDocumentCases(): iterable
    {
        foreach (glob(__DIR__ . '/Cases/BuilderTest/Objects/*.php') ?: [] as $objectPath) {
            yield basename($objectPath, '.php') => [BuilderCases::load($objectPath)];
        }
    }

    /**
     * Where `{}` and `[]` mean different things: `security: [{}]` is "or without authorization",
     * `security: [[]]` is nothing OpenAPI knows. A map numbered 0, 1 is a map, not a list, and
     * the merge key `<<` still merges.
     */
    public function testYamlKeepsMapsApartFromLists(): void
    {
        if (!YamlDecoder::isAvailable()) {
            self::markTestSkipped('ext-yaml is not installed.');
        }

        $decoded = (new YamlDecoder())->decode(<<<'YAML'
            security: [{}, {key: []}]
            paths: {}
            components: {}
            properties: {}
            example: {}
            tags: []
            numbered: {0: zero, 1: one}
            base: &base {a: 1}
            empty: &empty {}
            merged:
              <<: [*base, *empty]
              b: 2
            YAML);

        self::assertSame(
            '{"security":[{},{"key":[]}],"paths":{},"components":{},"properties":{},"example":{},"tags":[],'
            . '"numbered":{"0":"zero","1":"one"},"base":{"a":1},"empty":{},"merged":{"a":1,"b":2}}',
            json_encode($decoded),
        );
    }

    public function testRejectsBrokenJson(): void
    {
        $this->expectException(InvalidDocumentOpenapiException::class);
        $this->expectExceptionMessage('not valid JSON');

        (new JsonDecoder())->decode('{"openapi": ');
    }

    public function testRejectsNonObjectDocument(): void
    {
        $this->expectException(InvalidDocumentOpenapiException::class);
        $this->expectExceptionMessage('must be an object at the top level');

        (new JsonDecoder())->decode('[1, 2, 3]');
    }

    /**
     * `example: {}` on an object is an empty map, and through ext-yaml it arrives as an
     * empty array. The schema knows the position, so a map stays a map.
     *
     * Found on the Camunda 8 document.
     */
    public function testEmptyMappingStaysAMappingWhenReadFromYaml(): void
    {
        if (!YamlDecoder::isAvailable()) {
            self::markTestSkipped('ext-yaml is not installed.');
        }

        $document = Reader::read(<<<'YAML'
            openapi: 3.0.3
            info:
              title: Links
              version: '1.0.0'
            paths: {}
            components:
              schemas:
                Links:
                  type: object
                  additionalProperties:
                    type: string
                  example: {}
            YAML, new YamlDecoder());

        $built = (new Builder(...['openapi.yaml' => $document]))->prepareToSave();

        self::assertSame(
            '{"schemas":{"Links":{"type":"object","example":{},"additionalProperties":{"type":"string"}}}}',
            json_encode($built['openapi.yaml']->components ?? null),
        );
    }

    /**
     * A YAML anchor may point at the node that carries it, and then there is no document
     * to read: the structure has no end, and neither JSON nor the objects of this package
     * can express a cycle in data. Reading it used to hang.
     */
    public function testRecursiveAnchorIsRefused(): void
    {
        if (!extension_loaded('yaml')) {
            self::markTestSkipped('ext-yaml is required to read YAML.');
        }

        $this->expectException(InvalidDocumentOpenapiException::class);
        $this->expectExceptionMessage('without an end');

        Reader::read("openapi: 3.1.1\ninfo: &info\n  nested: *info\npaths: {}\n", new YamlDecoder());
    }

    /**
     * OpenAPI requires YAML 1.2: the YAML 1.1 rules ext-yaml uses by default quietly turn
     * strings into numbers and booleans.
     */
    public function testYamlIsReadByCoreSchema(): void
    {
        if (!YamlDecoder::isAvailable()) {
            self::markTestSkipped('ext-yaml is not installed.');
        }

        $decoded = (new YamlDecoder())->decode(<<<'YAML'
            y: yes
            n: 1
            country: NO
            switch: on
            ids: 521621,621373
            time: 12:30
            padded: 012
            hex: 0x1F
            flag: true
            nothing: ~
            date: 2024-01-02
            ratio: -.5E-3
            YAML);

        self::assertSame([
            'y' => 'yes',
            'n' => 1,
            'country' => 'NO',
            'switch' => 'on',
            'ids' => '521621,621373',
            'time' => '12:30',
            'padded' => 12,
            'hex' => 31,
            'flag' => true,
            'nothing' => null,
            'date' => '2024-01-02',
            'ratio' => -0.0005,
        ], get_object_vars($decoded));
    }
}
