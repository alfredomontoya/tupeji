<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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
        RateLimiter::for('bot', function (Request $request) {
            $telegramId = (string) ($request->input('telegram_user_id') ?? $request->query('telegram_user_id', 'anon'));
            $key = $telegramId !== '' ? $telegramId : 'anon';

            return Limit::perMinute((int) config('tupeji.bot_rate_limit_per_minute', 60))->by('bot:'.$key.'|'.$request->ip());
        });
    }
}
