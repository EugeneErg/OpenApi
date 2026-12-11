<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi;

use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Servers\Server;
use EugeneErg\OpenApi\Support\ListedItems;
use stdClass;

use function sprintf;

final readonly class Servers
{
    use ListedItems;

    /** @var array<Server> */
    public array $items;

    public function __construct(Server ...$servers)
    {
        $this->items = self::listed($servers);

        $names = [];

        foreach ($this->items as $server) {
            if ($server->name === null) {
                continue;
            }

            if (isset($names[$server->name])) {
                throw new InvalidArgumentOpenapiException(sprintf(
                    'Two servers are named "%s": the name of a server is unique.',
                    $server->name,
                ));
            }

            $names[$server->name] = true;
        }
    }

    /**
     * @return array<int, stdClass>
     */
    public function toArray(?Process $process = null): array
    {
        $result = [];

        foreach ($this->items as $server) {
            $result[] = $server->toObject($process);
        }

        return $result;
    }
}
