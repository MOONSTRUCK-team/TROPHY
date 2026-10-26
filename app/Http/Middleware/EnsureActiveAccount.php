<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        $current = $request->user()?->fresh();
        if (! $current?->isActive()) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403, 'Your account is not available. Contact the administrator.');
        }

        auth()->setUser($current);

        return $next($request);
    }
}
