<?php

declare(strict_types = 1);

use EugeneErg\OpenApi\Components;
use EugeneErg\OpenApi\Components\Responses;
use EugeneErg\OpenApi\Components\SecuritySchemes;
use EugeneErg\OpenApi\Components\SecuritySchemes\Oauth2Security;
use EugeneErg\OpenApi\Components\SecuritySchemes\Oauth2Security\Flows;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths;
use EugeneErg\OpenApi\Securities;
use EugeneErg\OpenApi\Version;

// The security of 3.2: the device authorization grant, the metadata of the authorization
// server, and a scheme marked as deprecated.
$watch = new Flows\Scope('Watch the channels');

$tv = new Oauth2Security\Scheme(
    flows: Flows::createAuthorizationCode(
        new Flows\AuthorizationCodeFlow(
            authorizationUrl: 'https://auth.example.com/authorize',
            tokenUrl: 'https://auth.example.com/token',
            scopes: new Flows\Scopes(...['tv:watch' => $watch]),
        ),
        deviceAuthorization: new Flows\DeviceAuthorizationFlow(
            deviceAuthorizationUrl: 'https://auth.example.com/device',
            tokenUrl: 'https://auth.example.com/token',
            scopes: new Flows\Scopes(...['tv:watch' => $watch]),
        ),
    ),
    description: 'Sign in on the TV, confirm on the phone.',
    oauth2MetadataUrl: 'https://auth.example.com/.well-known/oauth-authorization-server',
);

$legacyKey = new SecuritySchemes\ApiKeySecurity\Scheme(
    name: 'X-Api-Key',
    in: SecuritySchemes\ApiKeySecurity\In::Header,
    description: 'Use the oauth2 scheme instead.',
    deprecated: true,
);

$openapi = new Openapi(
    info: new Info(title: 'Security of 3.2', version: '1.0.0'),
    components: new Components(securitySchemes: new SecuritySchemes(tv: $tv, legacyKey: $legacyKey)),
    paths: new Paths(...[
        '/channels' => new Paths\Path(get: new Paths\Operation(
            responses: new Responses(x200: new Responses\Response(description: 'The channels.')),
            security: new Securities(
                new Securities\SecuritySchemes($watch),
                new Securities\SecuritySchemes($legacyKey),
            ),
        )),
    ]),
    version: Version::V320,
);

return ['security.json' => $openapi];
