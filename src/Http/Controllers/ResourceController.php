<?php

namespace Mosaic\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Mosaic\Authorization\Authorizer;
use Mosaic\Context;
use Mosaic\Fields\Field;
use Mosaic\Http\Concerns\ResolvesResources;
use Mosaic\Http\ListResponder;
use Mosaic\Http\RecordWriter;
use Mosaic\Http\Serializer;
use Mosaic\Query\QueryParser;
use Mosaic\Query\ResourceQuery;
use Mosaic\Resource;
use Mosaic\ResourceRegistry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ResourceController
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
        $this->authorizer->authorize($request, 'viewAny', $resource::$model);

        $parameters = QueryParser::index($request, $resource);
        $this->authorizer->authorizeIncludes($request, $parameters);

        $query = $resource->newQuery($request);
        $this->resourceQuery->apply($query, $resource, $parameters, $request);

        return $this->responder->respond(
            $query,
            $parameters,
            $request,
            fn (Model $model): array => $this->serializer->record($resource, $model, $request, Context::Index, $parameters),
        );
    }

    public function show(Request $request): JsonResponse
    {
        $resource = $this->resource($request);
        $model = $this->findModel($request, $resource, withTrashed: $resource::softDeletes());

        $this->authorizer->authorize($request, 'view', $model);

        return $this->recordResponse($request, $resource, $model);
    }

    public function store(Request $request): JsonResponse
    {
        $resource = $this->resource($request);
        $this->authorizer->authorize($request, 'create', $resource::$model);

        $parameters = QueryParser::record($request, $resource);
        $this->authorizer->authorizeIncludes($request, $parameters);

        $model = $resource->newModelFor($request);
        $fields = $resource->writableFieldsFor($request, Context::Creation, $model);
        $input = $this->writer->input($request);

        foreach ($fields as $field) {
            if ($field->hasDefault() && ! array_key_exists($field->attribute, $input)) {
                $input[$field->attribute] = $field->resolveDefault($request);
            }
        }

        $data = $this->writer->validate($input, $fields, fn (Field $field): array => $field->rulesForCreation($model));
        $this->writer->save($model, $fields, $data);
        $model->refresh()->load($this->resourceQuery->eagerLoads($parameters, $request));

        return new JsonResponse(
            ['data' => $this->serializer->record($resource, $model, $request, Context::Detail, $parameters)],
            201,
            ['Location' => route('mosaic.'.$resource::uriKey().'.show', ['id' => $model->getRouteKey()])],
        );
    }

    public function update(Request $request): JsonResponse
    {
        $resource = $this->resource($request);
        $model = $this->findModel($request, $resource);

        $this->authorizer->authorize($request, 'update', $model);

        $parameters = QueryParser::record($request, $resource);
        $this->authorizer->authorizeIncludes($request, $parameters);

        $fields = $resource->writableFieldsFor($request, Context::Update, $model);
        $data = $this->writer->validate($this->writer->input($request), $fields, fn (Field $field): array => $field->rulesForUpdate($model));
        $this->writer->save($model, $fields, $data);
        $model->refresh()->load($this->resourceQuery->eagerLoads($parameters, $request));

        return new JsonResponse(['data' => $this->serializer->record($resource, $model, $request, Context::Detail, $parameters)]);
    }

    public function destroy(Request $request): Response
    {
        $resource = $this->resource($request);
        $model = $this->findModel($request, $resource);

        $this->authorizer->authorize($request, 'delete', $model);

        $model->delete();

        if (! $resource::softDeletes()) {
            $this->cleanUp($resource, $model);
        }

        return new Response(status: 204);
    }

    public function restore(Request $request): JsonResponse
    {
        $resource = $this->softDeletingResource($request);
        $model = $this->findModel($request, $resource, withTrashed: true);

        $this->authorizer->authorize($request, 'restore', $model);

        $model->getConnection()->transaction(function () use ($model): void {
            if (method_exists($model, 'restore')) {
                $model->restore();
            }
        });

        return $this->recordResponse($request, $resource, $model->refresh());
    }

    public function forceDestroy(Request $request): Response
    {
        $resource = $this->softDeletingResource($request);
        $model = $this->findModel($request, $resource, withTrashed: true);

        $this->authorizer->authorize($request, 'forceDelete', $model);

        $model->forceDelete();
        $this->cleanUp($resource, $model);

        return new Response(status: 204);
    }

    private function recordResponse(Request $request, Resource $resource, Model $model): JsonResponse
    {
        $parameters = QueryParser::record($request, $resource);
        $this->authorizer->authorizeIncludes($request, $parameters);
        $model->load($this->resourceQuery->eagerLoads($parameters, $request));

        return new JsonResponse(['data' => $this->serializer->record($resource, $model, $request, Context::Detail, $parameters)]);
    }

    private function softDeletingResource(Request $request): Resource
    {
        $resource = $this->resource($request);

        return $resource::softDeletes() ? $resource : throw new NotFoundHttpException;
    }

    private function cleanUp(Resource $resource, Model $model): void
    {
        foreach ($resource->resolvedFields() as $field) {
            $field->afterDelete($model);
        }
    }
}
