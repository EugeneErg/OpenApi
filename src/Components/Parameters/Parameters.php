<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\Parameters;

use EugeneErg\OpenApi\Components\Parameters\Abstract\AbstractParameter;
use EugeneErg\OpenApi\Components\Parameters\Abstract\AbstractParameters;
use EugeneErg\OpenApi\Components\Parameters\Abstract\AbstractSchemaParameter;
use EugeneErg\OpenApi\Components\Parameters\Cookie\Cookies;
use EugeneErg\OpenApi\Components\Parameters\Header\Headers;
use EugeneErg\OpenApi\Components\Parameters\Path\Paths;
use EugeneErg\OpenApi\Components\Parameters\Query\Queries;
use EugeneErg\OpenApi\Components\Parameters\Querystring\Querystrings;
use EugeneErg\OpenApi\Exceptions\ComponentsNotFoundOpenapiException;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Process;
use EugeneErg\OpenApi\Reference;
use EugeneErg\OpenApi\Serialization\Structure;
use stdClass;

use function sprintf;

final readonly class Parameters
{
    /** @var list<AbstractParameters> */
    public array $items;
    public Headers $headers;
    public Cookies $cookies;
    public Paths $paths;
    public Queries $queries;
    public Querystrings $querystring;

    public function __construct(
        ?Headers $headers = null,
        ?Cookies $cookies = null,
        ?Paths $paths = null,
        ?Queries $queries = null,
        /** The whole query string as one parameter (3.2); excludes `queries`. */
        ?Querystrings $querystring = null,
    ) {
        $this->headers = $headers ?? new Headers();
        $this->cookies = $cookies ?? new Cookies();
        $this->paths = $paths ?? new Paths();
        $this->queries = $queries ?? new Queries();
        $this->querystring = $querystring ?? new Querystrings();

        if (self::isUsed($this->querystring) && self::isUsed($this->queries)) {
            throw self::bothQueryForms();
        }

        $this->items = array_values(array_filter(
            [$headers, $cookies, $paths, $queries, $querystring],
            static fn (?AbstractParameters $item): bool => $item !== null,
        ));
    }

    /**
     * @return array<int, stdClass>
     */
    public function toArray(Process $process): array
    {
        $result = [];

        // "A unique parameter is defined by a combination of a name and location":
        // a repeat in one list is a broken document, and a reference does not hide it
        $seen = [];

        foreach ($this->items as $parameter) {
            $in = $parameter->in();

            if ($in === In::Querystring && self::isUsed($parameter)) {
                $process->assertV32('A querystring parameter');
            }

            foreach ($parameter->items as $name => $item) {
                if ($item instanceof Reference) {
                    // a reference takes its name from the component's declaration
                    $result[] = $item->toObject($process);
                    self::assertUnique($seen, $in, $this->declaredName($process, $in, $item) ?? (string) $name);

                    continue;
                }

                self::assertUnique($seen, $in, (string) $name);
                $searchItem = $item instanceof AbstractSchemaParameter ? $item : new CustomParameter($in, $item);
                $result[] = $process->findParameter($searchItem)
                    ?? (object) array_merge(
                        Structure::vars($item->toObject($process)),
                        ['name' => (string) $name, 'in' => $in->value],
                    );
            }

            foreach ($parameter->registered as $item) {
                $name = $this->declaredName($process, $in, $item);

                if ($item instanceof Reference) {
                    $result[] = $item->toObject($process);
                    self::assertUnique($seen, $in, $name ?? '');

                    continue;
                }

                $searchItem = $item instanceof AbstractSchemaParameter ? $item : new CustomParameter($in, $item);
                $result[] = $process->findParameter($searchItem) ?? throw new ComponentsNotFoundOpenapiException(sprintf(
                    'A %s parameter was passed without a name, but it is not registered in components.parameters: '
                    . 'pass it by name, or register it so the name comes from the registration.',
                    $in->value,
                ));
                self::assertUnique($seen, $in, $name ?? '');
            }
        }

        return $result;
    }

    /**
     * The parameter's name as components declares it: for a reference, and for a
     * parameter passed without a name, there is no other source of a name.
     */
    /**
     * "MUST NOT appear in the same operation (or in the operation's path-item) as any
     * `in: query` parameters": the query string is either described whole or by its parts.
     */
    public static function bothQueryForms(): InvalidArgumentOpenapiException
    {
        return new InvalidArgumentOpenapiException(
            'A querystring parameter describes the whole query string, so it cannot be combined with query parameters.',
        );
    }

    public static function isUsed(AbstractParameters $parameters): bool
    {
        return $parameters->items !== [] || $parameters->registered !== [];
    }

    private function declaredName(Process $process, In $in, AbstractParameter|Reference $item): ?string
    {
        $target = $item instanceof Reference ? $item->target : $item;

        if (!$target instanceof AbstractSchemaParameter && !$target instanceof ContentParameter) {
            return null;
        }

        return $process->openapi->findParameterName(
            $target instanceof AbstractSchemaParameter ? $target : new CustomParameter($in, $target),
        );
    }

    /**
     * @param array<string, true> $seen
     */
    private static function assertUnique(array &$seen, In $in, string $name): void
    {
        $key = $in->value . ' ' . $name;

        if (isset($seen[$key])) {
            throw new InvalidArgumentOpenapiException(sprintf(
                'Parameter "%s" in %s is listed twice: a parameter is unique by its name and location.',
                $name,
                $in->value,
            ));
        }

        $seen[$key] = true;
    }
}
