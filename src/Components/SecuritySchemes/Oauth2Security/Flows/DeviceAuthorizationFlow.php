<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\SecuritySchemes\Oauth2Security\Flows;

use EugeneErg\OpenApi\Extensions;

/**
 * The OAuth 2.0 Device Authorization Grant, RFC 8628 (3.2): a TV or a console shows a code,
 * and the user confirms it on another device.
 */
final readonly class DeviceAuthorizationFlow extends AbstractFlow
{
    public function __construct(
        public string $deviceAuthorizationUrl,
        public string $tokenUrl,
        Scopes $scopes,
        ?string $refreshUrl = null,
        ?Extensions $extensions = null,
    ) {
        parent::__construct(
            scopes: $scopes,
            refreshUrl: $refreshUrl,
            extensions: $extensions,
        );
    }

    protected function getUrls(): array
    {
        return [
            'deviceAuthorizationUrl' => $this->deviceAuthorizationUrl,
            'tokenUrl' => $this->tokenUrl,
        ];
    }
}
