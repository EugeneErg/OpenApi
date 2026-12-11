<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\RequestBodies;

use EugeneErg\OpenApi\Components\Examples;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractValue;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Exceptions\Place;
use EugeneErg\OpenApi\Extensions;
use EugeneErg\OpenApi\Process;
use stdClass;

final readonly class Content
{
    public Extensions $extensions;

    public Examples $examples;
    public Encodings $encoding;

    public function __construct(
        public ?AbstractSchema $schema = null,
        public ?AbstractValue $example = null,
        ?Examples $examples = null,
        ?Encodings $encoding = null,
        ?Extensions $extensions = null,
        /**
         * The schema of each item of a sequential media type (3.2) — `application/jsonl`,
         * `text/event-stream`, `multipart/mixed` — applied to the items one by one as they
         * stream in, while `schema` applies to the content as a whole.
         */
        public ?AbstractSchema $itemSchema = null,
        /** Encoding Objects by position, for `multipart` parts (3.2). */
        public ?PrefixEncoding $prefixEncoding = null,
        /** One Encoding Object for the remaining positions (3.2). */
        public ?Encoding $itemEncoding = null,
    ) {
        $this->extensions = $extensions ?? new Extensions();

        if ($example !== null && $examples !== null && $examples->items !== []) {
            throw new InvalidArgumentOpenapiException(
                'Media type cannot have both example and examples: they are mutually exclusive.',
            );
        }

        $this->examples = $examples ?? new Examples();
        $this->encoding = $encoding ?? new Encodings();

        Encoding::assertOneWayOfEncoding($this->encoding, $prefixEncoding, $itemEncoding);
    }

    public function toObject(Process $process): stdClass
    {
        $result = [];

        // by the specification a media type may describe no schema at all
        if ($this->schema !== null) {
            $result['schema'] = Place::in(
                fn (): stdClass => $process->findSchema($this->schema) ?? $this->schema->toObject($process),
                'schema',
            );
        }

        if ($this->itemSchema !== null) {
            $result['itemSchema'] = Place::in(
                function () use ($process): stdClass {
                    $process->assertV32('itemSchema');

                    return $process->findSchema($this->itemSchema) ?? $this->itemSchema->toObject($process);
                },
                'itemSchema',
            );
        }

        if ($this->example !== null) {
            $result['example'] = $this->example->toNative($process);
        }

        if ($this->examples->items !== []) {
            $result['examples'] = $this->examples->toObject($process);
        }

        $result = [
            ...$result,
            ...Encoding::encodingsToArray($process, $this->encoding, $this->prefixEncoding, $this->itemEncoding),
        ];

        return (object) $this->extensions->appendTo($result);
    }
}
