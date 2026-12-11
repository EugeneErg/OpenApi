<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\RequestBodies;

use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Exceptions\Place;
use EugeneErg\OpenApi\Process;
use EugeneErg\OpenApi\Support\NamedItems;
use stdClass;

use function sprintf;

final readonly class Contents
{
    use NamedItems;

    /** @var array<array-key, Content> */
    public array $items;

    public function __construct(Content ...$contents)
    {
        $this->items = self::named($contents);

        foreach ($this->items as $mediaType => $content) {
            if ($content->encoding->items !== [] && !self::acceptsEncoding((string) $mediaType)) {
                throw new InvalidArgumentOpenapiException(sprintf(
                    'Encoding applies only to multipart and application/x-www-form-urlencoded content, not to "%s".',
                    $mediaType,
                ));
            }

            // "SHALL only apply when the media type is multipart"
            if (
                ($content->prefixEncoding !== null || $content->itemEncoding !== null)
                && !self::isMultipart((string) $mediaType)
            ) {
                throw new InvalidArgumentOpenapiException(sprintf(
                    'prefixEncoding and itemEncoding apply only to multipart content, not to "%s".',
                    $mediaType,
                ));
            }
        }
    }

    public static function isMultipart(string $mediaType): bool
    {
        return str_starts_with(self::essence($mediaType), 'multipart/');
    }

    /**
     * An Encoding Object applies to these media types only; for the rest it changes nothing.
     */
    public static function acceptsEncoding(string $mediaType): bool
    {
        return self::essence($mediaType) === 'application/x-www-form-urlencoded' || self::isMultipart($mediaType);
    }

    public function toObject(Process $process): stdClass
    {
        $result = [];

        foreach ($this->items as $name => $item) {
            // a media type registered in components.mediaTypes (3.2) is written as a reference
            $result[$name] = Place::in(
                static fn (): stdClass => $process->findMediaType($item) ?? $item->toObject($process),
                $name,
            );
        }

        return (object) $result;
    }

    private static function essence(string $mediaType): string
    {
        return strtolower(trim(explode(';', $mediaType, 2)[0]));
    }
}
