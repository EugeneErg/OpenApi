<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi;

/**
 * The version of the specification whose rules the document is built by.
 *
 * The differences the package accounts for:
 *  - 3.0: `nullable: true`;  3.1: `type: ["string", "null"]`
 *  - 3.0: `exclusiveMinimum: true` beside `minimum`;  3.1: `exclusiveMinimum: <number>`
 *  - `webhooks` exists since 3.1
 *  - 3.2 adds fields around the schemas (QUERY, querystring, tag hierarchy, streaming media
 *    types, device authorization…); a schema itself is the same JSON Schema 2020-12 as in 3.1
 */
enum Version: string
{
    case V300 = '3.0.0';
    case V301 = '3.0.1';
    case V302 = '3.0.2';
    case V303 = '3.0.3';
    case V304 = '3.0.4';
    case V310 = '3.1.0';
    case V311 = '3.1.1';
    case V312 = '3.1.2';
    case V320 = '3.2.0';
    case V321 = '3.2.1';

    /**
     * `3.1` for `3.1.1`: the major.minor portion "SHALL designate the OAS feature set", and
     * the patch version "SHOULD NOT be considered by tooling".
     */
    public function featureSet(): string
    {
        return substr($this->value, 0, (int) strrpos($this->value, '.'));
    }

    /**
     * 3.1 or later: everything 3.1 introduced holds in 3.2 too.
     */
    public function isV31(): bool
    {
        return !str_starts_with($this->value, '3.0.');
    }

    /**
     * 3.2 or later.
     */
    public function isV32(): bool
    {
        return $this->isV31() && !str_starts_with($this->value, '3.1.');
    }
}
