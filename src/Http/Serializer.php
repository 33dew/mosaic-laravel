<?php

namespace Mosaic\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Mosaic\Authorization\Authorizer;
use Mosaic\Context;
use Mosaic\Fields\BelongsTo;
use Mosaic\Fields\BelongsToMany;
use Mosaic\Fields\ToManyField;
use Mosaic\Query\QueryParameters;
use Mosaic\Resource;

final class Serializer
{
    public function __construct(private readonly Authorizer $authorizer) {}

    /**
     * @return array<string, mixed>
     */
    public function record(Resource $resource, Model $model, Request $request, Context $context, QueryParameters $parameters): array
    {
        $data = ['id' => $model->getKey()];

        foreach ($resource->fieldsFor($request, $context, $model) as $field) {
            if ($field instanceof BelongsTo && $parameters->includes($field)) {
                $related = $model->relationLoaded($field->attribute) ? $model->getRelation($field->attribute) : null;
                $data[$field->attribute] = $related instanceof Model
                    ? $this->record($field->relatedResource(), $related, $request, Context::Index, $parameters->withoutIncludes())
                    : null;

                continue;
            }

            if ($parameters->wantsField($resource::uriKey(), $field->attribute)) {
                $data[$field->attribute] = $field->resolve($model);
            }
        }

        if ($parameters->abilities) {
            $data['_abilities'] = $this->abilities($resource, $model, $request);
        }

        return $data;
    }

    /**
     * @return array{view: bool, update: bool, delete: bool, restore: bool, force_delete: bool}
     */
    private function abilities(Resource $resource, Model $model, Request $request): array
    {
        $softDeletes = $resource::softDeletes();
        $trashed = $softDeletes && method_exists($model, 'trashed') && $model->trashed() === true;

        return [
            'view' => $this->authorizer->allows($request, 'view', $model),
            'update' => ! $trashed && $this->authorizer->allows($request, 'update', $model),
            'delete' => ! $trashed && $this->authorizer->allows($request, 'delete', $model),
            'restore' => $trashed && $this->authorizer->allows($request, 'restore', $model),
            'force_delete' => $softDeletes && $this->authorizer->allows($request, 'forceDelete', $model),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function related(ToManyField $field, Model $model, Request $request, QueryParameters $parameters): array
    {
        $data = $this->record($field->relatedResource(), $model, $request, Context::Index, $parameters);

        if ($field instanceof BelongsToMany && $field->resolvedPivotFields() !== []) {
            $pivot = $model->relationLoaded('pivot') ? $model->getRelation('pivot') : null;
            $values = [];

            foreach ($field->resolvedPivotFields() as $pivotField) {
                $values[$pivotField->attribute] = $pivot instanceof Model ? $pivotField->resolve($pivot) : null;
            }

            $data['pivot'] = $values;
        }

        return $data;
    }
}
