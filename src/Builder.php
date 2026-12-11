<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi;

use EugeneErg\OpenApi\Building\Fragment;
use EugeneErg\OpenApi\Building\Fragments;
use EugeneErg\OpenApi\Building\RelativePath;
use EugeneErg\OpenApi\Components\Examples\Example;
use EugeneErg\OpenApi\Components\Links\Link;
use EugeneErg\OpenApi\Components\Parameters\ContentParameter;
use EugeneErg\OpenApi\Components\Parameters\Header\SchemaParameter as HeaderSchemaParameter;
use EugeneErg\OpenApi\Components\Parameters\Parameter;
use EugeneErg\OpenApi\Components\RequestBodies\Content;
use EugeneErg\OpenApi\Components\RequestBodies\RequestBody;
use EugeneErg\OpenApi\Components\Responses\Response;
use EugeneErg\OpenApi\Components\Schemas\Abstract\AbstractSchema;
use EugeneErg\OpenApi\Exceptions\InvalidArgumentOpenapiException;
use EugeneErg\OpenApi\Exceptions\Place;
use EugeneErg\OpenApi\Paths\Path;
use EugeneErg\OpenApi\Serialization\EncoderInterface;
use EugeneErg\OpenApi\Serialization\JsonEncoder;
use RuntimeException;
use stdClass;

use function dirname;
use function is_string;
use function sprintf;

/**
 * Builds one or several OpenAPI documents.
 *
 * Process is what resolves the references: Builder only keeps the documents and knows
 * the file name each of them will be saved under.
 */
final readonly class Builder
{
    /** @var array<string, Openapi> */
    public array $openapi;

    /**
     * The files that hold one object rather than a document.
     *
     * @internal
     */
    public Fragments $fragments;

    /**
     * The keys are file names, and they are what cross-file $refs carry:
     *
     *     new Builder(...['openapi.json' => $openapi]);
     *
     * Positional arguments would give numeric keys and, as a consequence, invalid
     * references of the form `0#/components/schemas/User`.
     *
     * Besides documents a description may keep single objects in files of their own — a
     * schema, a path item, a response:
     *
     *     new Builder(...['openapi.yaml' => $openapi, 'schemas/User.yaml' => $user]);
     *
     * Every other use of such an object is written as a reference to its file, relative to
     * the file that refers to it: `$ref: ../schemas/User.yaml`.
     */
    public function __construct(
        AbstractSchema|Content|ContentParameter|Example|HeaderSchemaParameter|Link|Openapi|Parameter|Path|PathItems|RequestBody|Response ...$openapi,
    ) {
        $documents = [];
        $this->fragments = new Fragments();

        foreach ($openapi as $fileName => $item) {
            if (!is_string($fileName) || $fileName === '') {
                throw new InvalidArgumentOpenapiException(
                    'Each Openapi document must be passed with its file name as the array key, '
                    . "for example: new Builder(...['openapi.json' => \$openapi]).",
                );
            }

            if ($item instanceof Openapi) {
                $documents[$fileName] = $item;
            } else {
                $this->fragments->add($fileName, new Fragment($item));
            }
        }

        if ($documents === [] && $this->fragments->items !== []) {
            throw new InvalidArgumentOpenapiException(
                'A file without a version of its own is written in the dialect of the document that refers to it: '
                . 'pass that document too.',
            );
        }

        $this->openapi = $documents;
    }

    /**
     * @return array<string, stdClass>
     */
    public function prepareToSave(string $path = '', bool $verbose = false): array
    {
        $path = rtrim($path, '/');
        $result = [];

        foreach ($this->openapi as $fileName => $value) {
            // the file name is the first step of the place of failure: with several
            // documents there is no telling which of them is at fault without it
            $result[$path === '' ? $fileName : $path . '/' . $fileName] = Place::in(
                fn (): stdClass => $value->toObject(new Process($this, $value, $verbose)),
                ...explode('/', $fileName),
            );
        }

        // a fragment is written once some document has referred to it, in its dialect;
        // a fragment may refer to another one, so the round goes on while it finds work
        $pending = $this->fragments->items;

        while ($pending !== []) {
            $built = false;

            foreach ($pending as $fileName => $fragment) {
                $context = $this->fragments->contextOf($fileName);

                if ($context === null) {
                    continue;
                }

                $holder = $this->fragments->aliasOf($fileName);

                if ($holder !== null) {
                    $this->fragments->use($holder, $context);
                }

                $result[$path === '' ? $fileName : $path . '/' . $fileName] = $holder === null
                    ? Place::in(
                        fn (): stdClass => $fragment->toObject(new Process($this, $context, $verbose, $fileName)),
                        ...explode('/', $fileName),
                    )
                    : (object) ['$ref' => RelativePath::between($fileName, $holder)];
                unset($pending[$fileName]);
                $built = true;
            }

            if (!$built) {
                // a file nothing refers to — `redocly split` leaves the unused components so —
                // is written in the one dialect of the description, if there is one
                $this->fragments->use((string) array_key_first($pending), $this->soleDialect($pending));
            }
        }

        return $result;
    }

    /**
     * Serialises the documents without writing them.
     *
     * @return array<string, string> a map of file path => its contents
     */
    public function encode(string $path = '', ?EncoderInterface $encoder = null, bool $verbose = false): array
    {
        $encoder ??= new JsonEncoder();
        $result = [];

        foreach ($this->prepareToSave($path, $verbose) as $fileName => $document) {
            $result[$fileName] = $encoder->encode($document);
        }

        return $result;
    }

    /**
     * Serialises the documents and writes them to disk.
     *
     * @return array<string, string> a map of file path => its contents
     */
    public function save(string $path = '', ?EncoderInterface $encoder = null, bool $verbose = false): array
    {
        $result = $this->encode($path, $encoder, $verbose);

        foreach ($result as $fileName => $content) {
            $directory = dirname($fileName);

            if ($directory !== '' && !is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
                throw new RuntimeException(sprintf('Cannot create directory "%s".', $directory));
            }

            if (file_put_contents($fileName, $content) === false) {
                throw new RuntimeException(sprintf('Cannot write file "%s".', $fileName));
            }
        }

        return $result;
    }

    /**
     * The document whose dialect every document of the description speaks.
     *
     * @param non-empty-array<string, Fragment> $pending
     */
    private function soleDialect(array $pending): Openapi
    {
        $result = null;

        foreach ($this->openapi as $document) {
            $result ??= $document;

            if ($document->version->featureSet() !== $result->version->featureSet()) {
                $result = null;

                break;
            }
        }

        return $result ?? throw new InvalidArgumentOpenapiException(sprintf(
            'Nothing refers to "%s", and the documents speak different versions of OpenAPI: a file '
            . 'without a version of its own is written in the dialect of the document that refers to it.',
            array_key_first($pending),
        ));
    }
}
