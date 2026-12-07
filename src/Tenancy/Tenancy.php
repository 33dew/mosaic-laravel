<?php

namespace Mosaic\Tenancy;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;

final class Tenancy
{
    private const string ATTRIBUTE = 'mosaic.tenant';

    /** @var (Closure(Request): ?Model)|null */
    private ?Closure $resolver = null;

    public function enabled(): bool
    {
        return config()->boolean('mosaic.tenancy.enabled');
    }

    public function routeParameter(): ?string
    {
        $parameter = config('mosaic.tenancy.route_parameter');

        return is_string($parameter) && $parameter !== '' ? $parameter : null;
    }

    public function column(): string
    {
        return config()->string('mosaic.tenancy.column');
    }

    /**
     * @param  Closure(Request): ?Model  $resolver
     */
    public function resolveUsing(Closure $resolver): void
    {
        $this->resolver = $resolver;
    }

    public function resolve(Request $request): ?Model
    {
        if ($this->resolver !== null) {
            return ($this->resolver)($request);
        }

        $parameter = $this->routeParameter();
        $value = $parameter === null ? null : $request->route($parameter);

        if ($value instanceof Model || $value === null) {
            return $value;
        }

        $model = config('mosaic.tenancy.model');

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            throw new LogicException('Set [mosaic.tenancy.model] or call Mosaic::resolveTenantUsing() to resolve tenants.');
        }

        return (new $model)->resolveRouteBinding($value);
    }

    public function current(Request $request): ?Model
    {
        $tenant = $request->attributes->get(self::ATTRIBUTE);

        return $tenant instanceof Model ? $tenant : null;
    }

    public function set(Request $request, Model $tenant): void
    {
        $request->attributes->set(self::ATTRIBUTE, $tenant);
    }
}
