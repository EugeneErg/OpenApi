<?php

declare(strict_types = 1);

namespace Tests;

use EugeneErg\OpenApi\Components\Examples\Example;
use EugeneErg\OpenApi\Components\Links\Link;
use EugeneErg\OpenApi\Components\Parameters\ContentParameter;
use EugeneErg\OpenApi\Components\Parameters\Header\SchemaParameter as HeaderSchemaParameter;
use EugeneErg\OpenApi\Components\Parameters\Parameter;
use EugeneErg\OpenApi\Components\RequestBodies\Content;
use EugeneErg\OpenApi\Components\RequestBodies\RequestBody;
use EugeneErg\OpenApi\Components\Responses\Response;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\PathItems;
use EugeneErg\OpenApi\Paths\Path;
use UnexpectedValueException;

use function array_filter;
use function count;
use function is_array;
use function is_string;
use function sprintf;

/**
 * The cases of tests/Cases/BuilderTest/Objects: each returns the files of a description,
 * keyed by file name — documents, and in a split description single objects as well.
 */
final readonly class BuilderCases
{
    /**
     * @return array<string, AbstractSchema|Content|ContentParameter|Example|HeaderSchemaParameter|Link|Openapi|Parameter|Path|PathItems|RequestBody|Response>
     */
    public static function load(string $path): array
    {
        $files = require $path;

        if (!is_array($files)) {
            throw new UnexpectedValueException(sprintf('Case "%s" must return an array.', $path));
        }

        $result = [];

        foreach ($files as $fileName => $file) {
            if (!is_string($fileName)) {
                throw new UnexpectedValueException(sprintf('Case "%s" must be keyed by file names.', $path));
            }

            $result[$fileName] = match (true) {
                $file instanceof Openapi,
                $file instanceof AbstractSchema,
                $file instanceof Content,
                $file instanceof ContentParameter,
                $file instanceof Example,
                $file instanceof HeaderSchemaParameter,
                $file instanceof Link,
                $file instanceof Parameter,
                $file instanceof Path,
                $file instanceof PathItems,
                $file instanceof RequestBody,
                $file instanceof Response => $file,
                default => throw new UnexpectedValueException(sprintf(
                    'Case "%s" must return a map of file name to Openapi or an object kept in a file of its own.',
                    $path,
                )),
            };
        }

        return $result;
    }

    /**
     * The documents of a case made of documents only; a split description gives an empty
     * map, since its documents cannot be read or written without the other files.
     *
     * @return array<string, Openapi>
     */
    public static function documents(string $path): array
    {
        $files = self::load($path);
        $documents = array_filter($files, static fn (object $file): bool => $file instanceof Openapi);

        return count($documents) === count($files) ? $documents : [];
    }
}
