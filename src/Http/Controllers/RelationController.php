<?php

namespace Mosaic\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany as BelongsToManyRelation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mosaic\Authorization\Authorizer;
use Mosaic\Fields\BelongsToMany;
use Mosaic\Fields\Field;
use Mosaic\Fields\ToManyField;
use Mosaic\Http\Concerns\ResolvesResources;
use Mosaic\Http\ListResponder;
use Mosaic\Http\RecordWriter;
use Mosaic\Http\Serializer;
use Mosaic\Query\QueryParser;
use Mosaic\Query\ResourceQuery;
use Mosaic\Resource;
use Mosaic\ResourceRegistry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class RelationController
{
    use ResolvesResources;

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly Authorizer $authorizer,
        private readonly ResourceQuery $resourceQuery,
        private readonly Serializer $serializer,
        private readonly ListResponder $responder,
        private readonly RecordWriter $writer,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $resource = $this->resource($request);
        $parent = $this->findModel($request, $resource);
        $this->authorizer->authorize($request, 'view', $parent);

        $field = $this->relationField($request, $resource);
        $related = $field->relatedResource();
        $this->authorizer->authorize($request, 'viewAny', $related::$model);

        $parameters = QueryParser::index($request, $related);
        $this->authorizer->authorizeIncludes($request, $parameters);

        $relation = $field->relation($parent);

        if ($field instanceof BelongsToMany && $relation instanceof BelongsToManyRelation) {
            $relation->withPivot(array_map(fn (Field $pivotField): string => $pivotField->attribute, $field->resolvedPivotFields()));
        }

        $related->applyScopes($relation->getQuery(), $request);
        $this->resourceQuery->apply($relation->getQuery(), $related, $parameters, $request);

        return $this->responder->respond(
            $relation,
            $parameters,
            $request,
            fn (Model $model): array => $this->serializer->related($field, $model, $request, $parameters),
        );
    }

    public function attach(Request $request): JsonResponse
    {
        [$resource, $parent, $field, $relation] = $this->pivotRelation($request, 'attach');

        [$ids, $attributes] = $this->validatePivotInput($request, $resource, $field, $relation, withPivot: true);
        $changes = $relation->syncWithoutDetaching(array_fill_keys($ids, $attributes));

        return $this->changesResponse($changes);
    }

    public function detach(Request $request): JsonResponse
    {
        [$resource, $parent, $field, $relation] = $this->pivotRelation($request, 'detach');

        [$ids] = $this->validatePivotInput($request, $resource, $field, $relation, withPivot: false);
        $attached = array_values(array_intersect($this->visibleAttachedIds($request, $field, $relation), $ids));

        if ($attached !== []) {
            $relation->detach($attached);
        }

        return $this->changesResponse(['attached' => [], 'detached' => $attached, 'updated' => []]);
    }

    public function sync(Request $request): JsonResponse
    {
        [$resource, $parent, $field, $relation] = $this->pivotRelation($request, 'attach', 'detach');

        [$ids, $attributes] = $this->validatePivotInput($request, $resource, $field, $relation, withPivot: true, allowEmpty: true);
        $obsolete = array_values(array_diff($this->visibleAttachedIds($request, $field, $relation), $ids));

        $changes = $relation->getParent()->getConnection()->transaction(function () use ($relation, $ids, $attributes, $obsolete): array {
            $changes = $relation->syncWithoutDetaching(array_fill_keys($ids, $attributes));

            if ($obsolete !== []) {
                $relation->detach($obsolete);
            }

            return [...$changes, 'detached' => $obsolete];
        });

        return $this->changesResponse($changes);
    }

    private function relationField(Request $request, Resource $resource): ToManyField
    {
        $name = $request->route('relation');
        $field = is_string($name) ? $resource->visibleField($request, $name) : null;

        return $field instanceof ToManyField ? $field : throw new NotFoundHttpException;
    }

    /**
     * @return array{Resource, Model, BelongsToMany, BelongsToManyRelation<Model, Model>}
     */
    private function pivotRelation(Request $request, string ...$verbs): array
    {
        $resource = $this->resource($request);
        $parent = $this->findModel($request, $resource);
        $field = $this->relationField($request, $resource);

        if (! $field instanceof BelongsToMany) {
            throw new NotFoundHttpException;
        }

        $this->authorizer->authorize($request, 'view', $parent);
        $this->authorizer->authorize($request, 'viewAny', $field->relatedResource()::$model);

        foreach ($verbs as $verb) {
            if (! $this->authorizer->allowsWithFallback($request, $verb.Str::studly($field->attribute), 'update', $parent)) {
                throw new AuthorizationException;
            }
        }

        return [$resource, $parent, $field, $field->relation($parent)];
    }

    /**
     * @param  BelongsToManyRelation<Model, Model>  $relation
     * @return array{list<int|string>, array<string, mixed>}
     */
    private function validatePivotInput(Request $request, Resource $resource, BelongsToMany $field, BelongsToManyRelation $relation, bool $withPivot, bool $allowEmpty = false): array
    {
        $max = config()->integer('mosaic.relations.max_ids');
        $pivotFields = $withPivot ? $field->resolvedPivotFields() : [];
        $pivot = $relation->newPivot();

        $validated = $this->writer->validate(
            $this->writer->input($request),
            $pivotFields,
            fn (Field $pivotField): array => $pivotField->rulesForCreation($pivot),
            'pivot',
            $this->writer->idRules($max, $allowEmpty),
        );

        $ids = $this->writer->ids($validated);

        $related = $field->relatedResource();
        $query = $related->newQuery($request);
        $existing = $ids === [] ? [] : $query->whereIn($query->qualifyColumn($query->getModel()->getKeyName()), $ids)->pluck($query->getModel()->getKeyName())->all();
        $missing = array_diff(array_map(strval(...), $ids), array_map(fn (mixed $id): string => is_scalar($id) ? (string) $id : '', $existing));

        if ($missing !== []) {
            throw ValidationException::withMessages(['ids' => [__('mosaic::messages.records_missing_list', ['ids' => implode(', ', $missing)])]]);
        }

        $this->writer->fill($pivot, $pivotFields, $this->writer->unwrap($validated, 'pivot'));

        $attributes = [];

        foreach ($pivot->getAttributes() as $key => $value) {
            $attributes[(string) $key] = $value;
        }

        return [$ids, $attributes];
    }

    /**
     * @param  BelongsToManyRelation<Model, Model>  $relation
     * @return list<int|string>
     */
    private function visibleAttachedIds(Request $request, BelongsToMany $field, BelongsToManyRelation $relation): array
    {
        $related = $field->relatedResource();
        $query = $related->newQuery($request);
        $keyName = $query->getModel()->getKeyName();
        $attached = $relation->allRelatedIds()->all();

        if ($attached === []) {
            return [];
        }

        $ids = [];

        foreach ($query->whereIn($query->qualifyColumn($keyName), $attached)->pluck($keyName) as $id) {
            if (is_int($id) || is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<array-key, mixed>  $changes
     */
    private function changesResponse(array $changes): JsonResponse
    {
        return new JsonResponse(['data' => [
            'attached' => array_values(is_array($changes['attached'] ?? null) ? $changes['attached'] : []),
            'detached' => array_values(is_array($changes['detached'] ?? null) ? $changes['detached'] : []),
            'updated' => array_values(is_array($changes['updated'] ?? null) ? $changes['updated'] : []),
        ]]);
    }
}
