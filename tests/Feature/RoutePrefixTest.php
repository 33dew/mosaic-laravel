<?php

use Mosaic\Routing\RouteRegistrar;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

it('registers routes under a configurable prefix', function (): void {
    config(['mosaic.prefix' => 'internal']);

    app(RouteRegistrar::class)->register();

    getJson('/internal/mosaic/health')->assertOk();

    actingAs(user());

    getJson('/internal/posts')->assertOk();
});
