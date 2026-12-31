<?php

declare(strict_types = 1);

namespace Tests;

use EugeneErg\OpenApi\Serialization\DecoderInterface;
use EugeneErg\OpenApi\Serialization\Decoders;
use EugeneErg\OpenApi\Serialization\JsonDecoder;
use EugeneErg\OpenApi\Serialization\SymfonyYamlDecoder;
use EugeneErg\OpenApi\Serialization\YamlDecoder;
use PHPUnit\Framework\TestCase;

final class DecodersTest extends TestCase
{
    /**
     * @dataProvider provideDecoderOfAFileCases
     *
     * @param class-string<DecoderInterface> $decoder
     */
    public function testDecoderOfAFile(string $file, string $decoder): void
    {
        self::assertInstanceOf($decoder, Decoders::of($file));
    }

    /**
     * @return iterable<string, array{string, class-string<DecoderInterface>}>
     */
    public static function provideDecoderOfAFileCases(): iterable
    {
        $yaml = YamlDecoder::isAvailable() ? YamlDecoder::class : SymfonyYamlDecoder::class;

        yield 'yaml' => ['docs/openapi.yaml', $yaml];

        yield 'yml' => ['openapi.YML', $yaml];

        yield 'json' => ['openapi.json', JsonDecoder::class];

        yield 'yaml inside a name' => ['openapi.yaml.json', JsonDecoder::class];

        yield 'no extension' => ['yaml', JsonDecoder::class];
    }
}
