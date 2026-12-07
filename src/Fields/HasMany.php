<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany as HasManyRelation;
use LogicException;
use Mosaic\Resource;

final class HasMany extends ToManyField
{
    /**
     * @param  class-string<Resource>  $resource
     */
    public static function make(string $attribute, string $resource, ?string $label = null): self
    {
        return new self($attribute, $resource, $label);
    }

    public function type(): string
    {
        return 'hasMany';
    }

    /**
     * @return HasManyRelation<Model, Model>
     */
    public function relation(Model $model): HasManyRelation
    {
        $relation = $model->{$this->attribute}();

        if (! $relation instanceof HasManyRelation) {
            throw new LogicException(sprintf('[%s::%s()] must return a HasMany relation.', $model::class, $this->attribute));
        }

        return $relation;
    }
}
