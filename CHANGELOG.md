# Changelog

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the versions
follow [semver](https://semver.org/).

## [2.3.0]

### Added

- **`SymfonyYamlDecoder`** reads YAML through `symfony/yaml`, for a project without ext-yaml. The
  package is suggested, not required. A plain date stays a string, as with `YamlDecoder`: symfony/yaml by
  itself makes a timestamp of `2024-01-01`, so a `default` or an `enum` with a date was refused, and
  an `example` became a number. The decoder README used to give as an example had that fault: replace it with
  this class.
- **`Decoders::of($file)`** chooses the decoder by the name of a file: JSON or YAML, and for YAML
  ext-yaml where it is available, symfony/yaml where it is not.
- **`Structure` takes a date.** A `DateTimeInterface` from a parser becomes the string YAML had; it
  used to become an empty map.

## [2.2.1]

### Fixed

- **`YamlDecoder` keeps `{}` apart from `[]`.** ext-yaml returns both as an empty array, and a map
  numbered `0, 1` as a list: `security: [{}]` (a requirement met without authorization) was read as
  `[[]]`, and an empty `paths`, `components`, `properties` or `example` as a list. Now every map is
  marked as one while parsing, so the YAML read is the same as the JSON of the same document; the
  merge key `<<` still merges.
- **`Structure` keeps an empty object a map.** A parser that returns maps as objects (symfony/yaml with
  `Yaml::PARSE_OBJECT_FOR_MAP`) had its `{}` turned into `[]` all the same; the decoder over
  symfony/yaml in README now passes that flag.
- **`contentSchema` without `contentMediaType` is read and kept.** JSON Schema 2020-12 says it
  "SHOULD be ignored" then, not that it is invalid, and immich's document now carries it so; the string
  schemas no longer refuse it.

## [2.2.0]

Descriptions split into files of one object each, as `redocly split` lays them out: read and
written, the layout kept.

### Added

- **A file per object.** `Builder` takes, beside the documents, a schema, a path item, a response,
  a request body, a parameter, a header, an example, a link, a media type or a callback under a file
  name: `new Builder(...['openapi.yaml' => $api, 'schemas/User.yaml' => $user])`. Every use of the
  object becomes a reference to its file, relative to the file that refers to it
  (`$ref: ../schemas/User.yaml`, `$ref: '#'` for a schema that refers to itself); a declaration in
  `components` is written as such a reference too, and an operation without an id is reached by
  `operationRef: paths/users.yaml#/get`. The file is written in the dialect of the document that
  refers to it; documents of different versions cannot share it. One object passed as two files is
  kept in the first and referred to from the second.
- **`Reader::readDescription()`** reads every file of such a description and returns what `Builder`
  accepts, so `new Builder(...Reader::readDescription($files))` writes the layout back. A file
  without the `openapi` field is read as what the place that refers to it expects, in the dialect of
  the document that does; one nothing refers to is read by its directory (`components/schemas/` and
  the like). The declaration in `components` and the file are one object. Files taken for two kinds
  of object, or shared by documents of different versions, are refused.

### Changed

- **`Reader::readAll()` accepts split descriptions** and returns their documents only: writing them
  back bundles the description into self-contained documents.
- **References are resolved relative to the file they stand in**, as RFC 3986 resolves any:
  `../openapi.yaml#/components/schemas/User` from `paths/users.yaml`. A key that matches as it is
  still works. `$dynamicRef` and a discriminator `mapping` name files the same way; a mapping value
  without `#` is a schema name first, as the specification recommends, and a file otherwise.
- The place of a build failure names a file in a directory as `schemas/User.yaml/…` rather than
  with the slash escaped.

### Fixed

- **A `$dynamicRef` to the schema it stands in** — the everyday tree — failed to build: the target
  arrives deferred, and its anchor was not looked up through it.

## [2.1.0]

OpenAPI 3.2. Its schemas are the same JSON Schema 2020-12 as in 3.1, so what is new lies around
them; the package writes and reads it field by field.

### Added

- **Versions 3.1.2, 3.2.0 and 3.2.1** (`Version::V312`, `V320`, `V321`). `Version::isV31()` now
  means "3.1 or later", `isV32()` "3.2 or later", and `featureSet()` gives `3.0`, `3.1` or `3.2`.
- **`$self`** (`new Openapi(self: …)`), the URI of a document. A reference into a document with
  `$self` is written with that URI; the reader resolves references against the `$self` of the
  document they stand in and finds the target by its `$self`, whatever its file name.

- **QUERY and other methods.** `Path(query: …)` for QUERY, and `Path(additionalOperations: new
  Operations(PURGE: …))` for a method without a field of its own; such a map refuses the fixed
  methods in any capitalization and anything that is not an HTTP token. A Link reaches these
  operations as it reaches the others, and the path template is checked against them too.
- **A response may have a `summary`**, and its `description` is optional since 3.2
  (`Response::$description` became `?string`; before 3.2 the build still requires it).
- **`in: querystring`** — the whole query string as one value: `Parameters(querystring: new
  Querystring\Querystrings(criteria: $contentParameter))`. It takes only a `ContentParameter`, at
  most one, and refuses query parameters beside it on the same operation or its path.
- **The cookie style** (`Cookie\SchemaParameter(style: Cookie\Style::Cookie)`) of RFC 6265, and
  **`allowReserved` on path and form-style cookie parameters**.
- **Tags form a tree**: `Tag(summary: …, parent: $accounts, kind: 'nav')`. The parent is passed
  as the object and written by name; the build requires a tag of that name in the tags of some
  document of the description, and the reader refuses parents that go round in a circle.
- **A server has a `name`**, unique within its list.
- **Streams and positional multipart.** `Content(itemSchema: …)` describes each item of a
  sequential media type (`application/jsonl`, `text/event-stream`, `multipart/mixed`);
  `Content(prefixEncoding: new PrefixEncoding(…), itemEncoding: …)` matches multipart parts by
  position. Encoding Objects nest (`encoding`, `prefixEncoding`, `itemEncoding` on `Encoding`).
  Encoding by name and by position exclude each other, and positional encoding is refused on
  non-multipart content.
- **`components.mediaTypes`** (`Components(mediaTypes: new MediaTypes(Events: $content))`): a
  `Content` registered there is written as a `$ref` wherever it is used, and read back as one
  object.
- **The device authorization flow** (`Flows\DeviceAuthorizationFlow`, RFC 8628): every
  `Flows::create…()` takes it as its last argument, and `Flows::createDeviceAuthorization()`
  makes a scheme of it alone. An oauth2 scheme has `oauth2MetadataUrl` (RFC 8414), and any
  scheme can be `deprecated`.
- **Examples as data and as sent**: `Example(dataValue: …, serializedValue: …)`, with the
  exclusions the specification sets between them, `value` and `externalValue`.
- **`Discriminator(defaultMapping: $schema)`**, a registered schema written as its reference.
  The reader accepts schema names in `mapping` and `defaultMapping` too, not only references.
- **`Xml(nodeType: NodeType::Attribute)`** — `element`, `attribute`, `text`, `cdata`, `none` —
  which replaces the deprecated `attribute` and `wrapped` and excludes them.

### Fixed

- **A schema without a type that takes null, in 3.1.** 3.1 has no `nullable` flag and such a schema no type to
  add `null` to, so the flag was lost: `nullable` around a `$ref` wrote the bare `$ref`. Now null is an
  alternative to what the schema constrains, `anyOf: [<constraints>, {type: null}]`; title, description and the
  other words about the schema stay outside. A schema that constrains nothing takes null as it is.
- **A content parameter in `components.parameters` could not be read**, although the builder
  writes one and the specification allows it; the reader now keeps its location in the
  registration. Querystring parameters, which always have `content`, depend on it.
- **Patch versions were treated as different dialects**: documents of 3.1.0 and 3.1.1 could not
  refer to each other. The specification says the patch version "SHOULD NOT be considered by
  tooling"; references now cross between documents of one `major.minor`.

## [2.0.1]

### Fixed

- **`x-` fields beside a `$ref` were lost in 3.1.** The reader dropped them, and a schema of one
  `allOf` was written as its member even when it had extensions of its own. In 3.1 a `$ref` is an
  ordinary keyword, and `{$ref, x-state}` is now read and written as `{allOf: [$ref], x-state}`.
  Found by the Immich document, whose NestJS generator marks deprecated properties this way.
- **A boolean enumeration of `null` alone crashed the reader** with an `Error` instead of an
  exception of the package. It is now refused as an empty enumeration, as for the other types.
  Found by PHPStan 2.4.

## [2.0.0]

Published as 2.0.0 while this file still called it 3.0.0; the two sections below it, 2.1.0 and an
earlier 2.0.0, were never tagged and are part of this release too.

A major release: the signatures of the enumerations and of `Operation` have changed. Everything was
found by two checks: running real specifications through the read → write → compare round trip
(seventeen documents, from the OAI examples to Kubernetes, Elasticsearch and Camunda 8) and a
third-party validator of the output — the round trip also closes when the package reads and writes
in the same wrong way.

### Changed (incompatibly)

- **The enumerations were reworked.** Only the annotations are left on `*\EnumSchema`: a checking
  keyword beside `enum` either changes nothing or makes some of the values unreachable. Added:
  `format` (strings and numbers), `content*` (strings), `$comment`, `$defs`, `$id`, `$anchor`,
  `$dynamicAnchor`, `$vocabulary`.
- **`const` was removed from the ordinary schemas.** A single value is an `EnumSchema` with one
  member; in 3.1 it is printed as `const`, in 3.0 as an `enum`.
- `Boolean\EnumSchema` takes one `bool $value`; `null` ("both values") is no longer accepted — that
  is simply `Boolean\Schema`.
- `Operation::$security` became `?Securities`: `null` means inherit, `new Securities()` means open.
- `Operation::$responses` became `?Responses`: in 3.1 the responses are optional, in 3.0 their
  absence is still an error (at build time).
- **The maps reject items without a name**, and the lists items with one. Before, the key `'7'`
  quietly became a position when unpacked, and names in lists quietly disappeared. `::fromArray()`
  was added for any names at all.
- `Schemas` is checked at the place where it is used: `components.schemas`, `mapping` and `$defs`
  take names only; `allOf`, `anyOf`, `oneOf` and `prefixItems` take the absence of names only.
- A nameless parameter of an operation has to be registered in `components.parameters`; such
  parameters lie in `AbstractParameters::$registered`.
- `Encoding`: `explode`, `allowReserved` and `style` became nullable and are printed only when they
  are set — in 3.1 giving them explicitly changes how multipart is handled.
- `Contents` rejects `encoding` on types other than forms and `multipart/*`.
- The keys of an operation's responses are checked: a code, a pattern such as `4XX`, or `default`.
- The names of the components are checked against `^[a-zA-Z0-9._-]+$`.
- `YamlDecoder` reads by the YAML 1.2 core schema.
- `Parameters\Path\Style::matrix` was renamed to `Style::Matrix` — like its neighbours `Label` and
  `Simple`.
- `Operation::$requestBody` and the containers of an operation's parameters accept a `Reference`, so
  their types were widened.
- **`required: false` on a path parameter is rejected**: "If the parameter location is "path" … its
  value MUST be true". Before, the keyword was not read at all.
- **An operation's list of parameters is checked for repeats**: a parameter is unique by the pair
  "name + location". Before, one and the same parameter passed by name and as a reference was
  printed twice, and the document became invalid.
- `Paths`, `PathItems` and `Responses` take the extensions as the first parameter of the constructor,
  so their items are passed by name only (as before) or through `fromArray()`.

### Added

- **`Paths\DeferredOperation`** — a deferred reference to an operation. Without it an operation that
  refers to itself (pagination) could not be described at all: an object cannot be passed to its own
  constructor. `Link::$operation` accepts it as well.
- **`Schemas\Null\Schema`** — the `null` type out of 3.1: a single value is admissible. 3.0 has no
  such type, and the build rejects it.
- **`format` on a schema of any type.** The specification declares it an optional annotation
  applicable to any value, so it moved into `AbstractSchema`. Strings, integers and numbers still
  accept an enum of the known values; the `$format` property is now a string — what will land in the
  document.
- **The `x-*` extensions** — the `Extensions` class and an `extensions` parameter on every object
  where the specification admits them. The name is written without the prefix; a name with the prefix
  and the reserved `oai-`/`oas-` are rejected. The Paths Object, an operation's Responses Object and
  the Callback Object take the extensions as the second argument of `fromArray()`; on `webhooks` and
  the sections of `components` they are rejected — there the extensions belong to the object itself.
  On a `Discriminator` extensions are admissible in 3.1 only.
- **Strict reading — `Reader::read($content, strict: true)`, and that is the default.** A field the
  specification does not define the package used to drop in silence: a document is read in order to
  be changed and written back, and such a field disappeared without a trace. Now reading names every
  place it did not understand (`strict: false` brings the old behaviour back). What was read and
  dropped — `uniqueItems` on a string, the siblings of a `$ref` in 3.0, `encoding` on JSON, an
  example beside an enumeration — does not count as misunderstood.
- The empty `toObject()` overrides on `Integer\EnumSchema` and `Number\EnumSchema` were removed: the
  parent already printed everything and appended the extensions.
- What used not to be checked now is: three files in a ring (`a → b → c → a`) and a reference outside
  the documents handed over, a URL included — the refusal says exactly "the file was not handed to
  the reader" rather than "the target was not found".
- **`SchemaReader` was cut** from 1421 lines into four parts along what is read by different rules:
  `ValueReader` for the values (`default`, `example`, the members of an enumeration: a value has no
  keywords but does have a type), `EnumReader` for the enumerations (the set of values is taken
  apart, and it decides the fate of the neighbouring keywords), `Keywords` for which type of value a
  keyword applies to (three of the passes need that knowledge), and `SchemaReader` itself for picking
  the branch by the type and reading that branch's keywords. The calls from outside did not change.
- **The words of the core vocabulary were gathered into `Schemas\Abstract\Resource`:** `$id`,
  `$schema`, `$vocabulary`, `$anchor`, `$dynamicAnchor`, `$dynamicRef`, `$defs` and `$comment` leave
  the schemas' constructors and are passed as one `resource:` object. Eight parameters became one,
  and `Array\Schema` had thirty-eight of them.

  The grouping follows the specification rather than "rarely used": this is exactly the 2020-12 core
  vocabulary — words about the schema itself rather than about the value. Hence the shared rules,
  which `Resource` now checks itself: a dialect and a vocabulary are admissible at the root of a
  resource only (beside an `$id`), and in 3.0 the whole group is absent. The annotations (`title`,
  `description`) and the composition (`allOf`, `oneOf`) were not folded up: those are logical groups,
  but `description` and `allOf` are the most frequent fields in a document, and a wrapper around them
  would cost more than it saves.
- **`$schema` on a schema (3.1)** — the dialect of a single schema. `jsonSchemaDialect` sets it for
  the whole document, and the specification allows overriding it "in any Schema Object that is a
  schema resource root", that is, where an `$id` is declared; without an `$id` the package rejects
  it. Before there was nothing to write this with, and strict reading wrongly counted the keyword as
  unknown.
- **A failure during a build names the place in the document:**
  `openapi.json/paths/~1users~1{id}/get/responses/200/content/application~1json/schema: …`. Before,
  the message said what was missing but not where: what refuses is the deepest object, and it does
  not know its own place. Now the containers add it on the way up, as a pointer by RFC 6901, as the
  reader writes it. The place is available separately as well — `place()` on any exception of the
  package; on a failure inside a constructor it is `null`.
- **Verbose printing — `prepareToSave(verbose: true)`, `encode(verbose: true)`,
  `save(..., verbose: true)`.** The values that equal their default are written out. The document
  does not change because of it, and that is checked: the verbose form, read back and built briefly,
  has to match the brief one. Where a default changes the meaning (`encoding` in 3.1, the exclusive
  bounds, `nullable` in 3.1), the verbose form stays silent.
- **`declareType: false` on the string, number and integer schemas** — as on the object and the
  array. `{"minLength": 3}` declares no type: a value of another type fits such a schema, and before
  there was nothing to write that with (see README, "A check without a declared type").
- `Untyped\EnumSchema` — an enumeration of values of different types.
- `HttpSecurityScheme` — any IANA HTTP scheme except basic and bearer (Digest, Negotiate…).
- `Securities\Role` — roles for schemes of other types (3.1; in 3.0 their list has to be empty) and
  `Securities\ScopeName` — a scope named by its name, for when the document does not declare it.
- The checks on enumerations: an empty list, repeats, a `null` among the values, a `default` outside
  the list, values outside a known `format`, values of one type in an `Untyped\EnumSchema`.
- Reading enumerations by their meaning: see README, "Enumerations".
- `Object\Schema(required: …)` — the required names that `properties` does not describe (the "one of
  the fields is required" pattern, through `oneOf`).
- `RealWorldTest` on the OAI examples and the Swagger Petstore, `tests/Support/SemanticDiff` with the
  list of insignificant differences, and the `composer real-world` command — seventeen documents,
  among them one from each of several generators on purpose: FastAPI, NestJS, drf-spectacular,
  go-swagger, kube-openapi, .NET, Go, Spring Boot, openapi-extractor for PHP and the Elasticsearch
  specification compiler. Two of the documents the specification does not admit, and the refusal is
  checked together with its wording.
- **`composer validate-output`** — a third-party check of the output. The read → write round trip
  proves the document was not lost, but not that it is valid: the package could read and write in the
  same wrong way. The command builds every `BuilderTest` case in JSON and in YAML (the YAML encoder
  is our own, and its mistakes are invisible in JSON) and hands Redocly's structural rules the
  result. Where the validator itself departs from the specification is listed in `KNOWN_DEFECTS`,
  with an explanation of every entry.
- The `kitchen-sink-30` and `kitchen-sink-31` cases — one document per version, holding every object
  of the specification.
- `RandomDocument::mixedVersions()` and a property for it: one `Builder` holding 3.0 and 3.1 side by
  side, each document written to its own version and read back as it stands.
- Reading any text at all now either succeeds or is refused with an exception of the package, and
  that is checked on mutated documents: a `TypeError`, a warning or a walk without an end would mean
  the reader met a shape it does not describe.
- `Reader\Registry::fileOf()` is gone: nothing called it.
- `Reader\SchemaReader::readValue()` lost its `$type` parameter, and `ValueReader::readValue()` is
  gone with it: nothing ever passed a type, so the typed branches were unreachable. A value beside
  no schema of its own is read as any JSON value, which is what those callers always got.
- The tests now cover the refusals as well as the successes: a deferred schema that resolves to
  itself or points outside `components`, an anchor that is not a plain name, mutualTLS in 3.0, a
  scope declared in no flow, a security scheme no components section declares, a broken Link, a
  cycle among components other than schemas, a `$dynamicRef` at a file nobody passed, a malformed
  document of every shape a node can refuse, `save()` writing to disk, `Structure` as a decoder of
  one's own uses it, and every form a Link parameter can take. `composer coverage` went from 92% of
  the lines to 98%.
- **`RoundTripPropertyTest`** — the same round trips on documents nobody wrote. `RandomDocument`
  combines the objects of the package at random (one file and several, both versions, JSON and YAML,
  brief and verbose) and the properties are stated as laws: building is idempotent, so what is read
  from a built document and built again has to come out the same text. The generator carries its own
  xorshift rather than `mt_rand`, because a failure that cannot be repeated by its seed is not a
  failure anybody can fix. The two defects above were found by it within the first two hundred
  documents.
- `.gitattributes`: the tests, the corpus of real specifications and the development tooling are
  `export-ignore`d, so `composer require --prefer-dist` no longer unpacks them into `vendor/`; the
  line endings in the repository are normalised to `\n`, because the fixtures' expected JSON must not
  become CRLF on a Windows checkout.
- CI runs PHP 8.5 as a job that does not gate the build: `composer.json` allows `^8.3`, so the
  runtime has to be tried somewhere, while a deprecation raised inside php-cs-fixer or PHPStan on a
  runtime newer than they support is not a defect of this package.
- `composer coverage` and a CI job for it: the point is not a number to hit but the lines no test has
  ever executed. The test jobs stay without a coverage driver — the suite is run far more often than
  it is read.

### Fixed

- **A reference could cross a version boundary unnoticed.** A document of 3.0 sharing an object with
  a document of 3.1 got a `$ref` into it, and what it pointed at was written to 3.1: `type: null`
  is a legal target there and an illegal schema on the side that reads it, with nothing in the text
  to say so. One OpenAPI Description conforms to one version of the specification, so the build now
  refuses such a reference and names both files and both versions. Documents of different versions
  in one `Builder` are still fine while they do not reach into each other.
- **A recursive YAML anchor hung the reader.** ext-yaml resolves `a: &anchor` / `b: *anchor` into a
  structure that contains itself — `$parsed['a']['b'] === $parsed['a']` — and walking it never
  finished: reading somebody else's document could take the process with it. The depth is now
  bounded at the 512 levels `json_decode()` stops at, and such a document is refused with a message
  that says why. Nothing can be written back from a cycle in data anyway: neither JSON nor the
  objects of this package can express one.
- **A body expression built a JSON Pointer with an empty first segment.**
  `Link\Parameter::responseBody('/next')` gave `$response.body#//next` — a pointer to the member
  `""` of the member `next` — because the slash was always added to the argument. A pointer starts
  with a slash (RFC 6901), so both spellings now mean the same member and give `#/next`;
  `expression()` is there for anything else, including the old form. Found by writing the test that
  pins every form of a Link parameter down.
- **An enumeration of strings lost `contentEncoding`, `contentMediaType` and `contentSchema`.** By
  JSON Schema those keywords assert nothing, and `String\EnumSchema` has slots for all three, but
  the reader counted them among the keywords that need a subschema and rewrote the schema as an
  `allOf`. They are now kept on a string enumeration and dropped on an enumeration of any other
  kind, where they mean nothing at all.
- **A reference to a whole `components` section could not be read back.** Two documents handed the
  same container object printed the second one as
  `"schemas": {"$ref": "other.json#/components/schemas"}`, and the specification has no place for a
  reference there: `schemas` is a `Map[string, Schema Object]`, so a `$ref` in it is the name of a
  component — which is exactly what the package's own reader said. Sharing the items is what makes
  a `$ref`; sharing the container now means both documents declare the same components, and each
  writes its section out.
- **A Link could not name an operation outside `paths`.** An operation in `webhooks`,
  `components.pathItems` or a Callback Object is an operation of the document all the same —
  `operationId` "MUST be resolved within the scope of the OpenAPI Description" — but the reader
  declared the ids of `paths` alone, so it refused a document the package itself had just written.
  Both sides now know all four places a Path Item Object lives in, and `operationRef` points into
  any of them. A Link that names an operation by `operationId` is checked too: the written document
  says nothing about where that operation is, so a dangling id is now a build error rather than a
  link somebody discovers later.
- **A `$dynamicRef` to a neighbouring file wrote an anchor that was not there.** A dynamic anchor is
  found by name, and a plain `#node` names one in the file that carries it, so a target in another
  document was unreachable — the build wrote it and the reader would not read it. The reference now
  carries the file (`other.yaml#node`), and the reader resolves it there. A target that no document
  declares in `components.schemas` has no name at all, and the build says so instead of writing a
  reference that leads nowhere.
- **A reference to `components.requestBodies` was spread out as a copy** instead of a `$ref`: an
  operation wrote the body in full (236 places in Elasticsearch).
- **A `$ref` to `components.callbacks` was read as a callback expression**, and the output was
  `"$ref": {}` — an inadmissible form. The section itself was not declared in the registry at all,
  so such a reference resolved nowhere.
- **The checks on strings and numbers were lost on a schema without a `type`** (`minLength`,
  `pattern`, `multipleOf`, the bounds), and in 3.0 a schema with a keyword about arrays
  (`uniqueItems`, `minItems`) rejected the document outright: the "items is required" rule belongs to
  a declared `type: "array"` rather than to any mention of an array.
- **A reference's own description (3.1) was lost** on a request body and on an operation's parameter.
- **A parameter with `content` was written invalidly:** the content type was printed as a `mimeType`
  field beside `content` rather than as a key inside it. Found by the third-party validator
  (`composer validate-output`) — the read → write round trip let it through, because the reader read
  the package's own mistake back.
- **The YAML encoder spoiled empty maps and lists inside a sequence:** `-       servers:` instead of
  `- {}`. The document did not read back after that.
- **A cookie parameter lost its `explode`:** the reader put `false` in, while the class defaulted to
  `true` (the form style), so the value changed on reading. Now the reader passes `null`, and every
  parameter class knows the default for its own style.
- **Large integer bounds were spoiled.** `maximum: 9223372036854775807` went through a float and
  became `-9223372036854775808`, and `18014398509481983` came out one greater. Numbers are read and
  kept as they were written: the bounds, `multipleOf` and the number values take both an integer and
  a fraction.
- **`default` was lost on a schema without a type** (FastAPI writes `{"$ref": …, "default": …}`).
- **`example: {}` on an object made a YAML document be rejected.** Through ext-yaml an empty map
  arrives as an empty array, and an object value did not accept it; the schema knows the position, so
  a map stays a map (the Camunda 8 document).
- **An empty `enum` made a document be rejected.** JSON Schema admits it: nothing matches such a
  list, and it is read as an equivalent `not: {}`.
- **A scope declared in no flow made a document be rejected.** Of a Security Requirement the
  specification asks only that the scheme's name be declared in `components.securitySchemes`; it does
  not require the scopes to be declared. Now such a scope is read as a `Securities\ScopeName`, and the
  message about an undeclared scheme became precise.
- **A node's path in the reader was not a JSON Pointer**: the template `/users` was not escaped, so
  the pointer `#/paths/~1users/get` never matched a node. The operations under `paths` were built
  twice, an `operationRef` to them did not resolve, and an operation referring to itself was rejected
  as "a cycle that only schemas may form".
- **A `type` of several types (3.1) made a document be rejected**, and `type: "null"` quietly lost
  the type. A union is read as an equivalent `anyOf` of the schemas of those types: the keywords that
  apply to one of them go into its branch.
- **`format` was lost on objects and arrays** (33 cases in Twilio: `uri-map`,
  `phone-number-capabilities`).
- **The `x-*` extensions were lost on reading.** There were 2670 of them in Stripe, 1353 in GitHub,
  442 in Asana and 226 in Twilio; those documents now survive the round trip without a loss.
- **`scheme: Bearer` was read as basic** and lost its `bearerFormat`: an HTTP scheme's name is
  case-insensitive.
- **An operation's `security: []` was lost**, and an open operation became a closed one.
- **A `{}` requirement was lost**, and optional authorisation became mandatory.
- Roles in a Security Requirement (3.1) and openIdConnect scopes were rejected on reading.
- A numeric enumeration printed `"type": "double"`.
- A nullable enumeration held no `null`, and by 3.0.3 null was inadmissible.
- The enumerations lost `readOnly`, `format`, `xml` and the other annotations on reading; an `enum`
  with a `null` or one of booleans was not read at all.
- A 3.1 document with `webhooks` alone got a superfluous `paths: {}`.
- An empty Path Item with `{variables}` in its template was rejected, although the specification
  allows it.
- `ReadmeTest` failed without ext-yaml instead of being skipped.
- **Names such as `7` and `-1` were lost or broke the parsing** (GitHub's `+1`/`-1` reactions).
- **ext-yaml spoiled the data:** `521621,621373` and `12:30` became numbers, `no`, `on` and `y`
  became booleans, in keys as well, and `012` was read as 10.
- **An Encoding without an `explode` was read as `explode: false`**, although for `form` the default
  is `true`.
- **An alias of a component** (`A: {$ref: B}`) merged with `B`, and the references wandered off to
  another name.
- The siblings of a `$ref` in 3.1 were lost.
- A `null` in `example`, `default` and `value` was lost.
- A `required` with names outside `properties` was lost.
- An `example` on a schema without a `type` was not read; an `example` of the wrong type made the
  whole document be rejected.
- A self-reference in `discriminator.mapping` did not build.
- A response component named `500` was written as `x500`.
- A nameless unregistered parameter gave `"name": 0`.

## 2.1.0 — not tagged, released as part of 2.0.0

### Added

- **Reading finished specifications** — `Reader::read()` and `Reader::readAll()`. The parsing returns
  the very objects the `$ref`s pointed at, so writing it back gives the original document byte for
  byte. Cross-file references and recursive schemas work.
- `Serialization\DecoderInterface`, `JsonDecoder`, `YamlDecoder` (over ext-yaml) and `Structure` for
  adapters of your own.
- `Components\Schemas\Abstract\DeferredSchema` — a deferred reference to a schema. Without it a
  recursive schema could neither be read nor built: an object cannot be passed to its own
  constructor.
- `Components\Links\Link\Parameter::expression()` — an arbitrary runtime expression, which the
  specification allows and the named constructors did not cover.

### Verified

- Six real specifications from the OAI repository (`petstore`, `petstore-expanded`, `uspto`,
  `callback-example`, `link-example`, `api-with-examples`) were read, written back and **checked by
  the Redocly 2.53 validator — all six are valid**. The contents match the originals, apart from the
  explicitly written default values, which the package normalises.
- The whole `composer check` was run with the real tools: php-cs-fixer 3.95.25, PHPStan 2.2.14 and
  PHPUnit 10.5.64 — **127 tests, 167 assertions, green**.
- The tools' versions are pinned by `composer.lock` locally: the library does not publish it, so it
  is not in the repository.

### Fixed

- `Boolean\Value` accepted an `int`: a boolean default either failed with a `TypeError` or quietly
  became `1`. `Integer\Value` and `Number\Value` did not accept `null`.
- The default `explode` contradicted the specification: on a header parameter it was `true` (the
  simple style requires `false`), and on a cookie `false` (the form style requires `true`).
- The composition was narrowed by type: `String\Schema::$anyOf` required `String\Schemas`, and `$not`
  an `EnumSchema|self`. The specification does not require the members of an `anyOf` to match the
  type of the schema itself.
- `Object\Schema` required `properties` and `Array\Schema` `items`; both are optional (`items` is
  required in 3.0 only, which is now what is checked).
- An operation's `tags` were printed as Tag objects, although the specification asks for a list of
  names.
- A Header Object printed the `in` field, which the specification forbids in it.
- `required: false` was always printed, although that is the default value.
- **`format` was a closed enum**, although the specification declares it an open value:
  `format: uriref` out of `uspto.yaml` could not be built. Any string is accepted now.
- **A schema without a `type` but with `properties` lost them.** The specification does not require a
  `type`; `Object\Schema` and `Array\Schema` gained `declareType: false`.
- **A nested list inside an example value was spoiled**: `OpenapiObject::toNative()` recursed into
  itself only, and a nested container went into the JSON as a raw object.
- **A media type's `schema` was required**, although the specification does not require it.
- `get_object_vars()` was replaced with `Structure::vars()`: PHP casts a numeric property name to an
  int, and the array keys stopped being strings.

## 2.0.0 draft — not tagged, released as part of 2.0.0

A major release. In `1.0.0` parts of the specification were serialised wrongly or lost, so the fixes
inevitably break compatibility.

### Fixed

- **`components.securitySchemes` were built invalidly.** Only `type` and `description` were printed;
  `flows` on oauth2, `name` and `in` on apiKey, `scheme` on http and `openIdConnectUrl` on
  openIdConnect were lost. The oauth2 type was written as `oath2`, and http basic as `base`.
- **`$ref` leaked into `enum` and `default`.** The examples were looked for among the scalars, and
  strings have no identity, so any value that happened to equal an example turned into a reference —
  in positions where a `$ref` is inadmissible in principle.
- **A document could take somebody else's `components`.** In a multi-file build the check of the
  returned value compared a `bool` with `null`, because of which any document declared after the
  first got a `$ref` to the previous file's section and lost its own.
- **Fields were quietly lost**: `deprecated` on schemas and parameters, `examples` on parameters,
  `server` on a Link; `externalDocs` was printed without `toObject()` and leaked
  `"description": null`.
- `info.contact` was printed as `contacts` — an invalid field name.
- `Openapi::findScope()` and the security scheme lookup compared objects by value rather than by
  identity, and picked the first matching scheme instead of the right one.
- A parameter's schema did not turn into a `$ref`, although in a media type it did.
- `prepareToSave()` without a path gave a key with a leading slash.
- `Discriminator` was abstract, with no subclasses and no serialisation: polymorphism through `oneOf`
  did not work at all.
- An `enum` schema with a scalar `default` determined the type as `object`.

### Added

- **OpenAPI 3.1** beside 3.0: `Version`, `webhooks`, `jsonSchemaDialect`, `info.summary`,
  `license.identifier`, `components.pathItems` and the `mutualTLS` scheme. The differences between
  the dialects (`nullable` versus an array type, the exclusive bounds) are applied automatically.
- **The whole JSON Schema 2020-12 vocabulary**: `const`, `if`/`then`/`else`, `prefixItems`,
  `contains`, `patternProperties`, `propertyNames`, `dependentRequired`, `dependentSchemas`,
  `unevaluated*`, `content*`, `$defs`, `$id`, `$anchor`, `$dynamicRef`, `$vocabulary`. Addressing is
  by objects everywhere: a schema inside `$defs` is referred to just as an ordinary component is, and
  `$dynamicRef` takes a schema with a `$dynamicAnchor` rather than a string.
- **YAML output** with no external dependencies, through the pluggable
  `Serialization\EncoderInterface`.
- `Builder::save()` and `Builder::encode()`.
- **A Reference Object** with a `summary` and a `description` of its own (3.1).
- **The checks of the specification's invariants**: a path template against the path parameters, an
  operation without responses, inverted bounds, `multipleOf <= 0`, a `discriminator` without a
  composition, mutually exclusive fields. The non-negative bounds are declared as `int<0, max>` and
  are caught by PHPStan before anything runs.
- A single `OpenapiExceptionInterface` for every exception of the package.

### Broken

Renamings:

| Was | Became |
|---|---|
| `Components\SecuritySchemes\BaseHttpSecurityScheme` | `BasicHttpSecurityScheme` (without `bearerFormat`) |
| `Info\Contacts`, `Info::$contacts` | `Info\Contact`, `Info::$contact` |
| `Openapi::finsSecurity()` | `Openapi::findSecurity()` |
| `Components\Schemas\Object\Discriminator` | `Components\Schemas\Abstract\Discriminator` |
| `Components\Links\Link\Variable`, `Variables` | `Servers\Variable`, `Servers\Variables` |

Changed signatures:

- `Builder::__construct()` requires the file names as the array's keys and rejects positional
  arguments. `Builder::save()` takes an `EncoderInterface` instead of `json_encode` flags;
  `Builder::DEFAULT_JSON_FLAGS` moved to `JsonEncoder::DEFAULT_FLAGS`.
- `prepareToSave('')` no longer adds a leading slash to the file names.
- `Components::$examples` is now a `Components\Examples` of `Example` objects rather than a map of
  bare values.
- `Content` and the parameters that have a schema: `$examples` was split into `$example` (one value)
  and `$examples` (a map of `Example`), and they are mutually exclusive.
- `Callbacks` and `Openapi::$webhooks` take `PathItems` rather than `Paths`: there the key is a name
  or a runtime expression rather than a path template.
- `Servers\Server` no longer takes `enum` and `default` — those are fields of a Server Variable.
  `Variable::$default` is now a `string`, as the specification requires.
- `Parameters\Path\SchemaParameter` no longer takes `allowEmptyValue` and `allowReserved`: by the
  specification those are for query only.
- `Server::toObject()` and `Servers::toArray()` no longer take a `Process`.
- `Openapi::findExample()` takes an `Example`.

### Other

- `composer.json`: `type` was corrected from `project` to `library`.
- PHPStan at its maximum level with every additional option, php-cs-fixer on `@PhpCsFixer:risky` +
  `@PHP83Migration`, CI on PHP 8.3 and 8.4.
- `ReadmeTest` executes every PHP example from README.

### Known limitations

- By the specification a `Security Requirement Object` refers to the schemes of its own document, so
  the scopes are not looked up in the neighbouring files.
- The invariants of the specification are checked rather than the meaning of the document.

## [1.0.0]

The first release.
