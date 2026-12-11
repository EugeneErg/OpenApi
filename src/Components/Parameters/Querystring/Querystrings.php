<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\Parameters\Querystring;

use EugeneErg\OpenApi\Components\Parameters\Abstract\AbstractParameters;
use EugeneErg\OpenApi\Components\Parameters\ContentParameter;
use EugeneErg\OpenApi\Components\Parameters\In;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Reference;

use function count;

/**
 * `in: querystring` (3.2): the entire query string as one value. It "MUST be specified
 * using the `content` field", so only a ContentParameter is accepted, and it "MUST NOT
 * appear more than once".
 *
 * The name is required by the specification but "not used in the parameter
 * serialization": it is still the key, as for any other parameter.
 *
 * @property array<array-key, ContentParameter|Reference> $items
 * @property list<ContentParameter|Reference> $registered
 */
final readonly class Querystrings extends AbstractParameters
{
    public function __construct(ContentParameter|Reference ...$querystrings)
    {
        parent::__construct(...$querystrings);

        if (count($this->items) + count($this->registered) > 1) {
            throw new InvalidArgumentOpenapiException(
                'A querystring parameter describes the whole query string, so there is at most one of it.',
            );
        }
    }

    public function in(): In
    {
        return In::Querystring;
    }
}
