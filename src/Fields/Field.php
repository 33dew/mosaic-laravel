<?php

namespace Mosaic\Fields;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Mosaic\Context;
use Mosaic\Exceptions\InvalidFilterValue;
use Mosaic\Query\FilterOperator;
use Mosaic\Query\Like;

abstract class Field
{
    protected string $label;

    protected bool $required = false;

    protected bool $nullable = false;

    protected bool $unique = false;

    /** @var list<string|object> */
    protected array $rules = [];

    /** @var list<string|object> */
    protected array $creationRules = [];

    /** @var list<string|object> */
    protected array $updateRules = [];

    protected bool $sortable = false;

    protected bool $searchable = false;

    protected bool $filterable = false;

    /** @var array<value-of<Context>, bool> */
    protected array $shownOn = ['index' => true, 'detail' => true, 'creation' => true, 'update' => true];

    /** @var bool|Closure(Request, Model|null): bool */
    protected bool|Closure $readonly = false;

    /** @var (Closure(Request, Model|null): bool)|null */
    protected ?Closure $seeCallback = null;

    protected bool $hasDefault = false;

    protected mixed $default = null;

    private readonly bool $customLabel;

    public function __construct(public readonly string $attribute, ?string $label = null)
    {
        $this->customLabel = $label !== null;
        $this->label = $label ?? Str::of($attribute)->snake()->replace('_', ' ')->ucfirst()->toString();
    }

    abstract public function type(): string;

    public function label(): string
    {
        return $this->label;
    }

    public function validationAttribute(): ?string
    {
        return $this->customLabel ? $this->label : null;
    }

    public function required(bool $required = true): static
    {
        $this->required = $required;

        return $this;
    }

    public function nullable(bool $nullable = true): static
    {
        $this->nullable = $nullable;

        return $this;
    }

    public function unique(bool $unique = true): static
    {
        $this->unique = $unique;

        return $this;
    }

    public function min(int|float $value): static
    {
        return $this->rules('min:'.$value);
    }

    public function max(int|float $value): static
    {
        return $this->rules('max:'.$value);
    }

    public function rules(string|object ...$rules): static
    {
        $this->rules = [...$this->rules, ...array_values($rules)];

        return $this;
    }

    public function creationRules(string|object ...$rules): static
    {
        $this->creationRules = [...$this->creationRules, ...array_values($rules)];

        return $this;
    }

    public function updateRules(string|object ...$rules): static
    {
        $this->updateRules = [...$this->updateRules, ...array_values($rules)];

        return $this;
    }

    public function sortable(bool $sortable = true): static
    {
        $this->sortable = $sortable;

        return $this;
    }

    public function searchable(bool $searchable = true): static
    {
        $this->searchable = $searchable;

        return $this;
    }

    public function filterable(bool $filterable = true): static
    {
        $this->filterable = $filterable;

        return $this;
    }

    public function isNullable(): bool
    {
        return $this->nullable;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function isFilterable(): bool
    {
        return $this->filterable && $this->filterOperators() !== [];
    }

    public function hideFromIndex(): static
    {
        $this->shownOn['index'] = false;

        return $this;
    }

    public function hideFromDetail(): static
    {
        $this->shownOn['detail'] = false;

        return $this;
    }

    public function hideWhenCreating(): static
    {
        $this->shownOn['creation'] = false;

        return $this;
    }

    public function hideWhenUpdating(): static
    {
        $this->shownOn['update'] = false;

        return $this;
    }

    public function exceptOnForms(): static
    {
        return $this->hideWhenCreating()->hideWhenUpdating();
    }

    public function onlyOnForms(): static
    {
        return $this->hideFromIndex()->hideFromDetail();
    }

    public function isShownOn(Context $context): bool
    {
        return $this->shownOn[$context->value];
    }

    /**
     * @param  bool|Closure(Request, Model|null): bool  $readonly
     */
    public function readonly(bool|Closure $readonly = true): static
    {
        $this->readonly = $readonly;

        return $this;
    }

    public function hasDynamicReadonly(): bool
    {
        return $this->readonly instanceof Closure;
    }

    public function isReadonly(Request $request, ?Model $model = null): bool
    {
        return $this->readonly instanceof Closure ? ($this->readonly)($request, $model) : $this->readonly;
    }

    /**
     * @param  Closure(Request, Model|null): bool  $callback
     */
    public function canSee(Closure $callback): static
    {
        $this->seeCallback = $callback;

        return $this;
    }

    public function hasVisibilityCallback(): bool
    {
        return $this->seeCallback !== null;
    }

    public function isVisible(Request $request, ?Model $model = null): bool
    {
        return $this->seeCallback === null || ($this->seeCallback)($request, $model);
    }

    public function default(mixed $value): static
    {
        $this->hasDefault = true;
        $this->default = $value;

        return $this;
    }

    public function hasDefault(): bool
    {
        return $this->hasDefault;
    }

    public function resolveDefault(Request $request): mixed
    {
        return $this->default instanceof Closure ? ($this->default)($request) : $this->default;
    }

    /**
     * @return array<string, mixed>
     */
    public function schemaMeta(): array
    {
        return [];
    }

    public function resolve(Model $model): mixed
    {
        return $this->serialize($model->getAttribute($this->attribute));
    }

    public function fill(Model $model, mixed $value): void
    {
        $model->setAttribute($this->attribute, $value);
    }

    public function afterSave(Model $model): void {}

    public function saveFailed(Model $model): void {}

    public function afterDelete(Model $model): void {}

    public function exportValue(Model $model): string
    {
        $value = $this->resolve($model);

        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        };
    }

    /**
     * @return list<mixed>
     */
    public function rulesForCreation(Model $model): array
    {
        $presence = match (true) {
            $this->required => ['required'],
            $this->nullable => ['nullable'],
            in_array('required', [...$this->rules, ...$this->creationRules], true) => [],
            default => ['sometimes'],
        };

        return [...$presence, ...$this->typeRules($model), ...$this->uniqueRules($model, false), ...$this->rules, ...$this->creationRules];
    }

    /**
     * @return list<mixed>
     */
    public function rulesForUpdate(Model $model): array
    {
        $presence = match (true) {
            $this->required => ['sometimes', 'required'],
            $this->nullable => ['sometimes', 'nullable'],
            default => ['sometimes'],
        };

        return [...$presence, ...$this->typeRules($model), ...$this->uniqueRules($model, true), ...$this->rules, ...$this->updateRules];
    }

    /**
     * @return list<FilterOperator>
     */
    public function filterOperators(): array
    {
        return [];
    }

    public function parseFilterValue(string $value): mixed
    {
        return $value;
    }

    /**
     * @param  Builder<Model>  $query
     */
    public function applyFilter(Builder $query, FilterOperator $operator, mixed $value): void
    {
        $column = $this->qualifiedColumn($query);

        match ($operator) {
            FilterOperator::In => $query->whereIn($column, self::listValue($value)),
            FilterOperator::Nin => $query->whereNotIn($column, self::listValue($value)),
            FilterOperator::Null => $value === true ? $query->whereNull($column) : $query->whereNotNull($column),
            FilterOperator::Like => Like::apply($query, $column, is_string($value) ? $value : ''),
            default => $query->where($column, $operator->sqlOperator(), $value),
        };
    }

    /**
     * @param  Builder<Model>  $query
     * @param  'asc'|'desc'  $direction
     */
    public function applySort(Builder $query, string $direction): void
    {
        $query->orderBy($this->qualifiedColumn($query), $direction);
    }

    /**
     * @param  Builder<Model>  $query
     */
    public function applySearch(Builder $query, string $term, Request $request): void
    {
        Like::apply($query, $this->qualifiedColumn($query), $term, 'or');
    }

    /**
     * @param  Builder<Model>  $query
     */
    public function qualifiedColumn(Builder $query): string
    {
        return $query->qualifyColumn($this->attribute);
    }

    protected function serialize(mixed $value): mixed
    {
        return $value;
    }

    /**
     * @return list<mixed>
     */
    protected function typeRules(Model $model): array
    {
        return [];
    }

    /**
     * @return list<mixed>
     */
    protected function uniqueRules(Model $model, bool $updating): array
    {
        if (! $this->unique) {
            return [];
        }

        $rule = Rule::unique($model::class, $this->attribute);

        return [$updating ? $rule->ignoreModel($model) : $rule];
    }

    public static function parseBoolean(string $value): bool
    {
        return match (strtolower($value)) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => throw new InvalidFilterValue(__('mosaic::messages.expected_boolean')),
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function listValue(mixed $value): array
    {
        return is_array($value) ? $value : [$value];
    }
}
