<?php

declare(strict_types = 1);

use EugeneErg\OpenApi\Components;
use EugeneErg\OpenApi\Components\RequestBodies;
use EugeneErg\OpenApi\Components\Responses;
use EugeneErg\OpenApi\Components\Schemas;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths;
use EugeneErg\OpenApi\Version;

// Two documents of 3.2 that name their own URIs: a reference into a document with
// $self is written with that URI, since a file name would be resolved against the $self
// of the referring document — another directory here.
$error = new Schemas\Object\Schema(
    properties: new Schemas\Object\Properties(
        message: new Schemas\Object\Property(new Schemas\String\Schema(nullable: true), required: true),
    ),
);

$common = new Openapi(
    info: new Info(title: 'Common', version: '1.0.0'),
    components: new Components(schemas: new Schemas\Untyped\Schemas(Error: $error)),
    version: Version::V320,
    self: 'https://example.com/specs/common/components.json',
);

$api = new Openapi(
    info: new Info(title: 'Users', version: '1.0.0'),
    paths: new Paths(...[
        '/users' => new Paths\Path(
            get: new Paths\Operation(
                responses: new Responses(
                    default: new Responses\Response(
                        description: 'An error.',
                        content: RequestBodies\Contents::fromArray([
                            'application/json' => new RequestBodies\Content(schema: $error),
                        ]),
                    ),
                ),
            ),
        ),
    ]),
    version: Version::V321,
    self: 'https://example.com/specs/v1/openapi.json',
);

return ['components.json' => $common, 'openapi.json' => $api];
