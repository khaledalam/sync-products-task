<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $rate = (int)config('productsync.rate_limit', -1);

        if ($rate > -1) {
            RateLimiter::for('product-sync', function () use ($rate) {
                $key = app()->environment() . '|product-sync';
                return [Limit::perMinute($rate)->by($key)];
            });
        }
    }

}
