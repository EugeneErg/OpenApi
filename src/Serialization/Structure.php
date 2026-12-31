<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Serialization;

use DateTimeInterface;
use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use stdClass;

use function is_array;
use function is_object;
use function sprintf;

/**
 * Brings what a YAML parser returns to the same shape json_decode gives: maps as
 * stdClass, lists as arrays.
 *
 * An object is a map, empty or not: a parser that returns maps as objects (symfony/yaml
 * with Yaml::PARSE_OBJECT_FOR_MAP) keeps `{}` apart from `[]`. A parser that returns both as
 * arrays loses that, and then an array is a list when it is empty or numbered 0, 1, 2… —
 * unless the parser marked it a map: an array holding the given `$map` object under the key
 * Structure::MAP is a map, whatever else it holds.
 *
 * A date is the exception: JSON has none, so a DateTimeInterface becomes the string YAML had.
 */
final readonly class Structure
{
    /**
     * The key under which a parser marks an array that was a map; see the class.
     */
    public const string MAP = "\0map";

    /**
     * As deep as json_decode() goes by default: a document deeper than this is refused
     * rather than read, and the same bound keeps a cyclic structure from being walked
     * for ever.
     */
    private const int MAX_DEPTH = 512;

    /**
     * An object's fields with string keys.
     *
     * get_object_vars() returns array<mixed>: PHP casts a numeric property name to an
     * int, so the keys are normalised explicitly.
     *
     * @return array<string, mixed>
     */
    public static function vars(stdClass $value): array
    {
        $result = [];

        foreach (get_object_vars($value) as $key => $item) {
            $result[(string) $key] = $item;
        }

        return $result;
    }

    public static function toObject(mixed $value, ?object $map = null): stdClass
    {
        $result = self::normalize($value, $map);

        if (!$result instanceof stdClass) {
            throw new InvalidDocumentOpenapiException(
                sprintf('Document must be a mapping at the top level, got %s.', get_debug_type($result)),
            );
        }

        return $result;
    }

    public static function normalize(mixed $value, ?object $map = null): mixed
    {
        return self::walk($value, 0, $map);
    }

    private static function walk(mixed $value, int $depth, ?object $map): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            // A YAML anchor may point at the node that carries it, and ext-yaml returns
            // that as a structure with no end: `$parsed['a']['b'] === $parsed['a']`.
            // Walking it never finishes, and there is nothing to write back either —
            // neither JSON nor the objects of this package can express a cycle in data.
            throw new InvalidDocumentOpenapiException(sprintf(
                'The document nests deeper than %d levels. An anchor that refers to itself reads as '
                . 'a structure without an end, and no document can be written back from one.',
                self::MAX_DEPTH,
            ));
        }

        if ($value instanceof DateTimeInterface) {
            return self::date($value);
        }

        if (is_object($value)) {
            return self::map(get_object_vars($value), $depth, $map);
        }

        if (!is_array($value)) {
            return $value;
        }

        if ($map !== null && ($value[self::MAP] ?? null) === $map) {
            unset($value[self::MAP]);

            return self::map($value, $depth, $map);
        }

        // Unmarked, an empty structure is indistinguishable: both `{}` and `[]` arrive as an
        // empty array. It stays a list, and Reader accepts both forms where it expects a map.
        if ($value === [] || array_is_list($value)) {
            return array_map(static fn (mixed $item): mixed => self::walk($item, $depth + 1, $map), $value);
        }

        return self::map($value, $depth, $map);
    }

    /**
     * A date as YAML writes it: `2024-01-01`, or with its time, fraction and time zone when it has
     * them. A parser gives a date without a time zone the zone UTC, as YAML says, and `Z` the zone Z.
     */
    private static function date(DateTimeInterface $value): string
    {
        $time = $value->format('H:i:s.u');
        $zone = match ($value->getTimezone()->getName()) {
            'UTC' => '',
            'Z' => 'Z',
            default => $value->format('P'),
        };

        return $time === '00:00:00.000000' && $zone === ''
            ? $value->format('Y-m-d')
            : $value->format('Y-m-d') . 'T' . rtrim(rtrim($time, '0'), '.') . $zone;
    }

    /**
     * @param array<mixed> $fields
     */
    private static function map(array $fields, int $depth, ?object $map): stdClass
    {
        $result = [];

        foreach ($fields as $key => $item) {
            $result[(string) $key] = self::walk($item, $depth + 1, $map);
        }

        return (object) $result;
    }
}
