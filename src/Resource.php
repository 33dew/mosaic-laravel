<?php

namespace Mosaic;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Mosaic\Actions\Action;
use Mosaic\Fields\Field;
use Mosaic\Metrics\Metric;
use Mosaic\Tenancy\Tenancy;

abstract class Resource
{
    /** @var class-string<Model> */
    public static string $model;

    public static string $title = 'id';

    public static ?string $defaultSort = null;

    public static ?int $perPage = null;

    public static bool $globallySearchable = true;

    public static bool $tenantScoped = true;

    /** @var list<Field>|null */
    private ?array $resolvedFields = null;

    /**
     * @return list<Field>
     */
    abstract public function fields(): array;

    /**
     * @return list<Action<covariant Model>>
     */
    public function actions(): array
    {
        return [];
    }

    /**
     * @return list<Metric>
     */
    public function metrics(): array
    {
        return [];
    }

    /** @var list<Metric>|null */
    private ?array $resolvedMetrics = null;

    /**
     * @return list<Metric>
     */
    final public function resolvedMetrics(): array
    {
        return $this->resolvedMetrics ??= $this->metrics();
    }

    public function findMetric(Request $request, string $key): ?Metric
    {
        foreach ($this->resolvedMetrics() as $metric) {
            if ($metric->key === $key && $metric->isVisible($request)) {
                return $metric;
            }
        }

        return null;
    }

    /**
     * @return Action<covariant Model>|null
     */
    public function findAction(Request $request, string $uriKey): ?Action
    {
        foreach ($this->actions() as $action) {
            if ($action->uriKey() === $uriKey && $action->isVisible($request)) {
                return $action;
            }
        }

        return null;
    }

    public static function pageSize(): int
    {
        return min(static::$perPage ?? config()->integer('mosaic.pagination.default_size'), config()->integer('mosaic.pagination.max_size'));
    }

    public static function softDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive(static::$model), true);
    }

    /**
     * @return list<Field>
     */
    final public function resolvedFields(): array
    {
        return $this->resolvedFields ??= $this->fields();
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function query(Builder $query, Request $request): Builder
    {
        return $query;
    }

    public static function uriKey(): string
    {
        return Str::of(class_basename(static::class))
            ->beforeLast('Resource')
            ->kebab()
            ->plural()
            ->toString();
    }

    public static function label(): string
    {
        return Str::of(static::uriKey())->replace('-', ' ')->title()->toString();
    }

    public static function singularLabel(): string
    {
        return Str::singular(static::label());
    }

    public function newModel(): Model
    {
        return new (static::$model);
    }

    public function newModelFor(Request $request): Model
    {
        $model = $this->newModel();
        $tenant = $this->tenant($request);

        if ($tenant !== null) {
            $this->assignTenant($model, $tenant);
        }

        return $model;
    }

    /**
     * @return Builder<Model>
     */
    public function newQuery(Request $request): Builder
    {
        return $this->applyScopes($this->newModel()->newQuery(), $request);
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    final public function applyScopes(Builder $query, Request $request): Builder
    {
        $this->query($query, $request);
        $tenant = $this->tenant($request);

        if ($tenant !== null) {
            $this->scopeTenant($query, $tenant);
        }

        return $query;
    }

    public function tenantColumn(): string
    {
        return app(Tenancy::class)->column();
    }

    /**
     * @param  Builder<Model>  $query
     */
    public function scopeTenant(Builder $query, Model $tenant): void
    {
        $query->where($query->qualifyColumn($this->tenantColumn()), $tenant->getKey());
    }

    public function assignTenant(Model $model, Model $tenant): void
    {
        $model->setAttribute($this->tenantColumn(), $tenant->getKey());
    }

    private function tenant(Request $request): ?Model
    {
        return static::$tenantScoped ? app(Tenancy::class)->current($request) : null;
    }

    /**
     * @return list<Field>
     */
    public function fieldsFor(Request $request, Context $context, ?Model $model = null): array
    {
        return array_values(array_filter(
            $this->resolvedFields(),
            fn (Field $field): bool => $field->isShownOn($context) && $field->isVisible($request, $model),
        ));
    }

    /**
     * @return list<Field>
     */
    public function writableFieldsFor(Request $request, Context $context, Model $model): array
    {
        return array_values(array_filter(
            $this->fieldsFor($request, $context, $model),
            fn (Field $field): bool => ! $field->isReadonly($request, $model),
        ));
    }

    public function visibleField(Request $request, string $attribute): ?Field
    {
        foreach ($this->resolvedFields() as $field) {
            if ($field->attribute === $attribute && $field->isVisible($request)) {
                return $field;
            }
        }

        return null;
    }
}
