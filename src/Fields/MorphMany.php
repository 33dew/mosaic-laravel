<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany as MorphManyRelation;
use LogicException;
use Mosaic\Resource;

final class MorphMany extends ToManyField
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
        return 'morphMany';
    }

    /**
     * @return MorphManyRelation<Model, Model>
     */
    public function relation(Model $model): MorphManyRelation
    {
        $relation = $model->{$this->attribute}();

        if (! $relation instanceof MorphManyRelation) {
            throw new LogicException(sprintf('[%s::%s()] must return a MorphMany relation.', $model::class, $this->attribute));
        }

        return $relation;
    }
}
