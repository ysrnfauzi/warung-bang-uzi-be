<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Laravel\Lumen\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        Commands\ReconcilePayments::class,
        Commands\SimulatePayment::class,
    ];

    /**
     * Jalankan scheduler dengan cron:
     *   * * * * * cd /path/ke/warung-bang-uzi-be && php artisan schedule:run >> /dev/null 2>&1
     * Saat development: php artisan schedule:work
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('payments:reconcile')->everyMinute()->withoutOverlapping();
    }
}
