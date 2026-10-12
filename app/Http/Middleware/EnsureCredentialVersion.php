<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureCredentialVersion
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && $request->session()->get('credential_version') !== $request->user()->credential_version) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Please log in again.');
        }

        return $next($request);
    }
}
