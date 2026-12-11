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

/**
 * A description split into files, as `redocly split` lays it out: the document keeps
 * the declarations, every object of note lives in a file of its own, and each file names
 * the others relative to its own directory.
 */
$user = new Schemas\Object\Schema(
    properties: new Schemas\Object\Properties(
        id: new Schemas\Object\Property(schema: new Schemas\Integer\Schema(), required: true),
        name: new Schemas\Object\Property(schema: new Schemas\String\Schema()),
    ),
);

$users = new Schemas\Array\Schema(items: $user);

$notFound = new Responses\Response(description: 'Not found.');

$listUsers = new Paths\Path(
    get: new Paths\Operation(
        responses: new Responses(
            x200: new Responses\Response(
                description: 'The users.',
                content: new RequestBodies\Contents(...[
                    'application/json' => new RequestBodies\Content(schema: $users),
                ]),
            ),
            x404: $notFound,
        ),
        id: 'listUsers',
    ),
);

$openapi = new Openapi(
    info: new Info(title: 'Split', version: '1.0.0'),
    components: new Components(
        schemas: new Schemas\Untyped\Schemas(User: $user, Users: $users),
        responses: new Responses(NotFound: $notFound),
    ),
    paths: new Paths(...['/users' => $listUsers]),
    version: Version::V310,
);

return [
    'openapi.json' => $openapi,
    'components/schemas/User.json' => $user,
    'components/responses/NotFound.json' => $notFound,
    'paths/users.json' => $listUsers,
];
