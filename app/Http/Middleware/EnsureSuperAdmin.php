<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    /**
     * Only super admins may reach the /admin area.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()?->isSuperAdmin()) {
            abort(403, 'এই পেজটি শুধুমাত্র সুপার এডমিনের জন্য।');
        }

        return $next($request);
    }
}
