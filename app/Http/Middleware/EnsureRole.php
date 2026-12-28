<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role)
    {
        $user = $request->user();
        abort_unless($user, 403);

        $allowed = match ($role) {
            'admin' => $user->isAdmin(),
            'staff' => $user->isStaff(),
            'customer' => $user->role === 'customer',
            default => false,
        };

        abort_unless($allowed, 403, 'Bu sayfaya erişim yetkiniz yok.');

        return $next($request);
    }
}
