<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Reader;

use function array_pop;
use function count;
use function explode;
use function implode;
use function preg_match;
use function strrpos;
use function substr;

/**
 * Just enough of RFC 3986 to find a document by its `$self`: a reference is resolved
 * against the `$self` of the document it stands in (section 5.2), and the result is
 * compared with the `$self` of the others.
 */
final readonly class Uri
{
    /**
     * The absolute URI a reference denotes, or null when there is nothing absolute to
     * resolve it against.
     */
    public static function resolve(string $reference, ?string $base): ?string
    {
        if (self::isAbsolute($reference)) {
            return self::withoutDotSegments($reference);
        }

        if ($base === null || !self::isAbsolute($base)) {
            return null;
        }

        preg_match('{^([a-zA-Z][a-zA-Z0-9+.-]*:)(//[^/?#]*)?([^?#]*)}', $base, $parts);
        [, $scheme, $authority, $path] = $parts + ['', '', '', ''];

        if ($reference === '') {
            return $base;
        }

        if (str_starts_with($reference, '//')) {
            return self::withoutDotSegments($scheme . $reference);
        }

        if (str_starts_with($reference, '/')) {
            return self::withoutDotSegments($scheme . $authority . $reference);
        }

        if (str_starts_with($reference, '?')) {
            return $scheme . $authority . $path . $reference;
        }

        $slash = strrpos($path, '/');
        $directory = $slash === false ? ($authority === '' ? '' : '/') : substr($path, 0, $slash + 1);

        return self::withoutDotSegments($scheme . $authority . $directory . $reference);
    }

    private static function isAbsolute(string $uri): bool
    {
        return preg_match('{^[a-zA-Z][a-zA-Z0-9+.-]*:}', $uri) === 1;
    }

    /**
     * Section 5.2.4, applied to the path only.
     */
    private static function withoutDotSegments(string $uri): string
    {
        if (preg_match('{^([a-zA-Z][a-zA-Z0-9+.-]*:(?://[^/?#]*)?)([^?#]*)(.*)$}s', $uri, $parts) !== 1) {
            return $uri;
        }

        $output = [];
        $segments = explode('/', $parts[2]);
        $last = count($segments) - 1;

        foreach ($segments as $index => $segment) {
            if ($segment === '.' || $segment === '..') {
                if ($segment === '..' && count($output) > 1) {
                    array_pop($output);
                }

                // a trailing dot segment leaves the directory itself
                if ($index === $last) {
                    $output[] = '';
                }

                continue;
            }

            $output[] = $segment;
        }

        return $parts[1] . implode('/', $output) . $parts[3];
    }
}
