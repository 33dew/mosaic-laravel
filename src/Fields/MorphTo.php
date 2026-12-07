<?php

namespace Mosaic\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo as MorphToRelation;
use LogicException;
use Mosaic\Resource;

final class MorphTo extends Field
{
    use Makeable;

    /** @var list<class-string<Resource>> */
    private array $types = [];

    /**
     * @param  list<class-string<Resource>>  $resources
     */
    public function types(array $resources): self
    {
        $this->types = $resources;

        return $this;
    }

    public function type(): string
    {
        return 'morphTo';
    }

    /**
     * @return array<string, class-string<Resource>>
     */
    public function resourceTypes(): array
    {
        $types = [];

        foreach ($this->types as $resource) {
            $types[$resource::uriKey()] = $resource;
        }

        return $types;
    }

    /**
     * @return MorphToRelation<Model, Model>
     */
    public function relation(Model $model): MorphToRelation
    {
        $relation = $model->{$this->attribute}();

        if (! $relation instanceof MorphToRelation) {
            throw new LogicException(sprintf('[%s::%s()] must return a MorphTo relation.', $model::class, $this->attribute));
        }

        return $relation;
    }

    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    public function resolve(Model $model): mixed
    {
        $relation = $this->relation($model);
        $id = $model->getAttribute($relation->getForeignKeyName());
        $morphClass = $model->getAttribute($relation->getMorphType());

        if ($id === null || $morphClass === null) {
            return null;
        }

        foreach ($this->resourceTypes() as $key => $resource) {
            if ((new $resource::$model)->getMorphClass() === $morphClass) {
                return ['type' => $key, 'id' => $id];
            }
        }

        return ['type' => null, 'id' => $id];
    }

    public function fill(Model $model, mixed $value): void
    {
        $relation = $this->relation($model);

        if (! is_array($value)) {
            $relation->dissociate();

            return;
        }

        $target = $this->findTarget($value);

        if ($target !== null) {
            $relation->associate($target);
        }
    }

    protected function typeRules(Model $model): array
    {
        return ['array', 'required_array_keys:type,id', function (string $attribute, mixed $value, Closure $fail): void {
            if (is_array($value) && $this->findTarget($value) === null) {
                $fail('The selected :attribute is invalid.');
            }
        }];
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private function findTarget(array $value): ?Model
    {
        $type = $value['type'] ?? null;
        $id = $value['id'] ?? null;
        $resource = is_string($type) ? ($this->resourceTypes()[$type] ?? null) : null;

        if ($resource === null || (! is_int($id) && ! is_string($id))) {
            return null;
        }

        $instance = app()->make($resource);

        return $instance instanceof Resource ? $instance->newQuery(request())->whereKey($id)->first() : null;
    }
}
