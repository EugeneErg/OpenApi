<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\Parameters;

enum In: string
{
    case Query = 'query';
    case Header = 'header';
    case Path = 'path';
    case Cookie = 'cookie';

    /** The whole query string as one value (3.2), described by `content`. */
    case Querystring = 'querystring';
}
