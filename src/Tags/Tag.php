<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Tags;

use EugeneErg\OpenApi\Extensions;
use EugeneErg\OpenApi\ExternalDocs;
use EugeneErg\OpenApi\Process;
use stdClass;

final readonly class Tag
{
    public Extensions $extensions;

    public function __construct(
        public string $name,
        public ?string $description = null,
        public ?ExternalDocs $externalDocs = null,
        ?Extensions $extensions = null,
        /** A short summary for display (3.2). */
        public ?string $summary = null,
        /**
         * The tag this one is nested under (3.2). It is written by name, and a tag of that
         * name has to be declared in the API description. A cycle cannot be built: the
         * parent exists before its child does.
         */
        public ?self $parent = null,
        /**
         * What sort of tag it is (3.2): any string; the registry of the OpenAPI Initiative
         * lists `nav`, `badge` and `audience`.
         */
        public ?string $kind = null,
    ) {
        $this->extensions = $extensions ?? new Extensions();
    }

    public function toObject(?Process $process = null): stdClass
    {
        $result = ['name' => $this->name];

        if ($this->summary !== null) {
            $process?->assertV32('The summary of a tag');
            $result['summary'] = $this->summary;
        }

        if ($this->description !== null) {
            $result['description'] = $this->description;
        }

        if ($this->externalDocs !== null) {
            $result['externalDocs'] = $this->externalDocs->toObject();
        }

        if ($this->parent !== null) {
            $process?->assertV32('The parent of a tag');
            $result['parent'] = $this->parent->name;
        }

        if ($this->kind !== null) {
            $process?->assertV32('The kind of a tag');
            $result['kind'] = $this->kind;
        }

        return (object) $this->extensions->appendTo($result);
    }
}
