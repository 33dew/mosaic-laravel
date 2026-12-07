<?php

namespace Mosaic\Query;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;
use Mosaic\Fields\Field;
use Mosaic\Resource;

final class ResourceQuery
{
    /**
     * @param  Builder<Model>  $query
     */
    public function apply(Builder $query, Resource $resource, QueryParameters $parameters, Request $request): void
    {
        $query->with($this->eagerLoads($parameters, $request));

        if ($parameters->trashed !== null && $parameters->trashed !== TrashedFilter::Without) {
            $query->withoutGlobalScope(SoftDeletingScope::class);

            if ($parameters->trashed === TrashedFilter::Only) {
                $query->whereNotNull($query->qualifyColumn(self::deletedAtColumn($query->getModel())));
            }
        }

        foreach ($parameters->filters as $filter) {
            $filter->field->applyFilter($query, $filter->operator, $filter->value);
        }

        if ($parameters->search !== null) {
            $this->applySearch($query, $resource, $parameters->search, $request);
        }

        $this->applySorts($query, $resource, $parameters);
    }

    /**
     * @return array<string, Closure>
     */
    public function eagerLoads(QueryParameters $parameters, Request $request): array
    {
        $eagerLoads = [];

        foreach ($parameters->includes as $include) {
            $related = $include->relatedResource();
            $eagerLoads[$include->attribute] = function (Relation $relation) use ($related, $request): void {
                $related->applyScopes($relation->getQuery(), $request);
            };
        }

        return $eagerLoads;
    }

    public static function deletedAtColumn(Model $model): string
    {
        $column = method_exists($model, 'getDeletedAtColumn') ? $model->getDeletedAtColumn() : null;

        return is_string($column) ? $column : 'deleted_at';
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function applySearch(Builder $query, Resource $resource, string $term, Request $request): void
    {
        $fields = array_filter(
            $resource->resolvedFields(),
            fn (Field $field): bool => $field->isSearchable() && $field->isVisible($request),
        );

        $query->where(function (Builder $query) use ($fields, $term, $request): void {
            foreach ($fields as $field) {
                $field->applySearch($query, $term, $request);
            }
        });
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function applySorts(Builder $query, Resource $resource, QueryParameters $parameters): void
    {
        $keyName = $query->getModel()->getKeyName();
        $sortedByKey = false;

        foreach ($parameters->sorts as $sort) {
            $sort->field->applySort($query, $sort->direction);
            $sortedByKey = $sortedByKey || $sort->field->attribute === $keyName;
        }

        if ($parameters->sorts === [] && $resource::$defaultSort !== null) {
            foreach (explode(',', $resource::$defaultSort) as $column) {
                $column = trim($column);
                $attribute = ltrim($column, '-');
                $query->orderBy($query->qualifyColumn($attribute), str_starts_with($column, '-') ? 'desc' : 'asc');
                $sortedByKey = $sortedByKey || $attribute === $keyName;
            }
        }

        if (! $sortedByKey) {
            $query->orderBy($query->qualifyColumn($keyName));
        }
    }
}
