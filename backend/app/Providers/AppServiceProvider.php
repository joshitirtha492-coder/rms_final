<?php

namespace App\Providers;

use App\Support\CurrentRehab;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One rehab context per request (reset between requests/jobs).
        $this->app->scoped(CurrentRehab::class);
    }

    public function boot(): void
    {
        // Catch lazy-loading and silently-dropped attributes during development.
        Model::preventLazyLoading(false);
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Overall API limit on top of the per-action limits in routes/api.php: per signed-in user, else per IP.
        // Generous for normal work; stops runaway scripts and floods. Tune with API_RATE_PER_MINUTE.
        RateLimiter::for('api', function (Request $request) {
            $perMinute = max(30, (int) config('app.api_rate_per_minute', 300));

            return Limit::perMinute($perMinute)->by($request->user()?->id ? 'u:' . $request->user()->id : 'ip:' . $request->ip())
                ->response(fn () => response()->json(['success' => false, 'message' => 'Too many requests. Please wait a minute and try again.'], 429));
        });
    }
}
