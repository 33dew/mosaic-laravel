<?php

namespace Mosaic;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Mosaic\Tenancy\Tenancy;

final class Mosaic
{
    /**
     * @param  list<class-string<Resource>>  $resources
     */
    public static function resources(array $resources): void
    {
        $registry = app(ResourceRegistry::class);

        foreach ($resources as $resource) {
            $registry->register($resource);
        }
    }

    public static function resourcesIn(string $directory, string $namespace): void
    {
        app(ResourceRegistry::class)->discover($directory, $namespace);
    }

    /**
     * @param  Closure(Request): ?Model  $resolver
     */
    public static function resolveTenantUsing(Closure $resolver): void
    {
        app(Tenancy::class)->resolveUsing($resolver);
    }

    public static function tenant(?Request $request = null): ?Model
    {
        return app(Tenancy::class)->current($request ?? request());
    }
}
