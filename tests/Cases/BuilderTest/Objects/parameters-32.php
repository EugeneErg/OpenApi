<?php

declare(strict_types = 1);

use EugeneErg\OpenApi\Components;
use EugeneErg\OpenApi\Components\Parameters;
use EugeneErg\OpenApi\Components\RequestBodies;
use EugeneErg\OpenApi\Components\Responses;
use EugeneErg\OpenApi\Components\Schemas;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths;
use EugeneErg\OpenApi\Version;

// The parameters of 3.2: the query string as one value, the cookie style of RFC 6265,
// and allowReserved outside the query.
$criteria = new Parameters\ContentParameter(
    'application/x-www-form-urlencoded',
    new RequestBodies\Content(schema: new Schemas\Object\Schema(
        properties: new Schemas\Object\Properties(
            name: new Schemas\Object\Property(new Schemas\String\Schema()),
            limit: new Schemas\Object\Property(new Schemas\Integer\Schema(minimum: 1)),
        ),
    )),
    description: 'The whole query string, as a form.',
);

$ok = new Responses(x200: new Responses\Response(description: 'OK'));

$openapi = new Openapi(
    info: new Info(title: 'Parameters of 3.2', version: '1.0.0'),
    components: new Components(parameters: new Parameters(
        Criteria: new Parameters\Parameter('criteria', new Parameters\CustomParameter(Parameters\In::Querystring, $criteria)),
    )),
    paths: new Paths(...[
        '/users' => new Paths\Path(
            get: new Paths\Operation(
                responses: $ok,
                parameters: new Parameters\Parameters(
                    cookies: new Parameters\Cookie\Cookies(
                        session: new Parameters\Cookie\SchemaParameter(
                            new Schemas\String\Schema(),
                            required: true,
                            style: Parameters\Cookie\Style::Cookie,
                        ),
                        theme: new Parameters\Cookie\SchemaParameter(new Schemas\String\Schema(), allowReserved: true),
                    ),
                    // registered: written as a reference to the component
                    querystring: new Parameters\Querystring\Querystrings($criteria),
                ),
            ),
        ),
        '/files/{path}' => new Paths\Path(
            get: new Paths\Operation(
                responses: $ok,
                parameters: new Parameters\Parameters(querystring: new Parameters\Querystring\Querystrings(
                    raw: new Parameters\ContentParameter(
                        'application/json',
                        new RequestBodies\Content(schema: new Schemas\Object\Schema()),
                    ),
                )),
            ),
            parameters: new Parameters\Parameters(paths: new Parameters\Path\Paths(
                path: new Parameters\Path\SchemaParameter(new Schemas\String\Schema(), allowReserved: true),
            )),
        ),
    ]),
    version: Version::V320,
);

return ['parameters.json' => $openapi];
