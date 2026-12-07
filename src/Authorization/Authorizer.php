<?php

namespace Mosaic\Authorization;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Mosaic\Query\QueryParameters;

final class Authorizer
{
    /**
     * @param  Model|class-string<Model>  $target
     */
    public function allows(Request $request, string $ability, Model|string $target): bool
    {
        $gate = Gate::forUser($request->user());

        if ($gate->getPolicyFor($target) === null) {
            return ! config()->boolean('mosaic.authorization.require_policy');
        }

        return $gate->allows($ability, [$target]);
    }

    /**
     * @param  Model|class-string<Model>  $target
     */
    public function allowsWithFallback(Request $request, string $ability, string $fallback, Model|string $target): bool
    {
        $policy = Gate::forUser($request->user())->getPolicyFor($target);

        return $this->allows($request, is_object($policy) && method_exists($policy, $ability) ? $ability : $fallback, $target);
    }

    /**
     * @param  Model|class-string<Model>  $target
     *
     * @throws AuthorizationException
     */
    public function authorize(Request $request, string $ability, Model|string $target): void
    {
        if (! $this->allows($request, $ability, $target)) {
            throw new AuthorizationException;
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeIncludes(Request $request, QueryParameters $parameters): void
    {
        foreach ($parameters->includes as $include) {
            $this->authorize($request, 'viewAny', $include->relatedResource()::$model);
        }
    }
}
