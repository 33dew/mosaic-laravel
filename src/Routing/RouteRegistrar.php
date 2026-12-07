<?php

namespace Mosaic\Routing;

use Illuminate\Routing\Router;
use Mosaic\Http\Controllers\ActionController;
use Mosaic\Http\Controllers\ExportController;
use Mosaic\Http\Controllers\HealthController;
use Mosaic\Http\Controllers\MetricController;
use Mosaic\Http\Controllers\OpenApiController;
use Mosaic\Http\Controllers\RelationController;
use Mosaic\Http\Controllers\ResourceController;
use Mosaic\Http\Controllers\SchemaController;
use Mosaic\Http\Controllers\SearchController;
use Mosaic\Http\Middleware\ResolveTenant;
use Mosaic\Http\Middleware\SetLocale;
use Mosaic\ResourceRegistry;
use Mosaic\Tenancy\Tenancy;

final class RouteRegistrar
{
    public function __construct(
        private readonly Router $router,
        private readonly ResourceRegistry $registry,
        private readonly Tenancy $tenancy,
    ) {}

    public function register(): void
    {
        $prefix = config()->string('mosaic.prefix');

        /** @var list<string> $healthMiddleware */
        $healthMiddleware = config()->array('mosaic.health_middleware');

        /** @var list<string> $middleware */
        $middleware = config()->array('mosaic.middleware');

        array_unshift($healthMiddleware, SetLocale::class);
        array_unshift($middleware, SetLocale::class);

        $this->router->prefix($prefix)->middleware($healthMiddleware)->name('mosaic.')->group(function (Router $router): void {
            $router->get('mosaic/health', HealthController::class)->name('health');
        });

        $tenantPrefix = $prefix;

        if ($this->tenancy->enabled()) {
            $middleware[] = ResolveTenant::class;
            $parameter = $this->tenancy->routeParameter();
            $tenantPrefix = $parameter === null ? $prefix : trim($prefix.'/{'.$parameter.'}', '/');
        }

        $this->router->prefix($tenantPrefix)->middleware($middleware)->name('mosaic.')->group(function (Router $router): void {
            $router->get('mosaic/schema', SchemaController::class)->name('schema');
            $router->get('mosaic/search', SearchController::class)->name('search');

            if (config()->boolean('mosaic.openapi.enabled')) {
                $router->get('mosaic/openapi.json', OpenApiController::class)->name('openapi');
            }

            foreach ($this->registry->all() as $key => $resource) {
                $routes = [
                    $router->get($key, [ResourceController::class, 'index'])->name("{$key}.index"),
                    $router->post($key, [ResourceController::class, 'store'])->name("{$key}.store"),
                    $router->get("{$key}/export.csv", ExportController::class)->name("{$key}.export"),
                    $router->post("{$key}/actions/{action}", [ActionController::class, 'bulk'])->name("{$key}.actions.bulk"),
                    $router->get("{$key}/metrics/{metric}", MetricController::class)->name("{$key}.metrics"),
                    $router->get("{$key}/{id}", [ResourceController::class, 'show'])->name("{$key}.show"),
                    $router->patch("{$key}/{id}", [ResourceController::class, 'update'])->name("{$key}.update"),
                    $router->delete("{$key}/{id}", [ResourceController::class, 'destroy'])->name("{$key}.destroy"),
                ];

                if ($resource::softDeletes()) {
                    $routes[] = $router->post("{$key}/{id}/restore", [ResourceController::class, 'restore'])->name("{$key}.restore");
                    $routes[] = $router->delete("{$key}/{id}/force", [ResourceController::class, 'forceDestroy'])->name("{$key}.force-destroy");
                }

                $routes[] = $router->post("{$key}/{id}/actions/{action}", [ActionController::class, 'single'])->name("{$key}.actions.single");
                $routes[] = $router->get("{$key}/{id}/{relation}", [RelationController::class, 'index'])->name("{$key}.relations.index");
                $routes[] = $router->post("{$key}/{id}/{relation}", [RelationController::class, 'attach'])->name("{$key}.relations.attach");
                $routes[] = $router->delete("{$key}/{id}/{relation}", [RelationController::class, 'detach'])->name("{$key}.relations.detach");
                $routes[] = $router->put("{$key}/{id}/{relation}", [RelationController::class, 'sync'])->name("{$key}.relations.sync");

                foreach ($routes as $route) {
                    $route->defaults('mosaicResource', $key);
                }
            }
        });

        $this->router->getRoutes()->refreshNameLookups();
    }
}
