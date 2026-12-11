<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\RequestBodies;

use EugeneErg\OpenApi\Process;
use EugeneErg\OpenApi\Support\ListedItems;
use stdClass;

/**
 * `prefixEncoding` (3.2): Encoding Objects by position, for the parts of a `multipart`
 * body modelled as an array — "analogous to the `prefixItems`" keyword.
 */
final readonly class PrefixEncoding
{
    use ListedItems;

    /** @var list<Encoding> */
    public array $items;

    public function __construct(Encoding ...$encodings)
    {
        $this->items = self::listed($encodings);
    }

    /**
     * @return list<stdClass>
     */
    public function toArray(Process $process): array
    {
        $result = [];

        foreach ($this->items as $encoding) {
            $result[] = $encoding->toObject($process);
        }

        return $result;
    }
}
