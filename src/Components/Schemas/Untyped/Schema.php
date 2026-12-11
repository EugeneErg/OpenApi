<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\Schemas\Untyped;

use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractConditionSchema;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchemas;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractValues;
use EugeneErg\OpenApi\Components\Schemas\Abstract\Access;
use EugeneErg\OpenApi\Components\Schemas\Abstract\Discriminator;
use EugeneErg\OpenApi\Components\Schemas\Abstract\Resource;
use EugeneErg\OpenApi\Components\Schemas\Abstract\Xml;
use EugeneErg\OpenApi\Extensions;
use EugeneErg\OpenApi\ExternalDocs;
use EugeneErg\OpenApi\Process;
use EugeneErg\OpenApi\Serialization\Structure;
use stdClass;

use function array_keys;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function str_starts_with;

final readonly class Schema extends AbstractConditionSchema
{
    /** keywords that describe a schema and constrain nothing */
    private const array ANNOTATIONS = [
        'title', 'description', 'deprecated', 'readOnly', 'writeOnly', 'externalDocs', 'xml', 'default', 'example', 'examples',
    ];

    public function __construct(
        ?string $title = null,
        ?string $description = null,
        ?string $format = null,
        bool $nullable = false,
        ?Access $access = null,
        bool $deprecated = false,
        ?ExternalDocs $externalDocs = null,
        ?Xml $xml = null,
        ?Value $default = null,
        ?AbstractSchemas $anyOf = null,
        ?AbstractSchemas $allOf = null,
        ?AbstractSchemas $oneOf = null,
        ?AbstractSchema $not = null,
        ?Value $example = null,
        ?Discriminator $discriminator = null,
        ?AbstractValues $examples = null,
        ?Resource $resource = null,
        ?AbstractSchema $if = null,
        ?AbstractSchema $then = null,
        ?AbstractSchema $else = null,
        ?Extensions $extensions = null,
    ) {
        parent::__construct(
            type: null,
            format: $format,
            title: $title,
            description: $description,
            nullable: $nullable,
            access: $access,
            deprecated: $deprecated,
            externalDocs: $externalDocs,
            xml: $xml,
            default: $default,
            anyOf: $anyOf,
            allOf: $allOf,
            oneOf: $oneOf,
            not: $not,
            example: $example,
            discriminator: $discriminator,
            examples: $examples,
            if: $if,
            then: $then,
            else: $else,
            resource: $resource,
            extensions: $extensions,
        );
    }

    public function toObject(Process $process): stdClass
    {
        $result = parent::toObject($process);

        if ($this->nullable && $process->version()->isV31()) {
            $result = self::orNull($result);
        }

        // a schema that is one allOf with a single member is that member itself — unless it
        // carries x- fields of its own, which the member would lose
        if (
            $this->extensions->items === []
            && array_keys(Structure::vars($result)) === ['allOf']
            && is_array($result->allOf)
            && count($result->allOf) === 1
        ) {
            foreach ($result->allOf as $single) {
                if ($single instanceof stdClass) {
                    return $single;
                }
            }
        }

        return (object) $this->extensions->appendTo($result);
    }

    /**
     * Null beside what the schema says, in 3.1: a schema without a type has no second type to take null, and
     * 3.1 has no nullable flag. What constrains goes into one alternative, null into the other; the words about
     * the schema stay where they are. A schema that says nothing takes null as it is.
     */
    private static function orNull(stdClass $result): stdClass
    {
        $annotations = $constraints = [];

        foreach (Structure::vars($result) as $key => $value) {
            if (in_array($key, self::ANNOTATIONS, true) || str_starts_with($key, 'x-')) {
                $annotations[$key] = $value;
            } else {
                $constraints[$key] = $value;
            }
        }

        if ($constraints === []) {
            return $result;
        }

        // one allOf of one schema is that schema
        $allOf = $constraints['allOf'] ?? null;
        $constrained = count($constraints) === 1 && is_array($allOf) && count($allOf) === 1
            ? array_values($allOf)[0]
            : (object) $constraints;

        return (object) ($annotations + ['anyOf' => [$constrained, (object) ['type' => 'null']]]);
    }
}
