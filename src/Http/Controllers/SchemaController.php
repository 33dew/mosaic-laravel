<?php

namespace Mosaic\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Mosaic\Schema\SchemaBuilder;

final class SchemaController
{
    public function __invoke(Request $request, SchemaBuilder $schema): JsonResponse
    {
        return new JsonResponse(['data' => SchemaBuilder::toArray($schema->forRequest($request))]);
    }
}
