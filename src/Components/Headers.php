<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components;

use EugeneErg\OpenApi\Components\Parameters\ContentParameter;
use EugeneErg\OpenApi\Components\Parameters\Header\SchemaParameter;
use EugeneErg\OpenApi\Process;
use EugeneErg\OpenApi\Reference;
use EugeneErg\OpenApi\Support\NamedItems;
use stdClass;

final readonly class Headers
{
    use NamedItems;

    /** @var array<array-key, ContentParameter|Reference|SchemaParameter> */
    public array $items;

    public function __construct(ContentParameter|Reference|SchemaParameter ...$headers)
    {
        $this->items = self::named($headers);
    }

    public function toObject(Process $process): stdClass
    {
        $result = [];

        foreach ($this->items as $name => $header) {
            $result[$name] = $header instanceof Reference
                ? $header->toObject($process)
                : ($process->findHeader($header) ?? $header->toObject($process));
        }

        return (object) $result;
    }

    public function sourceToObject(Process $process): stdClass
    {
        $result = [];

        foreach ($this->items as $name => $header) {
            $result[$name] = ($process->fragmentRef($header) ?? $header->toObject($process));
        }

        return (object) $result;
    }
}
