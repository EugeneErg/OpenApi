<?php

declare(strict_types = 1);

use EugeneErg\OpenApi\Components\Responses;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths;
use EugeneErg\OpenApi\Servers;
use EugeneErg\OpenApi\Tags;
use EugeneErg\OpenApi\Version;

// The tags of 3.2 form a tree — what x-tagGroups and x-displayName did before — and a
// server has a name.
$accounts = new Tags\Tag('accounts', summary: 'Accounts', kind: 'nav');
$users = new Tags\Tag('users', description: 'People who sign in.', summary: 'Users', parent: $accounts, kind: 'nav');
$sessions = new Tags\Tag('sessions', parent: $accounts, kind: 'nav');
$beta = new Tags\Tag('beta', summary: 'Beta', kind: 'badge');

$ok = new Responses(x200: new Responses\Response(description: 'OK'));

$openapi = new Openapi(
    info: new Info(title: 'Tags of 3.2', version: '1.0.0'),
    paths: new Paths(...[
        '/users' => new Paths\Path(get: new Paths\Operation(responses: $ok, tags: new Tags($users))),
        '/sessions' => new Paths\Path(
            delete: new Paths\Operation(responses: $ok, tags: new Tags($sessions, $beta)),
            servers: new Servers(new Servers\Server('https://auth.example.com', name: 'auth')),
        ),
    ]),
    servers: new Servers(
        new Servers\Server('https://api.example.com', description: 'Production', name: 'production'),
        new Servers\Server('https://staging.example.com', name: 'staging'),
    ),
    tags: new Tags($accounts, $users, $sessions, $beta),
    version: Version::V320,
);

return ['tags.json' => $openapi];
