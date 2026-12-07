<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use Mosaic\Fields\Concerns\ResolvesRelatedResource;
use Mosaic\Query\FilterOperator;
use Mosaic\Resource;

abstract class ToManyField extends Field
{
    use ResolvesRelatedResource;

    public const array RESERVED_NAMES = ['actions', 'restore', 'force'];

    /**
     * @param  class-string<Resource>  $resource
     */
    public function __construct(string $attribute, public readonly string $resource, ?string $label = null)
    {
        if (in_array($attribute, self::RESERVED_NAMES, true)) {
            throw new InvalidArgumentException("The relation name [{$attribute}] is reserved for Mosaic routes.");
        }

        parent::__construct($attribute, $label);

        $this->shownOn = ['index' => false, 'detail' => false, 'creation' => false, 'update' => false];
        $this->readonly = true;
    }

    /**
     * @return Relation<Model, Model, mixed>
     */
    abstract public function relation(Model $model): Relation;

    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    public function filterOperators(): array
    {
        return [FilterOperator::Eq, FilterOperator::In, FilterOperator::Nin, FilterOperator::Null];
    }

    public function applyFilter(Builder $query, FilterOperator $operator, mixed $value): void
    {
        $related = $this->relatedResource();
        $request = request();
        $ids = is_array($value) ? $value : [$value];

        $scoped = function (Builder $query) use ($related, $request): void {
            $related->applyScopes($query, $request);
        };

        $matching = function (Builder $query) use ($related, $request, $ids): void {
            $related->applyScopes($query, $request)->whereIn($query->qualifyColumn($query->getModel()->getKeyName()), $ids);
        };

        match ($operator) {
            FilterOperator::Nin => $query->whereDoesntHave($this->attribute, $matching),
            FilterOperator::Null => $value === true ? $query->whereDoesntHave($this->attribute, $scoped) : $query->whereHas($this->attribute, $scoped),
            default => $query->whereHas($this->attribute, $matching),
        };
    }

    public function resolve(Model $model): mixed
    {
        return null;
    }

    public function fill(Model $model, mixed $value): void {}

    public function exportValue(Model $model): string
    {
        return '';
    }
}
