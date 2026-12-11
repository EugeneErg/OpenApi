<?php

declare(strict_types = 1);

use EugeneErg\OpenApi\Components;
use EugeneErg\OpenApi\Components\Examples;
use EugeneErg\OpenApi\Components\Examples\Example;
use EugeneErg\OpenApi\Components\Parameters;
use EugeneErg\OpenApi\Components\RequestBodies;
use EugeneErg\OpenApi\Components\Responses;
use EugeneErg\OpenApi\Components\Schemas;
use EugeneErg\OpenApi\Components\Schemas\Abstract\Discriminator;
use EugeneErg\OpenApi\Components\Schemas\Abstract\NodeType;
use EugeneErg\OpenApi\Components\Schemas\Abstract\Xml;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Paths;
use EugeneErg\OpenApi\Version;

// Examples as data and as sent, a discriminator with a fallback, and XML node types.
$cat = new Schemas\Object\Schema(
    properties: new Schemas\Object\Properties(
        petType: new Schemas\Object\Property(new Schemas\String\Schema(), required: true),
        name: new Schemas\Object\Property(new Schemas\String\Schema(xml: new Xml(nodeType: NodeType::Attribute))),
    ),
);
$dog = new Schemas\Object\Schema(
    properties: new Schemas\Object\Properties(
        petType: new Schemas\Object\Property(new Schemas\String\Schema(), required: true),
        bark: new Schemas\Object\Property(new Schemas\String\Schema(xml: new Xml(nodeType: NodeType::Cdata))),
    ),
);
// the discriminating property is optional here: without it, a payload is some other pet
$otherPet = new Schemas\Object\Schema(
    properties: new Schemas\Object\Properties(
        petType: new Schemas\Object\Property(new Schemas\String\Schema()),
    ),
    xml: new Xml(name: 'pet', nodeType: NodeType::Element),
);
$pet = new Schemas\Untyped\Schema(
    oneOf: new Schemas\Untyped\Schemas($cat, $dog, $otherPet),
    discriminator: new Discriminator(
        propertyName: 'petType',
        mapping: new Schemas\Untyped\Schemas(cat: $cat, dog: $dog),
        defaultMapping: $otherPet,
    ),
);

$openapi = new Openapi(
    info: new Info(title: 'Examples of 3.2', version: '1.0.0'),
    components: new Components(schemas: new Schemas\Untyped\Schemas(Pet: $pet, Cat: $cat, Dog: $dog, OtherPet: $otherPet)),
    paths: new Paths(...[
        '/pets' => new Paths\Path(get: new Paths\Operation(
            responses: new Responses(x200: new Responses\Response(
                description: 'The pets.',
                content: RequestBodies\Contents::fromArray([
                    'application/xml' => new RequestBodies\Content(
                        schema: new Schemas\Array\Schema(items: $pet, xml: new Xml(name: 'pets', nodeType: NodeType::Element)),
                        examples: new Examples(one: new Example(
                            summary: 'A single cat',
                            dataValue: new Schemas\Untyped\Value(new Schemas\Array\OpenapiArray(
                                new Schemas\Object\OpenapiObject(petType: 'cat', name: 'Tom'),
                            )),
                            serializedValue: '<pets><pet petType="cat" name="Tom"/></pets>',
                        )),
                    ),
                ]),
            )),
            parameters: new Parameters\Parameters(queries: new Parameters\Query\Queries(
                tags: new Parameters\Query\SchemaParameter(
                    new Schemas\Array\Schema(items: new Schemas\String\Schema()),
                    examples: new Examples(two: new Example(
                        dataValue: new Schemas\Untyped\Value(new Schemas\Array\OpenapiArray('small', 'grey')),
                        serializedValue: 'tags=small&tags=grey',
                    )),
                ),
            )),
        )),
    ]),
    version: Version::V320,
);

return ['examples.json' => $openapi];
