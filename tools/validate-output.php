<?php

declare(strict_types = 1);

/*
 * A check of the output by a third-party validator.
 *
 *     composer validate-output
 *
 * The read → write round trip proves the document was not lost, but not that it is
 * valid: the package could read and write in the same wrong way. So everything the
 * tests/Cases/BuilderTest cases build is handed to Redocly — in both formats, because
 * YAML is written by an encoder of our own and its mistakes are invisible in JSON.
 *
 * Only the structural rules (`struct`) are checked: stylistic advice such as "add a
 * licence" has nothing to do with validity.
 *
 * KNOWN_DEFECTS are the places where the validator, not the package, departs from the
 * specification. Every one of them was checked against the text of OpenAPI and left with
 * an explanation, because a check that fails on somebody else's mistakes is worse than no
 * check at all.
 *
 * Node.js is required; Redocly itself is downloaded through npx on the first run.
 */

use EugeneErg\OpenApi\Builder;
use EugeneErg\OpenApi\Openapi;
use EugeneErg\OpenApi\Serialization\YamlEncoder;

require __DIR__ . '/../vendor/autoload.php';

$directory = sys_get_temp_dir() . '/eugene-erg-openapi-validate';

if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
    fwrite(STDERR, "Cannot create {$directory}\n");

    exit(2);
}

// a previous run is taken away whole: a split case leaves directories behind
exec(sprintf('rm -rf %s/*', escapeshellarg($directory)));

$config = $directory . '/struct-only.yaml';

// the structure, and that every reference leads somewhere: across files too
file_put_contents($config, "rules:\n  struct: error\n  no-unresolved-refs: error\n");

$written = 0;
$roots = [];

foreach ((array) glob(__DIR__ . '/../tests/Cases/BuilderTest/Objects/*.php') as $path) {
    $path = (string) $path;
    $case = basename($path, '.php');
    $documents = require $path;

    if (!is_array($documents)) {
        continue;
    }

    /** @var array<string, object> $documents */
    $builder = new Builder(...$documents);

    // both formats: YAML is written by an encoder of our own, and JSON will not show its
    // mistakes; and both forms: the verbose one writes out the defaults, and getting
    // those wrong is just as easy. Every variant gets a directory of its own, the files
    // keep their names and paths in it: in a split description they refer to each other.
    // A YAML file keeps the name `.json` the references use — YAML is read the same way.
    foreach ([false, true] as $verbose) {
        foreach (['json' => null, 'yaml' => new YamlEncoder()] as $format => $encoder) {
            $variant = sprintf('%s--%s%s', $case, $format, $verbose ? '--verbose' : '');

            foreach ($builder->encode('', $encoder, $verbose) as $name => $content) {
                $file = $directory . '/' . $variant . '/' . $name;

                if (!is_dir(dirname($file))) {
                    mkdir(dirname($file), 0o775, true);
                }

                file_put_contents($file, $content);
                ++$written;

                // only the documents are linted: a fragment is checked where it is used
                if ($documents[$name] instanceof Openapi) {
                    $roots[] = $variant . '/' . $name;
                }
            }
        }
    }
}

printf("Built %d documents in %s\n", $written, $directory);

$command = sprintf(
    'cd %s && npx --yes @redocly/cli@2 lint --config %s %s 2>&1',
    escapeshellarg($directory),
    escapeshellarg(basename($config)),
    implode(' ', array_map('escapeshellarg', $roots)),
);

/**
 * Where the validator departs from the specification: a substring of the message => why
 * this is not our mistake.
 */
const KNOWN_DEFECTS = [
    // JSON Schema 2020-12 declares $vocabulary an object of URI => bool; Redocly expects a string
    'at #/components/schemas/Node/$vocabulary' => '$vocabulary is an object in JSON Schema 2020-12',
    // a Response Object of 3.2 has no required field: neither the specification nor the
    // schema of the OpenAPI Initiative requires a description, Redocly still does
    'response-without-description-32--' => 'the description of a response is optional since 3.2',
    // since 3.2 a document is named by its $self, and a reference by that URI is resolved
    // against the documents of the description; Redocly goes to the network instead
    'Failed to load https://example.com/' => 'a reference to a $self URI names a document of the description',
];

exec($command, $output, $status);

$report = implode("\n", $output);

if ($status !== 0) {
    $unexplained = [];

    foreach ($output as $number => $line) {
        if (!str_starts_with($line, '[')) {
            continue;
        }

        // the place is on the first line of a problem, the message after an empty one
        $problem = $line . "\n" . ($output[$number + 2] ?? '');

        foreach (array_keys(KNOWN_DEFECTS) as $known) {
            if (str_contains($problem, $known)) {
                continue 2;
            }
        }

        $unexplained[] = $line;
    }

    if ($unexplained === []) {
        foreach (KNOWN_DEFECTS as $known => $why) {
            printf("known validator defect: %s (%s)\n", $known, $why);
        }

        echo "Every document is valid.\n";

        exit(0);
    }

    echo $report, "\n";

    if (str_contains($report, 'npx: not found') || str_contains($report, 'command not found')) {
        fwrite(STDERR, "\nRedocly needs Node.js; install it or run the linter yourself on the files above.\n");
    }

    exit(1);
}

// in its report Redocly lists every file — only the total is kept
foreach ($output as $line) {
    if (str_contains($line, 'valid') || str_contains($line, 'error')) {
        echo $line, "\n";
    }
}
