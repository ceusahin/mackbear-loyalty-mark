<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class PersistentLogin
{
    public const MINUTES = 400 * 24 * 60;

    public static function start(Request $request, User $user, bool $remember): void
    {
        $user = $user->fresh();
        Auth::guard('web')->login($user, false);
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $user->fresh()->auth_version);
        $request->session()->put('persistent_login', $remember);

        if ($remember) {
            self::remember($request, $user->fresh());
        } else {
            Cookie::queue(Cookie::forget(Auth::guard('web')->getRecallerName()));
        }
    }

    public static function remember(Request $request, User $user): void
    {
        $guard = Auth::guard('web');
        if (empty($user->getRememberToken())) {
            $user->setRememberToken(Str::random(60));
            $user->save();
        }

        $value = $user->getAuthIdentifier().'|'.$user->getRememberToken().'|'.$guard->hashPasswordForCookie($user->getAuthPassword());
        Cookie::queue(Cookie::make($guard->getRecallerName(), $value, self::MINUTES));
        $request->session()->put('persistent_login', true);
        $request->session()->put('remember_refreshed_at', now()->getTimestamp());
    }

    public static function end(Request $request): void
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
