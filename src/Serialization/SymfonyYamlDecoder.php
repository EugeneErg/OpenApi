<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Serialization;

use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use RuntimeException;
use stdClass;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function class_exists;

/**
 * Parsing YAML through symfony/yaml, for a project without the ext-yaml extension.
 *
 * symfony/yaml is not a dependency of the package: install it to use this class. Where
 * ext-yaml is available, YamlDecoder is the more exact of the two. symfony/yaml resolves
 * plain scalars by rules of its own and hands over the result without the original text, so
 * some differences remain:
 *
 * - a date is written anew: `2024-01-01 00:00:00` becomes the string `2024-01-01`, and
 *   `2024-02-30` the day it overflows to;
 * - `1_000` is a number, while `012` and an integer beyond int are strings;
 * - a map with an unquoted date as its key gets the timestamp for a key.
 *
 * Quoting the value takes every one of them away. A repeated key and a tag, which ext-yaml
 * lets through, are refused.
 */
final readonly class SymfonyYamlDecoder implements DecoderInterface
{
    public static function isAvailable(): bool
    {
        return class_exists(Yaml::class);
    }

    public function decode(string $content): stdClass
    {
        if (!self::isAvailable()) {
            throw new RuntimeException('Reading YAML through SymfonyYamlDecoder requires the package symfony/yaml.');
        }

        try {
            // without PARSE_DATETIME a plain `2024-01-01` is a number, its timestamp
            $document = Yaml::parse(
                $content,
                Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_DATETIME | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE,
            );
        } catch (ParseException $exception) {
            throw new InvalidDocumentOpenapiException('Document is not valid YAML: ' . $exception->getMessage());
        }

        return Structure::toObject($document);
    }
}
