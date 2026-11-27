<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() || $request->is('api/*') ? response()->json(['message' => 'Account disabled'], 403) : redirect()->route('login')->withErrors(['username' => 'บัญชีถูกปิดใช้งาน']);
        }

        return $next($request);
    }
}
