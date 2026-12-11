<?php

declare(strict_types = 1);

namespace Tests;

use Closure;
use EugeneErg\OpenApi\Builder;
use EugeneErg\OpenApi\Components;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Components\Schemas\Object\Schema as ObjectSchema;
use EugeneErg\OpenApi\Components\Schemas\String\Schema as StringSchema;
use EugeneErg\OpenApi\Components\Schemas\Untyped\Schema;
use EugeneErg\OpenApi\Components\Schemas\Untyped\Schemas;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Version;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A schema without a type that takes null. 3.0 has the nullable flag; 3.1 has neither the flag nor a type to add
 * null to, so null is an alternative to what the schema constrains.
 */
final class NullableUntypedTest extends TestCase
{
    /**
     * @param Closure(ObjectSchema): AbstractSchema $schema the schema, given the one of components it may refer to
     * @param array<string, mixed>                  $expected
     */
    #[DataProvider('provideWritesNullCases')]
    public function testWritesNull(Version $version, Closure $schema, array $expected): void
    {
        $line = new ObjectSchema(title: 'Line');
        $schema = $schema($line);
        $openapi = new Openapi(
            info: new Info('test', '1'),
            components: new Components(schemas: new Schemas(Line: $line, Test: $schema)),
            version: $version,
        );
        $files = (new Builder(...['api.json' => $openapi]))->prepareToSave();
        $document = json_decode((string) json_encode($files['api.json'] ?? null), true);

        self::assertIsArray($document);
        $components = $document['components'] ?? null;
        self::assertIsArray($components);
        $schemas = $components['schemas'] ?? null;
        self::assertIsArray($schemas);
        self::assertSame($expected, $schemas['Test'] ?? null);
    }

    /**
     * @return iterable<string, array{Version, Closure(ObjectSchema): AbstractSchema, array<string, mixed>}>
     */
    public static function provideWritesNullCases(): iterable
    {
        $ref = ['$ref' => '#/components/schemas/Line'];
        $nullableLine = static fn (ObjectSchema $line): Schema => new Schema(nullable: true, allOf: new Schemas($line));

        yield '3.0: the flag' => [Version::V303, $nullableLine, ['nullable' => true, 'allOf' => [$ref]]];

        yield '3.1: null beside a reference' => [Version::V310, $nullableLine, ['anyOf' => [$ref, ['type' => 'null']]]];

        yield '3.1: null beside constraints, words stay outside' => [
            Version::V310,
            static fn (): Schema => new Schema(title: 'Maybe', description: 'A string or null', format: 'email', nullable: true, anyOf: new Schemas(new StringSchema(), new StringSchema(minLength: 2))),
            ['title' => 'Maybe', 'description' => 'A string or null', 'anyOf' => [['format' => 'email', 'anyOf' => [['type' => 'string'], ['type' => 'string', 'minLength' => 2]]], ['type' => 'null']]],
        ];

        yield '3.1: a schema that says nothing takes null as it is' => [Version::V310, static fn (): Schema => new Schema(title: 'Anything', nullable: true), ['title' => 'Anything']];

        yield '3.1: not nullable stays' => [Version::V310, static fn (): Schema => new Schema(format: 'email'), ['format' => 'email']];
    }
}
