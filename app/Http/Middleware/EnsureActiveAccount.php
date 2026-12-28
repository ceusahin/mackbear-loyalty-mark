<?php

namespace App\Http\Middleware;

use App\Services\InitialAdmin;
use App\Services\PersistentLogin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->attributes->get('initial_database_setup')) {
            $authenticated = InitialAdmin::authenticated($request);

            if ($authenticated) {
                Auth::guard('web')->setUser(InitialAdmin::virtualUser());
                $request->setUserResolver(fn () => Auth::guard('web')->user());
            }

            if ($request->is('panel/giris')) {
                if ($authenticated && $request->isMethod('GET')) {
                    return redirect()->route('panel.database-migration');
                }

                return $next($request);
            }

            if ($authenticated) {
                if ($request->is('panel/database-migration') || ($request->is('cikis') && $request->isMethod('POST'))) {
                    return $next($request);
                }

                if ($request->is('api/panel/pending') && $request->isMethod('GET')) {
                    return response()->json(['requests' => [], 'goal' => 10, 'revision' => 0]);
                }

                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json(['message' => 'Önce veritabanı migration işlemini tamamlayın.'], 409);
                }

                return redirect()->route('panel.database-migration');
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Önce genel yönetici hesabıyla giriş yapın.'], 401);
            }

            return redirect()->route('panel.login');
        }

        $guard = Auth::guard('web');
        $user = $guard->user();

        if ($user) {
            $session = $request->session();
            if ($guard->viaRemember()) {
                $session->put('auth_version', (int) $user->auth_version);
                $session->put('persistent_login', true);
            }

            $valid = $user->canAccess()
                && (int) $session->get('auth_version', 0) === (int) $user->auth_version;

            if (! $valid) {
                $branch = $session->get('branch_id');
                PersistentLogin::end($request);
                if ($branch) {
                    $request->session()->put('branch_id', $branch);
                }

                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json(['message' => 'Oturumunuz sona erdi. Lütfen tekrar giriş yapın.'], 401);
                }

                return redirect()->route($user->isStaff() ? 'panel.login' : 'login')
                    ->withErrors(['login' => 'Oturumunuz sona erdi. Lütfen tekrar giriş yapın.']);
            }

            if ($session->get('persistent_login')
                && now()->getTimestamp() - (int) $session->get('remember_refreshed_at', 0) > 86400) {
                PersistentLogin::remember($request, $user);
            }
        }

        $response = $next($request);
        if ($user) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
