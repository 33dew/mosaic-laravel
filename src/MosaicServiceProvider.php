<?php

namespace Mosaic;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Mosaic\Authorization\Authorizer;
use Mosaic\Console\MakeResourceCommand;
use Mosaic\Console\OpenApiCommand;
use Mosaic\Console\SchemaCommand;
use Mosaic\Http\ListResponder;
use Mosaic\Http\RecordWriter;
use Mosaic\Http\Serializer;
use Mosaic\Query\ResourceQuery;
use Mosaic\Routing\RouteRegistrar;
use Mosaic\Tenancy\Tenancy;

final class MosaicServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/mosaic.php', 'mosaic');

        $this->app->singleton(ResourceRegistry::class, function (Application $app): ResourceRegistry {
            /** @var list<class-string<Resource>> $resources */
            $resources = config()->array('mosaic.resources');
            $registry = new ResourceRegistry($app, $resources);

            $path = config('mosaic.discover.path');
            $namespace = config('mosaic.discover.namespace');

            if (is_string($path) && is_string($namespace)) {
                $registry->discover($app->basePath($path), $namespace);
            }

            return $registry;
        });

        $this->app->singleton(Authorizer::class);
        $this->app->singleton(Tenancy::class);
        $this->app->singleton(ResourceQuery::class);
        $this->app->singleton(Serializer::class);
        $this->app->singleton(ListResponder::class);
        $this->app->singleton(RecordWriter::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'mosaic');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/mosaic.php' => config_path('mosaic.php'),
            ], 'mosaic-config');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/mosaic'),
            ], 'mosaic-lang');

            $this->publishes([
                __DIR__.'/../stubs/resource.stub' => base_path('stubs/mosaic-resource.stub'),
            ], 'mosaic-stubs');

            $this->commands([MakeResourceCommand::class, SchemaCommand::class, OpenApiCommand::class]);
        }

        $this->app->booted(function (Application $app): void {
            if (! $app->routesAreCached()) {
                $app->make(RouteRegistrar::class)->register();
            }
        });
    }
}
