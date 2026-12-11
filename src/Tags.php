<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi;

use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Support\ListedItems;
use EugeneErg\OpenApi\Tags\Tag;
use stdClass;

use function sprintf;

final readonly class Tags
{
    use ListedItems;

    /** @var Tag[] */
    public array $items;

    public function __construct(Tag ...$tags)
    {
        $this->items = self::listed($tags);
    }

    /**
     * The declaration of the tags at the top level of the document.
     *
     * @return list<stdClass>
     */
    public function toArray(?Process $process = null): array
    {
        $result = [];

        foreach ($this->items as $tag) {
            if ($tag->parent !== null && $process !== null) {
                self::assertDeclared($tag, $process);
            }

            $result[] = $tag->toObject($process);
        }

        return $result;
    }

    /**
     * A reference to the tags from an operation: the specification asks for a list of
     * names here.
     *
     * @return list<string>
     */
    public function toNames(): array
    {
        $result = [];

        foreach ($this->items as $tag) {
            $result[] = $tag->name;
        }

        return $result;
    }

    /**
     * "The named tag MUST exist in the API description": in the tags of this document or
     * of another one built together with it.
     */
    private static function assertDeclared(Tag $tag, Process $process): void
    {
        $parent = $tag->parent?->name;

        foreach ($process->builder->openapi as $openapi) {
            foreach ($openapi->tags->items as $declared) {
                if ($declared->name === $parent) {
                    return;
                }
            }
        }

        throw new InvalidArgumentOpenapiException(sprintf(
            'Tag "%s" is nested under "%s", which is not declared in the tags of any document.',
            $tag->name,
            $parent,
        ));
    }
}
