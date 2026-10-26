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
            $support = config('trophy.support_email');
            $contact = is_string($support) && strlen($support) <= 254 && filter_var($support, FILTER_VALIDATE_EMAIL)
                ? 'Contact support at '.$support.'.' : 'Contact the administrator.';
            abort(403, 'Your account is not available. '.$contact);
        }

        auth()->setUser($current);

        return $next($request);
    }
}
