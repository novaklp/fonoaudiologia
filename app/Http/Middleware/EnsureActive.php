<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class EnsureActive
{
    public function handle($request, Closure $next)
    {
        if (! $request->user()?->usu_activo) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

return $next($request);
    }
}
