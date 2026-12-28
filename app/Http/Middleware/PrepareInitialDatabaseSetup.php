<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Throwable;

class PrepareInitialDatabaseSetup
{
    public static function needsInitialSetup(): bool
    {
        return ! Schema::hasTable('users') || ! DB::table('users')->exists();
    }

    public function handle(Request $request, Closure $next)
    {
        if (app()->isProduction() && empty(config('app.url'))) {
            config(['app.url' => 'https://'.$request->getHttpHost().rtrim($request->getBaseUrl(), '/')]);
            URL::forceScheme('https');
        }

        $isMigrationPage = $request->is('panel/database-migration', 'panel/database-migration/*');
        $isPanel = $request->is('panel', 'panel/*', 'api/panel', 'api/panel/*');
        $isEntryPage = $request->is('/', 'giris', 'kayit', 'cikis') || str_starts_with($request->path(), 'q/');

        if (! $isPanel && ! $isEntryPage) {
            return $next($request);
        }

        try {
            $needsSetup = self::needsInitialSetup();
        } catch (Throwable $exception) {
            if ($isMigrationPage) {
                throw $exception;
            }

            return $next($request);
        }

        if (! $needsSetup) {
            return $next($request);
        }

        $request->attributes->set('initial_session_driver', config('session.driver'));

        if (in_array(config('session.driver'), ['database', 'cache'], true)) {
            config(['session.driver' => 'file']);
        }

        if (config('cache.default') === 'database') {
            config(['cache.default' => 'file']);
        }

        if (config('cache.limiter') === 'database') {
            config(['cache.limiter' => 'file']);
        }
        app()->forgetInstance(RateLimiter::class);

        $request->attributes->set('initial_database_setup', true);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
