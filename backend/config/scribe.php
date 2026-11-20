<?php

use Knuckles\Scribe\Extracting\Strategies\Responses\ResponseCalls;

/*
 * Scribe API documentation settings (knuckleswtf/scribe).
 * Minimal version: run "php artisan vendor:publish --tag=scribe-config" to get every option,
 * then "php artisan scribe:generate" and open /docs.
 */

$defaultsFile = base_path('vendor/knuckleswtf/scribe/config/scribe.php');
$defaults = is_file($defaultsFile) ? require $defaultsFile : [];

$overrides = [
    'title' => 'Samaritan API v1',
    'description' => 'REST API of the Samaritan memorial-plan system: members, payments, claims, remittances and the AI assistant.',
    'base_url' => env('APP_URL', 'http://localhost:8001'),

    // Documents only the versioned API.
    'routes' => [
        [
            'match' => ['prefixes' => ['api/v1/*'], 'domains' => ['*']],
            'include' => [],
            'exclude' => ['api/v1/internal/*'],
            'apply' => ['response_calls' => ['methods' => []]],
        ],
    ],

    'type' => 'laravel',
    'theme' => 'default',
    'static' => ['output_path' => 'public/docs'],
    'laravel' => [
        'add_routes' => true,
        'docs_url' => '/docs',
        'assets_directory' => null,
        'middleware' => [],
    ],
    'try_it_out' => ['enabled' => true, 'base_url' => null, 'use_csrf' => false, 'csrf_url' => null],

    // Every endpoint except login needs the JWT.
    'auth' => [
        'enabled' => true,
        'default' => true,
        'in' => 'bearer',
        'name' => 'Authorization',
        'use_value' => env('SCRIBE_AUTH_KEY'),
        'placeholder' => '{YOUR_BEARER_TOKEN}',
        'extra_info' => 'Log in with POST /api/v1/auth/login, complete /auth/two-factor for staff, then paste the returned token here. X-Auth-Driver: jwt selects the SIRPJ JWT strategy.',
    ],

    'intro_text' => 'Send the token you get from /auth/login as `Authorization: Bearer <token>`. Errors always look like `{"errors":[{"status":422,"message":"...","source":"field"}]}`.',
    'example_languages' => ['bash', 'javascript'],
    'postman' => ['enabled' => true],
    'openapi' => ['enabled' => true],

    // Do not run the real endpoints while generating docs (they read a live database).
    'database_connections_to_transact' => [],
];

$config = array_replace_recursive($defaults, $overrides);
$config['routes'] = $overrides['routes'];
$config['strategies']['responses'] = array_values(array_filter($config['strategies']['responses'], function ($strategy) {
    $name = is_string($strategy) ? $strategy : $strategy[0];

    return $name !== ResponseCalls::class;
}));
$config['examples']['models_source'] = ['factoryMake'];

return $config;
