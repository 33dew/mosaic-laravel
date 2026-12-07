<?php

namespace Mosaic\Schema;

use Illuminate\Support\Str;
use Mosaic\Tenancy\Tenancy;

final class OpenApiGenerator
{
    public function __construct(
        private readonly Tenancy $tenancy,
    ) {}

    private const string REF = '#/components/schemas/';

    /** @var array<string, ResourceDefinition> */
    private array $resources = [];

    /**
     * @param  list<ResourceDefinition>  $definitions
     * @return array<string, mixed>
     */
    public function generate(array $definitions, string $serverUrl, ?string $tenant = null): array
    {
        $serverUrl = rtrim($serverUrl, '/');
        $parameter = $this->tenancy->enabled() ? $this->tenancy->routeParameter() : null;
        $server = $parameter === null ? ['url' => $serverUrl] : [
            'url' => $serverUrl.'/{'.$parameter.'}',
            'variables' => [$parameter => ['default' => $tenant ?? $parameter, 'description' => 'Route key of the current tenant.']],
        ];

        $this->resources = [];

        foreach ($definitions as $definition) {
            $this->resources[$definition->key] = $definition;
        }

        $paths = [];
        $schemas = self::baseSchemas();

        foreach ($definitions as $resource) {
            $name = self::schemaName($resource);
            $schemas[$name] = $this->recordSchema($resource);
            $schemas[$name.'Create'] = $this->inputSchema($resource->fields, 'creation');
            $schemas[$name.'Update'] = $this->inputSchema($resource->fields, 'update');

            foreach ($this->resourcePaths($resource) as $path => $operations) {
                $paths[$path] = $operations;
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => config('mosaic.openapi.title') ?? config()->string('app.name').' API',
                'version' => config()->string('mosaic.openapi.version'),
            ],
            'servers' => [$server],
            'security' => [['bearerAuth' => []], ['sessionCookie' => []]],
            'paths' => [
                '/mosaic/health' => [...($parameter === null ? [] : ['servers' => [['url' => $serverUrl]]]), 'get' => [
                    'operationId' => 'health',
                    'tags' => ['Mosaic'],
                    'summary' => 'Health check',
                    'security' => [],
                    'responses' => ['200' => self::jsonResponse('Service is up', self::envelope([
                        'type' => 'object',
                        'properties' => ['status' => ['const' => 'ok']],
                        'required' => ['status'],
                    ]))],
                ]],
                '/mosaic/schema' => ['get' => [
                    'operationId' => 'schema',
                    'tags' => ['Mosaic'],
                    'summary' => 'Resources, fields and abilities visible to the current user',
                    'responses' => [
                        '200' => self::jsonResponse('Mosaic schema', self::envelope(['type' => 'object'])),
                        '401' => self::ref('Unauthenticated', 'responses'),
                    ],
                ]],
                '/mosaic/search' => ['get' => [
                    'operationId' => 'search',
                    'tags' => ['Mosaic'],
                    'summary' => 'Search every globally searchable resource',
                    'parameters' => [['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => config()->integer('mosaic.search.max_length')]]],
                    'responses' => [
                        '200' => self::jsonResponse('Search results', self::envelope(['type' => 'array', 'items' => self::ref('SearchResult')])),
                        '400' => self::ref('QueryError', 'responses'),
                        '401' => self::ref('Unauthenticated', 'responses'),
                    ],
                ]],
                ...$paths,
            ],
            'components' => [
                'schemas' => $schemas,
                'responses' => self::baseResponses(),
                'securitySchemes' => [
                    'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Sanctum personal access token'],
                    'sessionCookie' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => Str::slug(config()->string('app.name'), '_').'_session', 'description' => 'Sanctum SPA session'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function resourcePaths(ResourceDefinition $resource): array
    {
        $key = $resource->key;
        $name = self::schemaName($resource);
        $plural = Str::studly($key);
        $tag = [$resource->label];
        $id = [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => self::keySchema($resource)]];
        $record = self::envelope(self::ref($name));
        $errors = fn (int ...$codes): array => $this->errorResponses(array_values($codes));
        $paths = [];

        $paths["/{$key}"] = [
            'get' => [
                'operationId' => "list{$plural}",
                'tags' => $tag,
                'summary' => "List {$resource->label}",
                'parameters' => $this->listParameters($resource),
                'responses' => ['200' => self::jsonResponse('Paginated list', self::listSchema(self::ref($name)))] + $errors(400, 401, 403),
            ],
            'post' => [
                'operationId' => "create{$name}",
                'tags' => $tag,
                'summary' => "Create a {$resource->singularLabel}",
                'parameters' => $this->recordParameters($resource),
                'requestBody' => $this->requestBody(self::ref($name.'Create'), $resource->fields),
                'responses' => ['201' => self::jsonResponse('Created record', $record)] + $errors(400, 401, 403, 422),
            ],
        ];

        $paths["/{$key}/export.csv"] = ['get' => [
            'operationId' => "export{$plural}",
            'tags' => $tag,
            'summary' => "Export {$resource->label} as CSV",
            'parameters' => array_values(array_filter($this->listParameters($resource), fn (array $parameter): bool => ! in_array($parameter['name'], ['page', 'abilities'], true))),
            'responses' => ['200' => ['description' => 'CSV file', 'content' => ['text/csv' => ['schema' => ['type' => 'string']]]]] + $errors(400, 401, 403),
        ]];

        foreach ($resource->metrics as $metric) {
            $paths["/{$key}/metrics/{$metric->key}"] = ['get' => [
                'operationId' => 'metric'.$plural.Str::studly($metric->key),
                'tags' => $tag,
                'summary' => $metric->name,
                'parameters' => $metric->ranges === [] ? [] : [
                    ['name' => 'range', 'in' => 'query', 'description' => 'Number of days. Defaults to '.$metric->defaultRange.'.', 'schema' => ['type' => 'integer', 'enum' => $metric->ranges]],
                ],
                'responses' => ['200' => self::jsonResponse('Metric result', self::envelope(self::ref('Metric'.Str::studly($metric->type))))] + $errors(400, 401, 403, 404),
            ]];
        }

        foreach ($resource->actions as $action) {
            if ($action->bulk) {
                $paths["/{$key}/actions/{$action->key}"] = ['post' => $this->actionOperation($resource, $action, bulk: true)];
            }
        }

        $paths["/{$key}/{id}"] = [
            'parameters' => $id,
            'get' => [
                'operationId' => "get{$name}",
                'tags' => $tag,
                'summary' => "Show a {$resource->singularLabel}",
                'parameters' => $this->recordParameters($resource),
                'responses' => ['200' => self::jsonResponse('Record', $record)] + $errors(400, 401, 403, 404),
            ],
            'patch' => [
                'operationId' => "update{$name}",
                'tags' => $tag,
                'summary' => "Update a {$resource->singularLabel}",
                'parameters' => $this->recordParameters($resource),
                'requestBody' => $this->requestBody(self::ref($name.'Update'), $resource->fields),
                'responses' => ['200' => self::jsonResponse('Updated record', $record)] + $errors(400, 401, 403, 404, 422),
            ],
            'delete' => [
                'operationId' => "delete{$name}",
                'tags' => $tag,
                'summary' => "Delete a {$resource->singularLabel}",
                'responses' => ['204' => ['description' => 'Deleted']] + $errors(401, 403, 404),
            ],
        ];

        if ($resource->softDeletes) {
            $paths["/{$key}/{id}/restore"] = ['parameters' => $id, 'post' => [
                'operationId' => "restore{$name}",
                'tags' => $tag,
                'summary' => "Restore a trashed {$resource->singularLabel}",
                'responses' => ['200' => self::jsonResponse('Restored record', $record)] + $errors(401, 403, 404),
            ]];
            $paths["/{$key}/{id}/force"] = ['parameters' => $id, 'delete' => [
                'operationId' => "forceDelete{$name}",
                'tags' => $tag,
                'summary' => "Permanently delete a {$resource->singularLabel}",
                'responses' => ['204' => ['description' => 'Deleted permanently']] + $errors(401, 403, 404),
            ]];
        }

        foreach ($resource->actions as $action) {
            if ($action->single) {
                $paths["/{$key}/{id}/actions/{$action->key}"] = ['parameters' => $id, 'post' => $this->actionOperation($resource, $action, bulk: false)];
            }
        }

        foreach ($resource->fields as $field) {
            if ($field->isToMany() && $field->resource !== null && isset($this->resources[$field->resource])) {
                $paths["/{$key}/{id}/{$field->attribute}"] = ['parameters' => $id, ...$this->relationOperations($resource, $field, $this->resources[$field->resource])];
            }
        }

        return $paths;
    }

    /**
     * @return array<string, mixed>
     */
    private function relationOperations(ResourceDefinition $parent, FieldDefinition $field, ResourceDefinition $related): array
    {
        $suffix = self::schemaName($parent).Str::studly($field->attribute);
        $tag = [$parent->label];
        $item = self::ref(self::schemaName($related));

        if ($field->pivotFields !== []) {
            $item = ['allOf' => [$item, [
                'type' => 'object',
                'properties' => ['pivot' => $this->objectSchema($field->pivotFields, 'output')],
                'required' => ['pivot'],
            ]]];
        }

        $operations = ['get' => [
            'operationId' => "list{$suffix}",
            'tags' => $tag,
            'summary' => "List {$field->label} of a {$parent->singularLabel}",
            'parameters' => $this->listParameters($related),
            'responses' => ['200' => self::jsonResponse('Paginated list', self::listSchema($item))] + $this->errorResponses([400, 401, 403, 404]),
        ]];

        if ($field->type !== 'belongsToMany') {
            return $operations;
        }

        $ids = ['type' => 'array', 'items' => self::keySchema($related), 'maxItems' => config()->integer('mosaic.relations.max_ids')];
        $changes = self::jsonResponse('Changed pivot rows', self::envelope(self::ref('PivotChanges')));
        $errors = $this->errorResponses([401, 403, 404, 422]);
        $withPivot = fn (array $ids): array => ['type' => 'object', 'properties' => array_filter([
            'ids' => $ids,
            'pivot' => $field->pivotFields === [] ? null : $this->inputSchema($field->pivotFields, 'creation'),
        ]), 'required' => ['ids']];

        return [
            ...$operations,
            'post' => ['operationId' => "attach{$suffix}", 'tags' => $tag, 'summary' => "Attach {$field->label}", 'requestBody' => self::jsonBody($withPivot([...$ids, 'minItems' => 1])), 'responses' => ['200' => $changes] + $errors],
            'delete' => ['operationId' => "detach{$suffix}", 'tags' => $tag, 'summary' => "Detach {$field->label}", 'requestBody' => self::jsonBody(['type' => 'object', 'properties' => ['ids' => [...$ids, 'minItems' => 1]], 'required' => ['ids']]), 'responses' => ['200' => $changes] + $errors],
            'put' => ['operationId' => "sync{$suffix}", 'tags' => $tag, 'summary' => "Sync {$field->label}", 'requestBody' => self::jsonBody($withPivot($ids)), 'responses' => ['200' => $changes] + $errors],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function actionOperation(ResourceDefinition $resource, ActionDefinition $action, bool $bulk): array
    {
        $properties = ['fields' => $this->inputSchema($action->fields, 'creation')];
        $required = $action->fields !== [] && in_array(true, array_map(fn (FieldDefinition $field): bool => $field->required, $action->fields), true) ? ['fields'] : [];

        if ($bulk) {
            $properties = ['ids' => ['type' => 'array', 'items' => self::keySchema($resource), 'minItems' => 1, 'maxItems' => config()->integer('mosaic.actions.max_records')], ...$properties];
            $required = ['ids', ...$required];
        }

        return array_filter([
            'operationId' => 'run'.self::schemaName($resource).Str::studly($action->key).($bulk ? 'Bulk' : ''),
            'tags' => [$resource->label],
            'summary' => $action->name,
            'description' => $action->confirmation,
            'requestBody' => self::jsonBody(array_filter(['type' => 'object', 'properties' => $properties, 'required' => $required]), required: $required !== []),
            'responses' => ['200' => self::jsonResponse('Action result', self::envelope(self::ref('ActionResult')))] + $this->errorResponses([401, 403, 404, 422]),
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listParameters(ResourceDefinition $resource): array
    {
        $visible = array_values(array_filter($resource->fields, fn (FieldDefinition $field): bool => ! $field->isToMany()));
        $filters = [];

        foreach ($resource->fields as $field) {
            if ($field->filters === []) {
                continue;
            }

            $filters[$field->attribute] = ['oneOf' => [
                ['type' => 'string'],
                ['type' => 'object', 'properties' => array_fill_keys($field->filters, ['type' => 'string']), 'additionalProperties' => false],
            ]];
        }

        if ($resource->softDeletes) {
            $filters['trashed'] = ['enum' => ['with', 'only', 'without']];
        }

        $sortable = array_map(fn (FieldDefinition $field): string => $field->attribute, array_values(array_filter($visible, fn (FieldDefinition $field): bool => $field->sortable)));
        $maxSize = config()->integer('mosaic.pagination.max_size');

        $parameters = [
            ['name' => 'filter', 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'description' => 'filter[field]=value or filter[field][operator]=value', 'schema' => ['type' => 'object', 'properties' => (object) $filters, 'additionalProperties' => false]],
            ['name' => 'sort', 'in' => 'query', 'description' => 'Comma separated fields, prefix with - for descending. Allowed: '.($sortable === [] ? 'none' : implode(', ', $sortable)).'.', 'schema' => ['type' => 'string']],
            ...$this->recordParameters($resource),
            ['name' => 'page', 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'description' => 'page[size] and page[number], or page[cursor] for cursor pagination', 'schema' => [
                'type' => 'object',
                'properties' => [
                    'size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => $maxSize],
                    'number' => ['type' => 'integer', 'minimum' => 1],
                    'cursor' => ['type' => 'string'],
                ],
                'additionalProperties' => false,
            ]],
        ];

        if ($resource->searchable) {
            $parameters[] = ['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => config()->integer('mosaic.search.max_length')]];
        }

        return $parameters;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recordParameters(ResourceDefinition $resource): array
    {
        $includes = array_map(fn (FieldDefinition $field): string => $field->attribute, array_values(array_filter($resource->fields, fn (FieldDefinition $field): bool => $field->type === 'belongsTo')));

        $parameters = [
            ['name' => 'fields', 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'description' => 'fields[resource]=a,b selects fields of the resource and of included relations', 'schema' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]],
            ['name' => 'abilities', 'in' => 'query', 'description' => 'Adds _abilities with what the current user may do to each record', 'schema' => ['type' => 'string', 'enum' => ['1', 'true', '0', 'false']]],
        ];

        if ($includes !== []) {
            array_unshift($parameters, ['name' => 'include', 'in' => 'query', 'description' => 'Comma separated relations. Allowed: '.implode(', ', $includes).'.', 'schema' => ['type' => 'string']]);
        }

        return $parameters;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<FieldDefinition>  $fields
     * @return array<string, mixed>
     */
    private function requestBody(array $schema, array $fields): array
    {
        $content = ['application/json' => ['schema' => $schema]];

        if (array_filter($fields, fn (FieldDefinition $field): bool => in_array($field->type, ['file', 'image'], true)) !== []) {
            $content['multipart/form-data'] = ['schema' => $schema];
        }

        return ['required' => true, 'content' => $content];
    }

    /**
     * @return array<string, mixed>
     */
    private function recordSchema(ResourceDefinition $resource): array
    {
        $fields = array_values(array_filter(
            $resource->fields,
            fn (FieldDefinition $field): bool => ! $field->isToMany() && ($field->isShownOn('index') || $field->isShownOn('detail') || $field->type === 'id'),
        ));

        return [
            'type' => 'object',
            'properties' => (object) array_merge(
                ['id' => self::keySchema($resource)],
                ...[
                    ...array_map(fn (FieldDefinition $field): array => [$field->attribute => $this->valueSchema($field, 'output', $resource)], $fields),
                    ['_abilities' => ['$ref' => '#/components/schemas/RecordAbilities']],
                ],
            ),
            'required' => array_values(array_unique(['id', ...array_map(
                fn (FieldDefinition $field): string => $field->attribute,
                array_values(array_filter($fields, fn (FieldDefinition $field): bool => ! $field->conditional && $field->isShownOn('index') && $field->isShownOn('detail'))),
            )])),
        ];
    }

    /**
     * @param  list<FieldDefinition>  $fields
     * @param  'creation'|'update'  $context
     * @return array<string, mixed>
     */
    private function inputSchema(array $fields, string $context): array
    {
        $writable = array_values(array_filter(
            $fields,
            fn (FieldDefinition $field): bool => ! $field->readonly && ! $field->isToMany() && $field->isShownOn($context),
        ));
        $required = $context === 'creation'
            ? array_map(fn (FieldDefinition $field): string => $field->attribute, array_values(array_filter($writable, fn (FieldDefinition $field): bool => $field->required && ! $field->hasDefault)))
            : [];

        return array_filter([
            'type' => 'object',
            'properties' => (object) array_merge([], ...array_map(fn (FieldDefinition $field): array => [$field->attribute => $this->valueSchema($field, $context)], $writable)),
            'required' => $required,
        ], fn (mixed $value): bool => $value !== []);
    }

    /**
     * @param  list<FieldDefinition>  $fields
     * @return array<string, mixed>
     */
    private function objectSchema(array $fields, string $mode): array
    {
        return [
            'type' => 'object',
            'properties' => (object) array_merge([], ...array_map(fn (FieldDefinition $field): array => [$field->attribute => $this->valueSchema($field, $mode)], $fields)),
            'required' => array_map(fn (FieldDefinition $field): string => $field->attribute, $fields),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function valueSchema(FieldDefinition $field, string $mode, ?ResourceDefinition $owner = null): array
    {
        $output = $mode === 'output';
        $rules = $mode === 'update' ? $field->updateRules : $field->creationRules;
        $related = $field->resource === null ? null : ($this->resources[$field->resource] ?? null);

        $schema = match ($field->type) {
            'id' => $owner === null ? ['type' => ['integer', 'string']] : self::keySchema($owner),
            'integer' => self::constraints(['type' => 'integer'], $rules, numeric: true),
            'number' => self::constraints(['type' => 'number'], $rules, numeric: true),
            'money' => self::constraints(['type' => 'integer', 'description' => self::moneyDescription($field)], $rules, numeric: true),
            'boolean' => ['type' => 'boolean'],
            'date' => ['type' => 'string', 'format' => 'date'],
            'datetime' => ['type' => 'string', 'format' => 'date-time'],
            'email' => self::constraints(['type' => 'string', 'format' => 'email'], $rules),
            'password' => self::constraints(['type' => 'string', 'format' => 'password'], $rules),
            'enum' => ['enum' => array_map(fn (array $option): int|string => $option['value'], $field->options)],
            'belongsTo' => $related === null
                ? ['type' => ['integer', 'string']]
                : ($output ? ['oneOf' => [self::keySchema($related), self::ref(self::schemaName($related))]] : self::keySchema($related)),
            'morphTo' => $output ? self::ref('MorphReference') : [
                'type' => 'object',
                'properties' => ['type' => ['enum' => $field->morphTypes], 'id' => ['type' => ['integer', 'string']]],
                'required' => ['type', 'id'],
            ],
            'file', 'image' => $output ? self::ref('FileValue') : ['type' => 'string', 'format' => 'binary'],
            'text', 'textarea', 'markdown' => self::constraints(['type' => 'string'], $rules),
            default => [],
        };

        $schema = ['title' => $field->label, ...$schema];

        return $field->nullable || ($output && $field->type === 'morphTo') ? self::nullable($schema) : $schema;
    }

    private static function moneyDescription(FieldDefinition $field): string
    {
        $currency = is_string($field->meta['currency'] ?? null) ? $field->meta['currency'] : 'USD';
        $decimals = is_int($field->meta['decimals'] ?? null) ? $field->meta['decimals'] : 2;

        return "Amount in minor units of {$currency} ({$decimals} decimal places).";
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $rules
     * @return array<string, mixed>
     */
    private static function constraints(array $schema, array $rules, bool $numeric = false): array
    {
        foreach ($rules as $rule) {
            [$name, $argument] = array_pad(explode(':', $rule, 2), 2, null);

            if ($argument === null || ! is_numeric($argument)) {
                continue;
            }

            $value = $argument + 0;

            match ($name) {
                'min' => $schema[$numeric ? 'minimum' : 'minLength'] = $value,
                'max' => $schema[$numeric ? 'maximum' : 'maxLength'] = $value,
                'size' => $numeric ? $schema['const'] = $value : $schema = [...$schema, 'minLength' => $value, 'maxLength' => $value],
                default => null,
            };
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function nullable(array $schema): array
    {
        if (isset($schema['enum']) && is_array($schema['enum'])) {
            return [...$schema, 'enum' => [...$schema['enum'], null]];
        }

        if (isset($schema['type']) && (is_string($schema['type']) || is_array($schema['type']))) {
            return [...$schema, 'type' => [...(array) $schema['type'], 'null']];
        }

        $title = $schema['title'] ?? null;
        unset($schema['title']);

        return array_filter(['title' => $title, 'oneOf' => [...(isset($schema['oneOf']) && is_array($schema['oneOf']) ? $schema['oneOf'] : [$schema]), ['type' => 'null']]]);
    }

    /**
     * @param  list<int>  $codes
     * @return array<int, mixed>
     */
    private function errorResponses(array $codes): array
    {
        $names = [400 => 'QueryError', 401 => 'Unauthenticated', 403 => 'Forbidden', 404 => 'NotFound', 422 => 'ValidationError'];
        $responses = [];

        foreach ($codes as $code) {
            $responses[(string) $code] = self::ref($names[$code], 'responses');
        }

        return $responses;
    }

    /**
     * @return array<string, mixed>
     */
    private static function keySchema(ResourceDefinition $resource): array
    {
        return ['type' => $resource->keyType];
    }

    private static function schemaName(ResourceDefinition $resource): string
    {
        return $resource->typeName;
    }

    /**
     * @return array{'$ref': string}
     */
    private static function ref(string $name, string $section = 'schemas'): array
    {
        return ['$ref' => $section === 'schemas' ? self::REF.$name : "#/components/{$section}/{$name}"];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function envelope(array $data): array
    {
        return ['type' => 'object', 'properties' => ['data' => $data], 'required' => ['data']];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private static function listSchema(array $item): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'data' => ['type' => 'array', 'items' => $item],
                'meta' => ['oneOf' => [self::ref('PageMeta'), self::ref('CursorMeta')]],
                'links' => ['oneOf' => [self::ref('PageLinks'), self::ref('CursorLinks')]],
            ],
            'required' => ['data', 'meta', 'links'],
        ];
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function jsonResponse(string $description, array $schema): array
    {
        return ['description' => $description, 'content' => ['application/json' => ['schema' => $schema]]];
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function jsonBody(array $schema, bool $required = true): array
    {
        return ['required' => $required, 'content' => ['application/json' => ['schema' => $schema]]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function baseSchemas(): array
    {
        $nullableString = ['type' => ['string', 'null']];
        $nullableInteger = ['type' => ['integer', 'null']];
        $messages = ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]];
        $keys = ['type' => 'array', 'items' => ['type' => ['integer', 'string']]];

        return [
            'PageMeta' => [
                'type' => 'object',
                'properties' => [
                    'current_page' => ['type' => 'integer'],
                    'per_page' => ['type' => 'integer'],
                    'total' => ['type' => 'integer'],
                    'last_page' => ['type' => 'integer'],
                    'from' => $nullableInteger,
                    'to' => $nullableInteger,
                ],
                'required' => ['current_page', 'per_page', 'total', 'last_page', 'from', 'to'],
                'additionalProperties' => false,
            ],
            'CursorMeta' => [
                'type' => 'object',
                'properties' => ['per_page' => ['type' => 'integer'], 'next_cursor' => $nullableString, 'prev_cursor' => $nullableString],
                'required' => ['per_page', 'next_cursor', 'prev_cursor'],
                'additionalProperties' => false,
            ],
            'PageLinks' => [
                'type' => 'object',
                'properties' => ['first' => ['type' => 'string'], 'prev' => $nullableString, 'next' => $nullableString, 'last' => ['type' => 'string']],
                'required' => ['first', 'prev', 'next', 'last'],
                'additionalProperties' => false,
            ],
            'CursorLinks' => [
                'type' => 'object',
                'properties' => ['prev' => $nullableString, 'next' => $nullableString],
                'required' => ['prev', 'next'],
                'additionalProperties' => false,
            ],
            'MorphReference' => [
                'type' => 'object',
                'properties' => ['type' => $nullableString, 'id' => ['type' => ['integer', 'string']]],
                'required' => ['type', 'id'],
            ],
            'FileValue' => [
                'type' => 'object',
                'properties' => ['path' => ['type' => 'string'], 'url' => ['type' => 'string']],
                'required' => ['path', 'url'],
            ],
            'ActionResult' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['enum' => ['message', 'danger', 'redirect', 'download']],
                    'message' => ['type' => 'string'],
                    'url' => ['type' => 'string'],
                    'filename' => ['type' => 'string'],
                ],
                'required' => ['type'],
            ],
            'SearchResult' => [
                'type' => 'object',
                'properties' => ['resource' => ['type' => 'string'], 'id' => ['type' => ['integer', 'string']], 'title' => ['type' => 'string']],
                'required' => ['resource', 'id', 'title'],
                'additionalProperties' => false,
            ],
            'MetricValue' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['const' => 'value'],
                    'range' => ['type' => ['integer', 'null']],
                    'value' => ['type' => 'number'],
                    'previous' => ['type' => ['number', 'null']],
                ],
                'required' => ['type', 'range', 'value', 'previous'],
                'additionalProperties' => false,
            ],
            'MetricTrend' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['const' => 'trend'],
                    'range' => ['type' => 'integer'],
                    'value' => ['type' => 'number'],
                    'series' => ['type' => 'array', 'items' => [
                        'type' => 'object',
                        'properties' => ['date' => ['type' => 'string', 'format' => 'date'], 'value' => ['type' => 'number']],
                        'required' => ['date', 'value'],
                        'additionalProperties' => false,
                    ]],
                ],
                'required' => ['type', 'range', 'value', 'series'],
                'additionalProperties' => false,
            ],
            'MetricPartition' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['const' => 'partition'],
                    'range' => ['type' => ['integer', 'null']],
                    'items' => ['type' => 'array', 'items' => [
                        'type' => 'object',
                        'properties' => ['key' => ['type' => ['integer', 'string', 'null']], 'label' => ['type' => 'string'], 'value' => ['type' => 'number']],
                        'required' => ['key', 'label', 'value'],
                        'additionalProperties' => false,
                    ]],
                ],
                'required' => ['type', 'range', 'items'],
                'additionalProperties' => false,
            ],
            'RecordAbilities' => [
                'type' => 'object',
                'description' => 'What the current user may do with the record, returned with abilities=1',
                'properties' => array_fill_keys(['view', 'update', 'delete', 'restore', 'force_delete'], ['type' => 'boolean']),
                'required' => ['view', 'update', 'delete', 'restore', 'force_delete'],
                'additionalProperties' => false,
            ],
            'PivotChanges' => [
                'type' => 'object',
                'properties' => ['attached' => $keys, 'detached' => $keys, 'updated' => $keys],
                'required' => ['attached', 'detached', 'updated'],
            ],
            'Message' => [
                'type' => 'object',
                'properties' => ['message' => ['type' => 'string']],
                'required' => ['message'],
            ],
            'ErrorBag' => [
                'type' => 'object',
                'properties' => ['message' => ['type' => 'string'], 'errors' => $messages],
                'required' => ['message', 'errors'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function baseResponses(): array
    {
        return [
            'QueryError' => self::jsonResponse('Invalid query parameters', self::ref('ErrorBag')),
            'Unauthenticated' => self::jsonResponse('Unauthenticated', self::ref('Message')),
            'Forbidden' => self::jsonResponse('Forbidden by a policy', self::ref('Message')),
            'NotFound' => self::jsonResponse('Record not found', self::ref('Message')),
            'ValidationError' => self::jsonResponse('Validation failed', self::ref('ErrorBag')),
        ];
    }
}
