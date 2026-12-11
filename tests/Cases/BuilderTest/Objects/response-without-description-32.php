<?php

declare(strict_types = 1);

use EugeneErg\OpenApi\Components\Responses;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths;
use EugeneErg\OpenApi\Version;

// In 3.2 the description of a response is no longer required: a summary may do instead,
// or nothing at all.
$openapi = new Openapi(
    info: new Info(title: 'Responses of 3.2', version: '1.0.0'),
    paths: new Paths(...[
        '/ping' => new Paths\Path(
            get: new Paths\Operation(responses: new Responses(
                x200: new Responses\Response(summary: 'Alive'),
                x503: new Responses\Response(),
            )),
        ),
    ]),
    version: Version::V320,
);

return ['responses.json' => $openapi];
