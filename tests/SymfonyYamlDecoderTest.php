<?php

declare(strict_types = 1);

namespace Tests;

use DateTimeImmutable;
use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Reader;
use EugeneErg\OpenApi\Serialization\JsonDecoder;
use EugeneErg\OpenApi\Serialization\Structure;
use EugeneErg\OpenApi\Serialization\SymfonyYamlDecoder;
use EugeneErg\OpenApi\Serialization\YamlEncoder;
use PHPUnit\Framework\TestCase;

final class SymfonyYamlDecoderTest extends TestCase
{
    public function testIsAvailableWithThePackage(): void
    {
        self::assertTrue(SymfonyYamlDecoder::isAvailable());
    }

    public function testReadsTheSameDocumentAsJson(): void
    {
        $json = (new JsonDecoder())->decode(
            '{"openapi":"3.1.0","security":[{}],"tags":[],"paths":{},"0":{"0":"a","1":"b"},"n":null,"r":1.0,"i":5}',
        );

        self::assertEquals($json, (new SymfonyYamlDecoder())->decode(<<<'YAML'
            openapi: 3.1.0
            security: [{}]
            tags: []
            paths: {}
            0: {0: a, 1: b}
            n: ~
            r: 1.0
            i: 5
            YAML));
        self::assertEquals($json, (new SymfonyYamlDecoder())->decode((new YamlEncoder())->encode($json)));
    }

    /**
     * What YAML 1.1 turns into booleans and numbers stays the string it is in YAML 1.2.
     */
    public function testKeepsStrings(): void
    {
        self::assertSame(
            ['y' => 'yes', 'country' => 'NO', 'switch' => 'on', 'ids' => '521621,621373', 'time' => '12:30'],
            get_object_vars((new SymfonyYamlDecoder())->decode(
                "y: yes\ncountry: NO\nswitch: on\nids: 521621,621373\ntime: 12:30\n",
            )),
        );
    }

    /**
     * @dataProvider provideDateIsAStringCases
     */
    public function testDateIsAString(string $written, string $read): void
    {
        self::assertEquals(
            (object) ['a' => (object) ['b' => [$read]]],
            (new SymfonyYamlDecoder())->decode("a:\n  b: [{$written}]\n"),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDateIsAStringCases(): iterable
    {
        yield 'a day' => ['2024-01-02', '2024-01-02'];

        yield 'quoted' => ["'2024-01-02 00:00:00'", '2024-01-02 00:00:00'];

        yield 'a time in UTC' => ['2024-01-02T10:00:00Z', '2024-01-02T10:00:00Z'];

        yield 'midnight in UTC' => ['2024-01-02T00:00:00Z', '2024-01-02T00:00:00Z'];

        yield 'an offset' => ['2024-01-02T10:20:30+03:00', '2024-01-02T10:20:30+03:00'];

        yield 'no time zone' => ['2024-01-02T10:20:30', '2024-01-02T10:20:30'];

        yield 'a fraction' => ['2024-01-02T10:20:30.120Z', '2024-01-02T10:20:30.12Z'];
    }

    public function testDateOfAnotherParserIsAString(): void
    {
        self::assertSame('2024-01-02', Structure::normalize(new DateTimeImmutable('2024-01-02 UTC')));
    }

    /**
     * A timestamp here is refused: "expected a string, got int".
     */
    public function testReaderTakesADateByDefault(): void
    {
        self::assertInstanceOf(Openapi::class, Reader::read(<<<'YAML'
            openapi: 3.1.0
            info: {title: API, version: '1'}
            paths: {}
            components:
              schemas:
                Day: {type: string, format: date, default: 2024-01-02, enum: [2024-01-02]}
            YAML, new SymfonyYamlDecoder()));
    }

    /**
     * @dataProvider provideRefusesCases
     */
    public function testRefuses(string $content, string $message): void
    {
        $this->expectException(InvalidDocumentOpenapiException::class);
        $this->expectExceptionMessage($message);

        (new SymfonyYamlDecoder())->decode($content);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRefusesCases(): iterable
    {
        yield 'not YAML' => ['a: [', 'Document is not valid YAML: '];

        yield 'a list' => ['- a', 'Document must be a mapping at the top level, got array.'];

        yield 'nothing' => ['', 'Document must be a mapping at the top level, got null.'];

        yield 'a repeated key' => ["a: 1\na: 2", 'Duplicate key "a"'];

        yield 'a tag' => ['a: !php/object x', 'Document is not valid YAML: '];
    }
}
