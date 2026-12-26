<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Without a proxy this stays empty, so a visitor cannot fake an IP address with a header
        if ($proxies = config('amarchobi.proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : explode(',', $proxies));
        }
        RateLimiter::for('new-batch', fn (Request $r) => Limit::perHour(20)->by($r->ip())->response(
            fn () => response()->json(['message' => 'You have started many sets this hour. Try again a little later.'], 429)));
        RateLimiter::for('admin-login', fn (Request $r) => [
            Limit::perMinute(5)->by($r->ip()),
            Limit::perHour(30)->by((string) $r->input('email')),
        ]);
    }
}
