<?php

namespace Mosaic\Http\Controllers;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Mosaic\Authorization\Authorizer;
use Mosaic\Exceptions\InvalidQueryException;
use Mosaic\Fields\Field;
use Mosaic\Query\QueryParameters;
use Mosaic\Query\ResourceQuery;
use Mosaic\Resource;
use Mosaic\ResourceRegistry;

final class SearchController
{
    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly Authorizer $authorizer,
        private readonly ResourceQuery $resourceQuery,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $term = $this->term($request);

        if ($term === null) {
            return new JsonResponse(['data' => []]);
        }

        $limit = config()->integer('mosaic.search.global_limit');
        $results = [];

        foreach (array_keys($this->registry->all()) as $key) {
            $resource = $this->registry->resolve($key);

            if ($resource === null || ! $this->searchable($request, $resource) || ! $this->authorizer->allows($request, 'viewAny', $resource::$model)) {
                continue;
            }

            $query = $resource->newQuery($request);
            $this->resourceQuery->apply($query, $resource, new QueryParameters(search: $term), $request);

            foreach ($query->limit($limit)->get() as $model) {
                $results[] = [
                    'resource' => $key,
                    'id' => $model->getKey(),
                    'title' => $this->title($request, $resource, $model),
                ];
            }
        }

        return new JsonResponse(['data' => $results]);
    }

    private function term(Request $request): ?string
    {
        $value = $request->query('search');

        if ($value !== null && ! is_string($value)) {
            throw InvalidQueryException::single('search', __('mosaic::messages.search_string'));
        }

        $value = trim($value ?? '');
        $max = config()->integer('mosaic.search.max_length');

        if (mb_strlen($value) > $max) {
            throw InvalidQueryException::single('search', __('mosaic::messages.search_length', ['max' => $max]));
        }

        return $value === '' ? null : $value;
    }

    private function searchable(Request $request, Resource $resource): bool
    {
        if (! $resource::$globallySearchable) {
            return false;
        }

        foreach ($resource->resolvedFields() as $field) {
            if ($field->isSearchable() && $field->isVisible($request)) {
                return true;
            }
        }

        return false;
    }

    private function title(Request $request, Resource $resource, Model $model): string
    {
        $field = $resource->visibleField($request, $resource::$title);
        $value = $field instanceof Field ? $model->getAttribute($field->attribute) : null;
        $value = $value instanceof BackedEnum ? $value->value : $value;

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '#'.$this->key($model);
    }

    private function key(Model $model): string
    {
        $key = $model->getKey();

        return is_int($key) || is_string($key) ? (string) $key : '';
    }
}
