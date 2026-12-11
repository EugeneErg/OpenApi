<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components;

use EugeneErg\OpenApi\Components\RequestBodies\Content;
use EugeneErg\OpenApi\Exceptions\Place;
use EugeneErg\OpenApi\Process;
use EugeneErg\OpenApi\Support\NamedItems;
use stdClass;

/**
 * `components.mediaTypes` (3.2): reusable Media Type Objects. A Content registered here
 * is written as a `$ref` wherever else it is used.
 */
final readonly class MediaTypes
{
    use NamedItems;

    /** @var array<array-key, Content> */
    public array $items;

    public function __construct(Content ...$mediaTypes)
    {
        $this->items = self::named($mediaTypes);
    }

    public function sourceToObject(Process $process): stdClass
    {
        $result = [];

        foreach ($this->items as $name => $item) {
            $result[$name] = Place::in(static fn (): stdClass => $process->fragmentRef($item) ?? $item->toObject($process), $name);
        }

        return (object) $result;
    }
}
