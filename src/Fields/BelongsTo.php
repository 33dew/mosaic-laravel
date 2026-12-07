<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo as BelongsToRelation;
use Illuminate\Http\Request;
use LogicException;
use Mosaic\Fields\Concerns\ResolvesRelatedResource;
use Mosaic\Query\FilterOperator;
use Mosaic\Query\Like;
use Mosaic\Resource;
use Mosaic\Validation\ExistsInResource;

final class BelongsTo extends Field
{
    use ResolvesRelatedResource;

    /**
     * @param  class-string<Resource>  $resource
     */
    public function __construct(string $attribute, public readonly string $resource, ?string $label = null)
    {
        parent::__construct($attribute, $label);
    }

    /**
     * @param  class-string<Resource>  $resource
     */
    public static function make(string $attribute, string $resource, ?string $label = null): self
    {
        return new self($attribute, $resource, $label);
    }

    public function type(): string
    {
        return 'belongsTo';
    }

    /**
     * @return BelongsToRelation<Model, Model>
     */
    public function relation(Model $model): BelongsToRelation
    {
        $relation = $model->{$this->attribute}();

        if (! $relation instanceof BelongsToRelation) {
            throw new LogicException(sprintf('[%s::%s()] must return a BelongsTo relation.', $model::class, $this->attribute));
        }

        return $relation;
    }

    public function isSortable(): bool
    {
        return false;
    }

    public function resolve(Model $model): mixed
    {
        return $model->getAttribute($this->relation($model)->getForeignKeyName());
    }

    public function fill(Model $model, mixed $value): void
    {
        $relation = $this->relation($model);

        if ($value === null) {
            $relation->dissociate();

            return;
        }

        if (is_int($value) || is_string($value)) {
            $relation->associate($value);
        }
    }

    public function filterOperators(): array
    {
        return FilterOperator::equality();
    }

    public function qualifiedColumn(Builder $query): string
    {
        return $this->relation($query->getModel())->getQualifiedForeignKeyName();
    }

    public function applySearch(Builder $query, string $term, Request $request): void
    {
        $related = $this->relatedResource();
        $fields = array_filter(
            $related->resolvedFields(),
            fn (Field $field): bool => $field->isSearchable() && ! $field instanceof self && $field->isVisible($request),
        );

        $query->orWhereHas($this->attribute, function (Builder $query) use ($fields, $related, $term, $request): void {
            $related->applyScopes($query, $request)->where(function (Builder $query) use ($fields, $related, $term, $request): void {
                if ($fields === []) {
                    Like::apply($query, $query->qualifyColumn($related::$title), $term, 'or');
                }

                foreach ($fields as $field) {
                    $field->applySearch($query, $term, $request);
                }
            });
        });
    }

    protected function typeRules(Model $model): array
    {
        $relation = $this->relation($model);

        return [new ExistsInResource($this->relatedResource(), $relation->getOwnerKeyName())];
    }
}
