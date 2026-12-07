<?php

namespace Mosaic\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Mosaic\Authorization\Authorizer;
use Mosaic\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class ResolveTenant
{
    public function __construct(
        private Tenancy $tenancy,
        private Authorizer $authorizer,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->tenancy->resolve($request) ?? throw new NotFoundHttpException;
        $this->authorizer->authorize($request, 'view', $tenant);
        $this->tenancy->set($request, $tenant);

        $parameter = $this->tenancy->routeParameter();

        if ($parameter !== null) {
            URL::defaults([$parameter => $tenant->getRouteKey()]);
            $request->route()?->forgetParameter($parameter);
        }

        return $next($request);
    }
}
