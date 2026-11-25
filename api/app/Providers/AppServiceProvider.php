<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        RateLimiter::for('login', function (Request $request): Limit {
            $email = $request->input('email');
            $emailKey = is_string($email) ? Str::lower($email) : '';

            return Limit::perMinute(5)
                ->by(Str::transliterate($emailKey.'|'.$request->ip()));
        });

        RateLimiter::for('register', function (Request $request): Limit {
            $email = $request->input('email');
            $emailKey = is_string($email) ? Str::lower($email) : '';

            return Limit::perMinute(5)
                ->by(Str::transliterate($emailKey.'|'.$request->ip()));
        });

        RateLimiter::for('wallet-deposit', function (Request $request): Limit {
            return Limit::perMinute(10)
                ->by('deposit|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('wallet-withdraw', function (Request $request): Limit {
            return Limit::perMinute(5)
                ->by('withdraw|'.($request->user()?->id ?? $request->ip()));
        });
    }
}
