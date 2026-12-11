<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Building;

use EugeneErg\OpenApi\Components\Examples\Example;
use EugeneErg\OpenApi\Components\Links\Link;
use EugeneErg\OpenApi\Components\Parameters\ContentParameter;
use EugeneErg\OpenApi\Components\Parameters\Header\SchemaParameter as HeaderSchemaParameter;
use EugeneErg\OpenApi\Components\Parameters\Parameter;
use EugeneErg\OpenApi\Components\RequestBodies\Content;
use EugeneErg\OpenApi\Components\RequestBodies\RequestBody;
use EugeneErg\OpenApi\Components\Responses\Response;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\PathItems;
use EugeneErg\OpenApi\Paths\Path;
use EugeneErg\OpenApi\Process;
use stdClass;

/**
 * One object alone in a file.
 *
 * @internal
 */
final readonly class Fragment
{
    public function __construct(
        public AbstractSchema|Content|ContentParameter|Example|HeaderSchemaParameter|Link|Parameter|Path|PathItems|RequestBody|Response $object,
    ) {
    }

    /**
     * The object written out in full: a reference to the file itself, from inside it,
     * is `#`.
     */
    public function toObject(Process $process): stdClass
    {
        return $this->object->toObject($process);
    }
}
