<?php

namespace Mosaic\Http\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;
use Mosaic\Resource;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

trait ResolvesResources
{
    private function resource(Request $request): Resource
    {
        $key = $request->route('mosaicResource');

        return (is_string($key) ? $this->registry->resolve($key) : null) ?? throw new NotFoundHttpException;
    }

    private function findModel(Request $request, Resource $resource, bool $withTrashed = false): Model
    {
        $id = $request->route('id');
        $query = $resource->newQuery($request);

        if ($withTrashed) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query->where($query->qualifyColumn($query->getModel()->getRouteKeyName()), is_string($id) ? $id : '')->firstOrFail();
    }
}
