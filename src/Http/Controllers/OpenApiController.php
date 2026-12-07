<?php

namespace Mosaic\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Mosaic\Mosaic;
use Mosaic\Schema\OpenApiGenerator;
use Mosaic\Schema\SchemaBuilder;

final class OpenApiController
{
    public function __invoke(Request $request, SchemaBuilder $schema, OpenApiGenerator $generator): JsonResponse
    {
        $tenant = Mosaic::tenant($request)?->getRouteKey();

        return new JsonResponse(
            $generator->generate($schema->definition(), url(config()->string('mosaic.prefix')), is_scalar($tenant) ? (string) $tenant : null),
            options: JSON_UNESCAPED_SLASHES,
        );
    }
}
