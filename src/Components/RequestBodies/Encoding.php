<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\RequestBodies;

use EugeneErg\OpenApi\Components\Headers;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Extensions;
use EugeneErg\OpenApi\Process;
use stdClass;

final readonly class Encoding
{
    public Extensions $extensions;

    public Headers $headers;
    public Encodings $encoding;

    /**
     * null means unset, which is not the same as the default value: in 3.1, for multipart,
     * an explicitly given style, explode or allowReserved cancels handling the part by its
     * contentType. So only what was set is printed.
     */
    public function __construct(
        public ?string $contentType = null,
        public ?bool $explode = null,
        public ?bool $allowReserved = null,
        public ?EncodingStyle $style = null,
        ?Headers $headers = null,
        ?Extensions $extensions = null,
        /** Nested Encoding Objects by name (3.2), as a Media Type Object's `encoding`. */
        ?Encodings $encoding = null,
        /** Nested Encoding Objects by position (3.2). */
        public ?PrefixEncoding $prefixEncoding = null,
        /** One nested Encoding Object for the remaining positions (3.2). */
        public ?self $itemEncoding = null,
    ) {
        $this->extensions = $extensions ?? new Extensions();

        $this->headers = $headers ?? new Headers();
        $this->encoding = $encoding ?? new Encodings();

        self::assertOneWayOfEncoding($this->encoding, $prefixEncoding, $itemEncoding);
    }

    /**
     * `encoding` "MUST NOT be present if `prefixEncoding` or `itemEncoding` are present":
     * the parts are matched either by name or by position.
     */
    public static function assertOneWayOfEncoding(
        Encodings $byName,
        ?PrefixEncoding $prefixEncoding,
        ?self $itemEncoding,
    ): void {
        if ($byName->items !== [] && ($prefixEncoding !== null || $itemEncoding !== null)) {
            throw new InvalidArgumentOpenapiException(
                'encoding matches the parts by name and prefixEncoding/itemEncoding by position: use one or the other.',
            );
        }
    }

    /**
     * The encodings of a Media Type or an Encoding Object, in the order of the fields: by
     * name, by position, the rest.
     *
     * @return array<string, list<stdClass>|stdClass>
     */
    public static function encodingsToArray(
        Process $process,
        Encodings $byName,
        ?PrefixEncoding $prefixEncoding,
        ?self $itemEncoding,
    ): array {
        $result = [];

        if ($byName->items !== []) {
            $result['encoding'] = $byName->toObject($process);
        }

        if ($prefixEncoding !== null) {
            $process->assertV32('prefixEncoding');
            $result['prefixEncoding'] = $prefixEncoding->toArray($process);
        }

        if ($itemEncoding !== null) {
            $process->assertV32('itemEncoding');
            $result['itemEncoding'] = $itemEncoding->toObject($process);
        }

        return $result;
    }

    public function toObject(Process $process): stdClass
    {
        $result = [];

        if ($this->contentType !== null) {
            $result['contentType'] = $this->contentType;
        }

        if ($this->headers->items !== []) {
            $result['headers'] = $this->headers->toObject($process);
        }

        if ($this->style !== null) {
            $result['style'] = $this->style->value;
        }

        if ($this->explode !== null) {
            $result['explode'] = $this->explode;
        }

        if ($this->allowReserved !== null) {
            $result['allowReserved'] = $this->allowReserved;
        }

        if ($this->encoding->items !== []) {
            $process->assertV32('A nested encoding');
        }

        $result = [
            ...$result,
            ...self::encodingsToArray($process, $this->encoding, $this->prefixEncoding, $this->itemEncoding),
        ];

        return (object) $this->extensions->appendTo($result);
    }
}
