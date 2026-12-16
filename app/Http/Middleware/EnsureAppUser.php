<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** App routes: an active rider/driver signed in with an app token (not an admin). */
class EnsureAppUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->isActive() || $user->isAdmin()) {
            $user?->currentAccessToken()?->delete();

            return response()->json(['message' => 'Please sign in again. / Tafadhali ingia tena.'], 401);
        }

        return $next($request);
    }
}
