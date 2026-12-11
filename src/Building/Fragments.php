<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Building;

use EugeneErg\OpenApi\Components\Parameters\CustomParameter;
use EugeneErg\OpenApi\Components\Parameters\Parameter;
use EugeneErg\OpenApi\Components\RequestBodies\Content;
use EugeneErg\OpenApi\Components\Responses\Response;
use EugeneErg\OpenApi\Components\Schemas\Abstract\DeferredSchema;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths\Path;

use function spl_object_id;
use function sprintf;

/**
 * The files of a description that are not OpenAPI documents: a schema, a path item, a
 * response… alone in a file, as `redocly split` and hand-made layouts keep them.
 *
 * A fragment is referred to by its file name, `$ref: schemas/User.yaml`. It has no
 * version of its own: it is written in the dialect of the document that refers to it,
 * and two documents of different versions cannot share one.
 *
 * @internal
 */
final class Fragments
{
    /** @var array<string, Fragment> */
    public array $items = [];

    /** @var array<int, string> the file of a fragment, by the identity of its object */
    private array $files = [];

    /** @var array<string, Openapi> the document whose dialect a fragment is written in */
    private array $contexts = [];

    /** @var array<string, string> alias file => the file that holds the object */
    private array $aliases = [];

    /**
     * One object passed as several files is kept in the first of them; the others are
     * written as references to it, as an alias file of a split description is.
     */
    public function add(string $fileName, Fragment $object): void
    {
        $id = spl_object_id(self::identity($object));

        $this->items[$fileName] = $object;

        if (isset($this->files[$id])) {
            $this->aliases[$fileName] = $this->files[$id];

            return;
        }

        $this->files[$id] = $fileName;
    }

    /**
     * The file that holds the object an alias file refers to.
     */
    public function aliasOf(string $fileName): ?string
    {
        return $this->aliases[$fileName] ?? null;
    }

    public function fileOf(object $value): ?string
    {
        if ($value instanceof DeferredSchema) {
            $value = $value->resolve();
        }

        if ($value instanceof Parameter) {
            $value = $value->parameter;
        }

        if ($value instanceof CustomParameter) {
            $value = $value->contentParameter;
        }

        return $this->files[spl_object_id($value)] ?? null;
    }

    /**
     * A document — or a fragment built for it — refers to a fragment: the fragment is
     * written in that document's dialect.
     */
    public function use(string $fileName, Openapi $context): void
    {
        $known = $this->contexts[$fileName] ?? null;

        if ($known === null) {
            $this->contexts[$fileName] = $context;

            return;
        }

        if ($known->version->featureSet() !== $context->version->featureSet()) {
            throw new InvalidArgumentOpenapiException(sprintf(
                '"%s" is used by documents of OpenAPI %s and %s: a file without a version of its own '
                . 'is written in the dialect of the documents that refer to it, and they have to agree on it.',
                $fileName,
                $known->version->value,
                $context->version->value,
            ));
        }
    }

    public function contextOf(string $fileName): ?Openapi
    {
        return $this->contexts[$fileName] ?? null;
    }

    /**
     * The object that stands for the file. A parameter is used as its schema or content
     * parameter, not as the declaration with a name, so that is what is looked up.
     */
    private static function identity(Fragment $fragment): object
    {
        $object = $fragment->object;

        if ($object instanceof Parameter) {
            $inner = $object->parameter;

            return $inner instanceof CustomParameter ? $inner->contentParameter : $inner;
        }

        return $object;
    }
}
