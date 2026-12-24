<?php

require_once __DIR__.'/../vendor/autoload.php';

(new Laravel\Lumen\Bootstrap\LoadEnvironmentVariables(
    dirname(__DIR__)
))->bootstrap();

// Semua timestamp disimpan dan diproses dalam UTC.
// Logika "hari ini" memakai config('app.business_timezone') (Asia/Jakarta).
date_default_timezone_set('UTC');

$app = new Laravel\Lumen\Application(
    dirname(__DIR__)
);

$app->withFacades();
$app->withEloquent();

/*
|--------------------------------------------------------------------------
| Container bindings
|--------------------------------------------------------------------------
*/

$app->singleton(
    Illuminate\Contracts\Debug\ExceptionHandler::class,
    App\Exceptions\Handler::class
);

$app->singleton(
    Illuminate\Contracts\Console\Kernel::class,
    App\Console\Kernel::class
);

/*
|--------------------------------------------------------------------------
| Config files
|--------------------------------------------------------------------------
*/

$app->configure('app');
$app->configure('auth');
$app->configure('database');
$app->configure('jwt');
$app->configure('cors');
$app->configure('payment');

/*
|--------------------------------------------------------------------------
| Middleware
|--------------------------------------------------------------------------
*/

$app->middleware([
    App\Http\Middleware\Cors::class,
]);

$app->routeMiddleware([
    'auth' => App\Http\Middleware\Authenticate::class,
    'role' => App\Http\Middleware\RequireRole::class,
]);

/*
|--------------------------------------------------------------------------
| Service providers
|--------------------------------------------------------------------------
*/

$app->register(App\Providers\AppServiceProvider::class);
$app->register(App\Providers\AuthServiceProvider::class);
$app->register(Tymon\JWTAuth\Providers\LumenServiceProvider::class);

/*
|--------------------------------------------------------------------------
| Routes
|--------------------------------------------------------------------------
*/

// Halaman root: info singkat. Semua endpoint ada di bawah /api.
$app->router->get('/', function () {
    return response()->json([
        'app' => config('app.name'),
        'status' => 'ok',
        'api_base' => rtrim(config('app.url'), '/').'/api',
    ]);
});

$app->router->group([
    'namespace' => 'App\Http\Controllers',
    'prefix' => 'api',
], function ($router) {
    require __DIR__.'/../routes/api.php';
});

return $app;
