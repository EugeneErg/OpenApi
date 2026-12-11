<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Paths;

use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Exceptions\Place;
use EugeneErg\OpenApi\Process;
use EugeneErg\OpenApi\Support\NamedItems;
use stdClass;

use function in_array;
use function preg_match;
use function sprintf;
use function strtolower;

/**
 * `additionalOperations` (3.2): the operations of a path whose HTTP method has no field of
 * its own. The key is the method "with the same capitalization that is to be sent in the
 * request": `new Operations(PURGE: $purge)`, `Operations::fromArray(['LINK' => $link])`.
 */
final readonly class Operations
{
    use NamedItems;

    /**
     * The methods that have a field of their own in a Path Item Object: by the
     * specification the map "MUST NOT contain any entry" for them, in any capitalization.
     */
    public const array FIXED = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace', 'query'];

    /** @var array<array-key, Operation> */
    public array $items;

    public function __construct(Operation ...$operations)
    {
        $this->items = self::named($operations);

        foreach (array_keys($this->items) as $method) {
            $method = (string) $method;

            // an HTTP method is a token (RFC 9110, section 9.1)
            if (preg_match("{^[!#$%&'*+.^_`|~0-9A-Za-z-]+$}", $method) !== 1) {
                throw new InvalidArgumentOpenapiException(sprintf(
                    'additionalOperations: "%s" is not an HTTP method; a method is a token such as PURGE or LINK.',
                    $method,
                ));
            }

            if (in_array(strtolower($method), self::FIXED, true)) {
                throw new InvalidArgumentOpenapiException(sprintf(
                    'additionalOperations: %s has a field of its own in a Path Item, "%s": pass the operation there.',
                    $method,
                    strtolower($method),
                ));
            }
        }
    }

    public function toObject(Process $process): stdClass
    {
        $result = [];

        foreach ($this->items as $method => $operation) {
            $result[$method] = Place::in(static fn (): stdClass => $operation->toObject($process), $method);
        }

        return (object) $result;
    }
}
