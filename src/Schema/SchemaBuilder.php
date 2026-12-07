<?php

namespace Mosaic\Schema;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Mosaic\Actions\Action;
use Mosaic\Authorization\Authorizer;
use Mosaic\Context;
use Mosaic\Fields\BelongsTo;
use Mosaic\Fields\BelongsToMany;
use Mosaic\Fields\Enum;
use Mosaic\Fields\Field;
use Mosaic\Fields\MorphTo;
use Mosaic\Fields\ToManyField;
use Mosaic\Metrics\Metric;
use Mosaic\Query\FilterOperator;
use Mosaic\Resource;
use Mosaic\ResourceRegistry;

final class SchemaBuilder
{
    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly Authorizer $authorizer,
    ) {}

    /**
     * @return list<ResourceDefinition>
     */
    public function forRequest(Request $request): array
    {
        $definitions = [];

        foreach (array_keys($this->registry->all()) as $key) {
            $resource = $this->registry->resolve($key);

            if ($resource === null || ! $this->authorizer->allows($request, 'viewAny', $resource::$model)) {
                continue;
            }

            $definitions[] = $this->resource($resource, $request, [
                'view_any' => true,
                'create' => $this->authorizer->allows($request, 'create', $resource::$model),
                'export' => $this->authorizer->allowsWithFallback($request, 'export', 'viewAny', $resource::$model),
            ]);
        }

        return $definitions;
    }

    /**
     * @return list<ResourceDefinition>
     */
    public function definition(): array
    {
        $definitions = [];

        foreach (array_keys($this->registry->all()) as $key) {
            $resource = $this->registry->resolve($key);

            if ($resource !== null) {
                $definitions[] = $this->resource($resource, null, null);
            }
        }

        return $definitions;
    }

    /**
     * @param  list<ResourceDefinition>  $definitions
     * @return array{resources: list<array<string, mixed>>}
     */
    public static function toArray(array $definitions): array
    {
        return ['resources' => array_map(fn (ResourceDefinition $definition): array => $definition->toArray(), $definitions)];
    }

    /**
     * @param  array{view_any: bool, create: bool, export: bool}|null  $abilities
     */
    private function resource(Resource $resource, ?Request $request, ?array $abilities): ResourceDefinition
    {
        $model = $resource->newModel();
        $fields = array_values(array_filter(
            $resource->resolvedFields(),
            fn (Field $field): bool => $request === null || $field->isVisible($request),
        ));
        $actions = array_values(array_filter(
            $resource->actions(),
            fn (Action $action): bool => $request === null || $action->isVisible($request),
        ));
        $metrics = array_values(array_filter(
            $resource->resolvedMetrics(),
            fn (Metric $metric): bool => $request === null || $metric->isVisible($request),
        ));
        $searchable = array_filter($fields, fn (Field $field): bool => $field->isSearchable()) !== [];

        return new ResourceDefinition(
            key: $resource::uriKey(),
            typeName: Str::studly(Str::singular($resource::uriKey())),
            label: self::translate($resource::label()),
            singularLabel: self::translate($resource::singularLabel()),
            title: $resource::$title,
            keyType: $model->getKeyType() === 'int' ? 'integer' : 'string',
            defaultSort: $resource::$defaultSort,
            perPage: $resource::pageSize(),
            softDeletes: $resource::softDeletes(),
            searchable: $searchable,
            fields: array_map(fn (Field $field): FieldDefinition => $this->field($field, $model, $request), $fields),
            actions: array_map(fn (Action $action): ActionDefinition => $this->action($action, $model, $request), $actions),
            metrics: array_map(fn (Metric $metric): MetricDefinition => new MetricDefinition(
                key: $metric->key,
                name: self::translate($metric->name),
                type: $metric->type(),
                ranges: $metric->availableRanges(),
                defaultRange: $metric->defaultRange(),
                format: $metric->display()['format'],
                prefix: $metric->display()['prefix'],
                suffix: $metric->display()['suffix'],
                dashboard: $metric->isOnDashboard(),
                conditional: $metric->hasVisibilityCallback(),
            ), $metrics),
            globallySearchable: $searchable && $resource::$globallySearchable,
            abilities: $abilities,
        );
    }

    private function field(Field $field, Model $model, ?Request $request): FieldDefinition
    {
        $creation = RuleDescriber::describe($field->rulesForCreation($model));
        $default = $field->hasDefault() ? $field->resolveDefault($request ?? new Request) : null;
        $default = $default instanceof BackedEnum ? $default->value : $default;

        return new FieldDefinition(
            attribute: $field->attribute,
            type: $field->type(),
            label: self::translate($field->label()),
            required: in_array('required', $creation, true),
            nullable: $field->isNullable(),
            readonly: $request === null ? ! $field->hasDynamicReadonly() && $field->isReadonly(new Request) : $field->isReadonly($request),
            conditional: $field->hasVisibilityCallback(),
            sortable: $field->isSortable(),
            searchable: $field->isSearchable(),
            filters: $field->isFilterable() ? array_map(fn (FilterOperator $operator): string => $operator->value, $field->filterOperators()) : [],
            visibility: array_combine(
                array_map(fn (Context $context): string => $context->value, Context::cases()),
                array_map(fn (Context $context): bool => $field->isShownOn($context), Context::cases()),
            ),
            creationRules: $creation,
            updateRules: RuleDescriber::describe($field->rulesForUpdate($model)),
            hasDefault: $field->hasDefault() && ($default === null || is_scalar($default)),
            default: is_scalar($default) ? $default : null,
            resource: $field instanceof BelongsTo || $field instanceof ToManyField ? $field->relatedResource()::uriKey() : null,
            options: $field instanceof Enum ? $field->labeledOptions() : [],
            morphTypes: $field instanceof MorphTo ? array_keys($field->resourceTypes()) : [],
            pivotFields: $field instanceof BelongsToMany
                ? array_map(fn (Field $pivotField): FieldDefinition => $this->field($pivotField, $model, $request), $field->resolvedPivotFields())
                : [],
            meta: $field->schemaMeta(),
        );
    }

    private function action(Action $action, Model $model, ?Request $request): ActionDefinition
    {
        return new ActionDefinition(
            key: $action->uriKey(),
            name: self::translate($action->name()),
            bulk: $action->isBulk(),
            single: $action->isSingle(),
            confirmation: $action->confirmation() === null ? null : self::translate($action->confirmation()),
            conditional: $action->hasVisibilityCallback(),
            fields: array_map(
                fn (Field $field): FieldDefinition => $this->field($field, $model, $request),
                array_values(array_filter($action->fields(), fn (Field $field): bool => $request === null || $field->isVisible($request))),
            ),
        );
    }

    private static function translate(string $text): string
    {
        $translated = __($text);

        return is_string($translated) ? $translated : $text;
    }
}
