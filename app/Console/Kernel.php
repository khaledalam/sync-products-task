<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Single source of truth for schedules.
     * Called from bootstrap/app.php -> withSchedule(...)
     */
    public static function configureSchedule(Schedule $schedule): void
    {
        if (!config('productsync.enable_schedule', true) || !config('productsync.enabled')) {
            return;
        }

        $schedule->command('products:sync')
            ->everyMinute()
            ->withoutOverlapping()
            ->onOneServer()
            ->appendOutputTo(storage_path('logs/products_sync.log'));
    }

    /**
     * OLD style (kept for reference by tools/docs, still protected).
     */
    protected function schedule(Schedule $schedule): void
    {
        // Intentionally empty in Laravel 12. Do not call this directly.
    }
}
