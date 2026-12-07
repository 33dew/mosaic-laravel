<?php

return [

    'prefix' => 'api',

    'middleware' => ['api', 'auth:sanctum'],

    'health_middleware' => ['api'],

    'resources' => [],

    'discover' => [
        'path' => 'app/Mosaic',
        'namespace' => 'App\\Mosaic',
    ],

    'locales' => [],

    'tenancy' => [
        'enabled' => false,
        'model' => null,
        'column' => 'team_id',
        'route_parameter' => null,
    ],

    'authorization' => [
        'require_policy' => true,
    ],

    'pagination' => [
        'default_size' => 25,
        'max_size' => 100,
    ],

    'search' => [
        'max_length' => 100,
        'global_limit' => 5,
    ],

    'relations' => [
        'max_ids' => 500,
    ],

    'actions' => [
        'max_records' => 500,
    ],

    'export' => [
        'max_records' => 10000,
    ],

    'files' => [
        'disk' => 'public',
    ],

    'openapi' => [
        'enabled' => true,
        'title' => null,
        'version' => '1.0.0',
    ],

];
