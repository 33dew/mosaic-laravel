<?php

namespace Mosaic\Http\Controllers;

use Illuminate\Http\JsonResponse;

final class HealthController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => ['status' => 'ok']]);
    }
}
