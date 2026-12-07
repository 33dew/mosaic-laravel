<?php

namespace Mosaic\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany as BelongsToManyRelation;
use LogicException;
use Mosaic\Resource;

final class BelongsToMany extends ToManyField
{
    /** @var list<Field>|(Closure(): list<Field>) */
    private array|Closure $pivotFields = [];

    /** @var list<Field>|null */
    private ?array $resolvedPivotFields = null;

    /**
     * @param  class-string<Resource>  $resource
     */
    public static function make(string $attribute, string $resource, ?string $label = null): self
    {
        return new self($attribute, $resource, $label);
    }

    public function type(): string
    {
        return 'belongsToMany';
    }

    /**
     * @param  list<Field>|(Closure(): list<Field>)  $fields
     */
    public function pivotFields(array|Closure $fields): self
    {
        $this->pivotFields = $fields;
        $this->resolvedPivotFields = null;

        return $this;
    }

    /**
     * @return list<Field>
     */
    public function resolvedPivotFields(): array
    {
        return $this->resolvedPivotFields ??= $this->pivotFields instanceof Closure ? ($this->pivotFields)() : $this->pivotFields;
    }

    /**
     * @return BelongsToManyRelation<Model, Model>
     */
    public function relation(Model $model): BelongsToManyRelation
    {
        $relation = $model->{$this->attribute}();

        if (! $relation instanceof BelongsToManyRelation) {
            throw new LogicException(sprintf('[%s::%s()] must return a BelongsToMany relation.', $model::class, $this->attribute));
        }

        return $relation;
    }
}
