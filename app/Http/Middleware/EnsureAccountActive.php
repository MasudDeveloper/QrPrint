<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    /**
     * End the session of an account that was suspended after it logged in.
     * A super admin inspecting a suspended shop owner is let through.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isSuspended() && !$request->session()->has('impersonator_id')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'আপনার অ্যাকাউন্টটি স্থগিত রয়েছে।'], 403);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'আপনার অ্যাকাউন্টটি স্থগিত (Suspended) রয়েছে। সুপার এডমিনের সাথে যোগাযোগ করুন।',
            ]);
        }

        return $next($request);
    }
}
