<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Serialization;

/**
 * The decoder a file is read with, by its name: YAML for `.yaml` and `.yml`, JSON for any other.
 *
 *     Reader::read(file_get_contents($path), Decoders::of($path));
 */
final readonly class Decoders
{
    public static function of(string $file): DecoderInterface
    {
        return preg_match('{\.ya?ml$}iD', $file) === 1 ? self::yaml() : new JsonDecoder();
    }

    /**
     * YamlDecoder where ext-yaml is available, as the more exact of the two, or else the decoder over
     * symfony/yaml. With neither it is YamlDecoder still, and its decode() says what to install.
     */
    public static function yaml(): DecoderInterface
    {
        return YamlDecoder::isAvailable() || !SymfonyYamlDecoder::isAvailable()
            ? new YamlDecoder()
            : new SymfonyYamlDecoder();
    }
}
