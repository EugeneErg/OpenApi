<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Paths;

use EugeneErg\OpenApi\Components\Parameters\Parameters;
use EugeneErg\OpenApi\Exceptions\Place;
use EugeneErg\OpenApi\Extensions;
use EugeneErg\OpenApi\Process;
use EugeneErg\OpenApi\Servers;
use stdClass;

final readonly class Path
{
    public Extensions $extensions;

    /**
     * The operations of the fixed fields, by field name: `get` … `trace` and `query`.
     *
     * @var array<string, Operation>
     */
    public array $operations;
    public Operations $additionalOperations;
    public Servers $servers;
    public Parameters $parameters;

    public function __construct(
        public ?Operation $get = null,
        public ?Operation $put = null,
        public ?Operation $post = null,
        public ?Operation $delete = null,
        public ?Operation $options = null,
        public ?Operation $head = null,
        public ?Operation $patch = null,
        public ?Operation $trace = null,
        ?Servers $servers = null,
        ?Parameters $parameters = null,
        public ?string $summary = null,
        public ?string $description = null,
        ?Extensions $extensions = null,
        /** QUERY (3.2): a safe, idempotent request with a body — a search, say. */
        public ?Operation $query = null,
        /** The other methods (3.2): `new Operations(PURGE: $purge)`. */
        ?Operations $additionalOperations = null,
    ) {
        $this->extensions = $extensions ?? new Extensions();

        $this->operations = array_filter([
            'get' => $this->get,
            'put' => $this->put,
            'post' => $this->post,
            'delete' => $this->delete,
            'options' => $this->options,
            'head' => $this->head,
            'patch' => $this->patch,
            'trace' => $this->trace,
            'query' => $this->query,
        ], static fn (?Operation $method) => $method !== null);
        $this->additionalOperations = $additionalOperations ?? new Operations();
        $this->servers = $servers ?? new Servers();
        $this->parameters = $parameters ?? new Parameters();
    }

    public function toObject(Process $process): stdClass
    {
        $result = [];

        if ($this->summary !== null) {
            $result['summary'] = $this->summary;
        }

        if ($this->description !== null) {
            $result['description'] = $this->description;
        }

        foreach ($this->operations as $name => $method) {
            if ($name === 'query') {
                Place::in(static fn () => $process->assertV32('The QUERY method'), $name);
            }

            $result[$name] = Place::in(static fn (): stdClass => $method->toObject($process), $name);
        }

        if ($this->additionalOperations->items !== []) {
            $result['additionalOperations'] = Place::in(
                function () use ($process): stdClass {
                    $process->assertV32('additionalOperations');

                    return $this->additionalOperations->toObject($process);
                },
                'additionalOperations',
            );
        }

        if ($this->servers->items !== []) {
            $result['servers'] = $this->servers->toArray($process);
        }

        if ($this->parameters->items !== []) {
            $result['parameters'] = $this->parameters->toArray($process);
        }

        return (object) $this->extensions->appendTo($result);
    }
}
