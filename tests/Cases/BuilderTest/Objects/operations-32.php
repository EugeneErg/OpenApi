<?php

declare(strict_types = 1);

use EugeneErg\OpenApi\Components;
use EugeneErg\OpenApi\Components\Links;
use EugeneErg\OpenApi\Components\Links\Link;
use EugeneErg\OpenApi\Components\Parameters;
use EugeneErg\OpenApi\Components\RequestBodies;
use EugeneErg\OpenApi\Components\Responses;
use EugeneErg\OpenApi\Components\Schemas;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths;
use EugeneErg\OpenApi\Version;

// The operations of 3.2: QUERY, a method without a field of its own, and responses with
// a summary. A response without a description has a case of its own,
// response-without-description-32, because the validator still demands one.
$user = new Schemas\Object\Schema(
    properties: new Schemas\Object\Properties(
        id: new Schemas\Object\Property(new Schemas\Integer\Schema(), required: true),
    ),
);

// no operationId: a Link reaches it by its place, through operationRef
$purge = new Paths\Operation(
    responses: new Responses(x204: new Responses\Response(description: 'Nothing is left in the cache.', summary: 'Purged')),
    summary: 'Drop the cached copy',
);

$search = new Paths\Operation(
    responses: new Responses(
        x200: new Responses\Response(
            description: 'The users that match the query, in the order of relevance.',
            content: RequestBodies\Contents::fromArray([
                'application/json' => new RequestBodies\Content(schema: new Schemas\Array\Schema(items: $user)),
            ]),
            links: new Links(purgeFirst: new Link(
                operation: $purge,
                parameters: new Link\Parameters(id: Link\Parameter::responseBody('/0/id')),
            )),
            summary: 'Matches',
        ),
    ),
    id: 'searchUsers',
    requestBody: new RequestBodies\RequestBody(
        content: RequestBodies\Contents::fromArray([
            'application/json' => new RequestBodies\Content(schema: new Schemas\Object\Schema(
                properties: new Schemas\Object\Properties(
                    name: new Schemas\Object\Property(new Schemas\String\Schema()),
                ),
            )),
        ]),
        required: true,
    ),
);

$openapi = new Openapi(
    info: new Info(title: 'Operations of 3.2', version: '1.0.0'),
    components: new Components(schemas: new Schemas\Untyped\Schemas(User: $user)),
    paths: new Paths(...[
        '/users' => new Paths\Path(query: $search),
        '/users/{id}' => new Paths\Path(
            get: new Paths\Operation(responses: new Responses(
                x200: new Responses\Response(description: 'The user, as stored.', summary: 'The user'),
            )),
            parameters: new Parameters\Parameters(paths: new Parameters\Path\Paths(
                id: new Parameters\Path\SchemaParameter(new Schemas\Integer\Schema()),
            )),
            additionalOperations: new Paths\Operations(PURGE: $purge),
        ),
    ]),
    version: Version::V320,
);

return ['operations.json' => $openapi];
