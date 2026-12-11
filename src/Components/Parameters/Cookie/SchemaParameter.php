<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\Parameters\Cookie;

use EugeneErg\OpenApi\Components\Examples;
use EugeneErg\OpenApi\Components\Parameters\Abstract\AbstractSchemaParameter;
use EugeneErg\OpenApi\Components\Parameters\In;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractValue;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Extensions;
use EugeneErg\OpenApi\Process;
use stdClass;

final readonly class SchemaParameter extends AbstractSchemaParameter
{
    public function __construct(
        AbstractSchema $schema,
        ?bool $explode = null,
        ?AbstractValue $example = null,
        ?Examples $examples = null,
        ?string $description = null,
        bool $required = false,
        bool $deprecated = false,
        ?Extensions $extensions = null,
        /** `cookie` (3.2) follows RFC 6265; `form` stays the default. */
        public Style $style = Style::Form,
        /**
         * 3.2: reserved characters pass unencoded. It applies only where values are
         * percent-encoded, that is with the form style.
         */
        public bool $allowReserved = false,
    ) {
        if ($allowReserved && $style !== Style::Form) {
            throw new InvalidArgumentOpenapiException(
                'allowReserved applies only to cookies of the form style: the cookie style does not percent-encode.',
            );
        }

        parent::__construct(
            in: In::Cookie,
            schema: $schema,
            explode: $explode ?? true,
            description: $description,
            required: $required,
            deprecated: $deprecated,
            example: $example,
            examples: $examples,
            extensions: $extensions,
        );
    }

    public function toObject(Process $process): stdClass
    {
        $result = parent::toObject($process);

        if ($this->style !== Style::Form) {
            $process->assertV32('The cookie style');
        }

        if ($this->style !== Style::Form || ($process->verbose && $process->version()->isV32())) {
            $result->style = $this->style->value;
        }

        if ($this->allowReserved) {
            $process->assertV32('allowReserved on a cookie');
        }

        if ($this->allowReserved || ($process->verbose && $process->version()->isV32() && $this->style === Style::Form)) {
            $result->allowReserved = $this->allowReserved;
        }

        return (object) $this->extensions->appendTo($result);
    }

    /**
     * Both styles of a cookie, form and cookie, default to explode = true.
     *
     * @return array<string, bool>
     */
    protected function getDefaultValues(): array
    {
        return [
            'explode' => true,
        ];
    }
}
