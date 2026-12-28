<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\PrepareInitialDatabaseSetup;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Env;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [EnsureActiveAccount::class], prepend: [PrepareInitialDatabaseSetup::class]);
        $middleware->prependToPriorityList(
            AuthenticatesRequests::class,
            EnsureActiveAccount::class
        );
        $middleware->alias(['role' => EnsureRole::class]);
        $middleware->redirectGuestsTo(function (Request $request) {
            return $request->is('panel', 'panel/*', 'api/panel/*')
                ? route('panel.login')
                : route('login');
        });
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()
            ? route($request->user()->homeRoute())
            : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

$root = dirname(__DIR__);
$externalEnvironment = Env::get('APP_ENV');
$explicitEnvironment = false;

if (PHP_SAPI === 'cli') {
    foreach ($_SERVER['argv'] ?? [] as $argument) {
        if ($argument === '--env' || str_starts_with((string) $argument, '--env=')) {
            $explicitEnvironment = true;
        }
    }
}

if (! $explicitEnvironment && ! $externalEnvironment) {
    $host = strtolower((string) (parse_url('http://'.($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST) ?: ''));
    $isLocal = PHP_OS_FAMILY === 'Windows'
        || PHP_OS_FAMILY === 'Darwin'
        || PHP_SAPI === 'cli-server'
        || (isset($_SERVER['HTTP_HOST']) && (
            in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.local')
        ));

    if (! $isLocal && is_file($root.'/.env.production')) {
        $app->loadEnvironmentFrom('.env.production');
    }
}

return $app;
