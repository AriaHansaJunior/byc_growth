<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class DenyAdminOnUserRoutes
{
    /**
     * Strictly prevent an active Admin Portal session from accessing
     * public/user website pages so admin sessions never leak into user views.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('admin')->check()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'message' => 'Admin session is active. Please sign out from the Admin Portal before accessing user pages.',
                ], 403);
            }

            $intendedPath = $request->getRequestUri();
            if (!str_starts_with($intendedPath, '/') || str_starts_with($intendedPath, '//')) {
                $intendedPath = '/';
            }

            return response()->view('errors.admin-session-active', [
                'admin' => Auth::guard('admin')->user(),
                'intendedPath' => $intendedPath,
            ], 403);
        }

        return $next($request);
    }
}
