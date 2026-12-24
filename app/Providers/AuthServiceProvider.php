<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Guard "api" memakai driver "jwt" dari tymon/jwt-auth (lihat config/auth.php).
 * Tidak ada konfigurasi tambahan yang dibutuhkan di sini.
 */
class AuthServiceProvider extends ServiceProvider
{
    public function register()
    {
        //
    }

    public function boot()
    {
        //
    }
}
