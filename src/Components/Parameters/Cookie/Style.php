<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\Parameters\Cookie;

enum Style: string
{
    /**
     * The default, "for compatibility reasons": form-style, percent-encoded values.
     */
    case Form = 'form';

    /**
     * 3.2: the `Cookie` syntax of RFC 6265 — `n1=v1; n2=v2`, without percent-encoding.
     * The specification says it "SHOULD be used with `in: "cookie"`".
     */
    case Cookie = 'cookie';
}
