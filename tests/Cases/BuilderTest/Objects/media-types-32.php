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

// The media types of 3.2: streams described item by item, multipart parts matched by
// position, nested encodings, and reusable Media Type Objects.
$user = new Schemas\Object\Schema(
    properties: new Schemas\Object\Properties(
        id: new Schemas\Object\Property(new Schemas\Integer\Schema(), required: true),
    ),
);

// the generic schema of text/event-stream, from the specification itself
$event = new Schemas\Object\Schema(
    properties: new Schemas\Object\Properties(
        data: new Schemas\Object\Property(new Schemas\String\Schema(contentMediaType: 'application/json'), required: true),
        event: new Schemas\Object\Property(new Schemas\String\Schema()),
        id: new Schemas\Object\Property(new Schemas\String\Schema()),
        retry: new Schemas\Object\Property(new Schemas\Integer\Schema(minimum: 0)),
    ),
);
$events = new RequestBodies\Content(itemSchema: $event);

$openapi = new Openapi(
    info: new Info(title: 'Media types of 3.2', version: '1.0.0'),
    components: new Components(
        schemas: new Schemas\Untyped\Schemas(User: $user),
        mediaTypes: new Components\MediaTypes(Events: $events),
    ),
    paths: new Paths(...[
        '/events' => new Paths\Path(get: new Paths\Operation(responses: new Responses(
            x200: new Responses\Response(
                description: 'Server-sent events, then the same as JSON lines.',
                content: RequestBodies\Contents::fromArray([
                    // registered: a reference to components.mediaTypes
                    'text/event-stream' => $events,
                    'application/jsonl' => new RequestBodies\Content(itemSchema: $user),
                ]),
            ),
        ))),
        '/batches' => new Paths\Path(post: new Paths\Operation(
            responses: new Responses(x202: new Responses\Response(description: 'Accepted.')),
            requestBody: new RequestBodies\RequestBody(
                content: RequestBodies\Contents::fromArray([
                    'multipart/mixed' => new RequestBodies\Content(
                        schema: new Schemas\Array\Schema(
                            items: new Schemas\Untyped\Schema(),
                            prefixItems: new Schemas\Untyped\Schemas($user),
                        ),
                        prefixEncoding: new RequestBodies\PrefixEncoding(
                            new RequestBodies\Encoding(contentType: 'application/json'),
                        ),
                        itemEncoding: new RequestBodies\Encoding(contentType: 'image/*'),
                    ),
                    'multipart/form-data' => new RequestBodies\Content(
                        schema: new Schemas\Object\Schema(properties: new Schemas\Object\Properties(
                            attachments: new Schemas\Object\Property(new Schemas\Array\Schema(items: new Schemas\Untyped\Schema())),
                        )),
                        encoding: new RequestBodies\Encodings(
                            attachments: new RequestBodies\Encoding(
                                contentType: 'multipart/mixed',
                                itemEncoding: new RequestBodies\Encoding(contentType: 'application/octet-stream'),
                            ),
                        ),
                    ),
                ]),
                required: true,
            ),
        )),
    ]),
    version: Version::V320,
);

return ['media-types.json' => $openapi];
