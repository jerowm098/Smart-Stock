<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountSetupComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $allowedRoutes = ['account.complete-setup', 'api.auth.logout'];

        if ($user?->password_setup_pending && ! in_array($request->route()?->getName(), $allowedRoutes, true)) {
            return response()->json([
                'message' => 'Set your password before accessing the application.',
            ], 423);
        }

        return $next($request);
    }
}