<?php

namespace App\Http\Middleware;

use App\Models\Plateform;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BearerTokenAuthenticate
{
    public static function resolvePlateform(Request $request): ?Plateform
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            return null;
        }

        return Plateform::where('api_token', $token)->first();
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (self::resolvePlateform($request) !== null) {
            return $next($request);
        }

        return response()->json(['message' => 'Unauthenticated'], 403);
    }
}
