<?php

/** @var \Laravel\Lumen\Routing\Router $router */

// Semua route di bawah prefix /api (lihat bootstrap/app.php).

$router->get('/', function () {
    return response()->json(['app' => config('app.name'), 'status' => 'ok']);
});

/*
|--------------------------------------------------------------------------
| Autentikasi staf (JWT)
|--------------------------------------------------------------------------
*/
$router->post('auth/login', 'AuthController@login');
$router->post('auth/refresh', 'AuthController@refresh');
$router->group(['middleware' => 'auth'], function ($router) {
    $router->post('auth/logout', 'AuthController@logout');
    $router->get('auth/me', 'AuthController@me');
});

/*
|--------------------------------------------------------------------------
| Pengunjung (tanpa login)
|--------------------------------------------------------------------------
*/
$router->get('tables/{token}', 'PublicController@table');
$router->get('categories', 'PublicController@categories');
$router->get('menu-items', 'PublicController@menuItems');
$router->post('orders/quote', 'PublicOrderController@quote');
$router->post('orders', 'PublicOrderController@store');
$router->get('orders/{code}', 'PublicOrderController@show');
$router->post('orders/{code}/payments', 'PublicOrderController@newPayment');
$router->post('orders/{code}/cancel', 'PublicOrderController@cancel');

/*
|--------------------------------------------------------------------------
| Webhook payment gateway (tidak dipanggil frontend)
|--------------------------------------------------------------------------
*/
$router->post('payments/callback/{provider}', 'PaymentCallbackController@handle');

/*
|--------------------------------------------------------------------------
| Staf (Bearer JWT). Owner selalu boleh semua endpoint.
|--------------------------------------------------------------------------
*/
$router->group(['prefix' => 'staff', 'middleware' => 'auth'], function ($router) {
    // Order (kasir)
    $router->group(['middleware' => 'role:kasir'], function ($router) {
        $router->get('orders', 'StaffOrderController@index');
        $router->post('orders', 'StaffOrderController@store');
        $router->post('orders/{code}/check-status', 'StaffOrderController@checkStatus');
        $router->post('orders/{code}/payments', 'StaffOrderController@newPayment');
        $router->post('orders/{code}/cancel', 'StaffOrderController@cancel');
    });
    $router->get('orders/{code}', ['middleware' => 'role:kasir,dapur', 'uses' => 'StaffOrderController@show']);

    // Dapur
    $router->group(['middleware' => 'role:dapur'], function ($router) {
        $router->get('kitchen', 'KitchenController@index');
        $router->post('orders/{code}/status', 'KitchenController@updateStatus');
    });

    // Menu & kategori
    $router->group(['middleware' => 'role:kasir'], function ($router) {
        $router->get('menu-items', 'MenuItemController@index');
        $router->patch('menu-items/{id:[0-9]+}', 'MenuItemController@update'); // kasir: hanya is_available
        $router->get('categories', 'CategoryController@index');
        $router->get('tables', 'TableController@index');
    });
    $router->group(['middleware' => 'role:owner'], function ($router) {
        $router->post('menu-items', 'MenuItemController@store');
        $router->delete('menu-items/{id:[0-9]+}', 'MenuItemController@destroy');
        $router->post('categories', 'CategoryController@store');
        $router->patch('categories/{id:[0-9]+}', 'CategoryController@update');

        // Meja & QR
        $router->post('tables', 'TableController@store');
        $router->patch('tables/{id:[0-9]+}', 'TableController@update');
        $router->post('tables/{id:[0-9]+}/rotate-token', 'TableController@rotateToken');

        // Akun staf
        $router->get('users', 'UserController@index');
        $router->post('users', 'UserController@store');
        $router->patch('users/{id:[0-9]+}', 'UserController@update');
    });
});
