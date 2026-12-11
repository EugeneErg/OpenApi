<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\SecuritySchemes\Oauth2Security;

use EugeneErg\OpenApi\Components\SecuritySchemes\AbstractSecurityScheme;
use EugeneErg\OpenApi\Extensions;
use stdClass;

final readonly class Scheme extends AbstractSecurityScheme
{
    public function __construct(
        public Flows $flows,
        ?string $description = null,
        ?Extensions $extensions = null,
        /** Consumers "SHOULD refrain from usage of the declared scheme" (3.2). */
        bool $deprecated = false,
        /** The URL of the authorization server metadata, RFC 8414 (3.2). */
        public ?string $oauth2MetadataUrl = null,
    ) {
        parent::__construct(
            type: 'oauth2',
            description: $description,
            extensions: $extensions,
            deprecated: $deprecated,
        );
    }

    public function toObject(): stdClass
    {
        $result = parent::toObject();
        $result->flows = $this->flows->toObject();

        if ($this->oauth2MetadataUrl !== null) {
            $result->oauth2MetadataUrl = $this->oauth2MetadataUrl;
        }

        return (object) $this->extensions->appendTo($result);
    }
}
