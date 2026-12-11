<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Building;

use function array_slice;
use function count;
use function explode;
use function implode;
use function str_repeat;

/**
 * How one file of a description names another: relative to its own directory, as a
 * relative reference is resolved (RFC 3986). `paths/users.yaml` names
 * `schemas/User.yaml` as `../schemas/User.yaml`.
 *
 * @internal
 */
final readonly class RelativePath
{
    public static function between(string $from, string $to): string
    {
        if ($from === $to) {
            return '';
        }

        $fromDirectory = array_slice(explode('/', $from), 0, -1);
        $target = explode('/', $to);
        $common = 0;

        while (
            $common < count($fromDirectory)
            && $common < count($target) - 1
            && $fromDirectory[$common] === $target[$common]
        ) {
            ++$common;
        }

        return str_repeat('../', count($fromDirectory) - $common) . implode('/', array_slice($target, $common));
    }
}
