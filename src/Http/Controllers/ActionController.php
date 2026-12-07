<?php

namespace Mosaic\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\Validation\ValidationException;
use Mosaic\Actions\Action;
use Mosaic\Actions\ActionResponse;
use Mosaic\Authorization\Authorizer;
use Mosaic\Fields\Field;
use Mosaic\Http\Concerns\ResolvesResources;
use Mosaic\Http\RecordWriter;
use Mosaic\Resource;
use Mosaic\ResourceRegistry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ActionController
{
    use ResolvesResources;

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly Authorizer $authorizer,
        private readonly RecordWriter $writer,
        private readonly Container $container,
    ) {}

    public function single(Request $request): JsonResponse
    {
        $resource = $this->resource($request);
        $model = $this->findModel($request, $resource);
        $this->authorizer->authorize($request, 'view', $model);

        $action = $this->action($request, $resource, bulk: false);
        $fields = $this->validateFields($request, $resource, $action);

        return $this->run($request, $action, $fields, new Collection([$model]));
    }

    public function bulk(Request $request): JsonResponse
    {
        $resource = $this->resource($request);
        $this->authorizer->authorize($request, 'viewAny', $resource::$model);

        $action = $this->action($request, $resource, bulk: true);
        $max = config()->integer('mosaic.actions.max_records');

        $validated = $this->writer->validate($this->writer->input($request), [], fn (Field $field): array => [], null, $this->writer->idRules($max));
        $ids = $this->writer->ids($validated);
        $query = $resource->newQuery($request);
        $models = $query->whereIn($query->qualifyColumn($query->getModel()->getKeyName()), $ids)->get();

        if ($models->count() !== count($ids)) {
            throw ValidationException::withMessages(['ids' => [__('mosaic::messages.records_missing')]]);
        }

        $fields = $this->validateFields($request, $resource, $action);

        return $this->run($request, $action, $fields, $models);
    }

    /**
     * @return Action<covariant Model>
     */
    private function action(Request $request, Resource $resource, bool $bulk): Action
    {
        $key = $request->route('action');
        $action = is_string($key) ? $resource->findAction($request, $key) : null;

        if ($action === null || ($bulk ? ! $action->isBulk() : ! $action->isSingle())) {
            throw new NotFoundHttpException;
        }

        return $action;
    }

    /**
     * @param  Action<covariant Model>  $action
     * @return Fluent<string, mixed>
     */
    private function validateFields(Request $request, Resource $resource, Action $action): Fluent
    {
        $model = $resource->newModel();
        $validated = $this->writer->validate(
            $this->writer->input($request),
            $action->fields(),
            fn (Field $field): array => $field->rulesForCreation($model),
            'fields',
        );

        return new Fluent($this->writer->unwrap($validated, 'fields'));
    }

    /**
     * @param  Action<covariant Model>  $action
     * @param  Fluent<string, mixed>  $fields
     * @param  Collection<int, Model>  $models
     */
    private function run(Request $request, Action $action, Fluent $fields, Collection $models): JsonResponse
    {
        foreach ($models as $model) {
            if (! $action->authorizedToRun($request, $model, $this->authorizer)) {
                throw new AuthorizationException;
            }
        }

        $response = $this->container->call([$action, 'handle'], ['fields' => $fields, 'models' => $models]);

        if (! $response instanceof ActionResponse) {
            $response = ActionResponse::message(__('mosaic::messages.action_done'));
        }

        return new JsonResponse(['data' => $response->toArray()]);
    }
}
