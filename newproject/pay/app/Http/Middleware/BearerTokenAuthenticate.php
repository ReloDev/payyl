<?php

namespace App\Http\Middleware;

use App\Models\Plateform;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class BearerTokenAuthenticate
{
    public static function resolvePlateform(Request $request): ?Plateform
    {
        $token = $request->bearerToken();
        $plateform = ($token === null || $token === '')
            ? null
            : Plateform::where('api_token', $token)->first();

        Log::info('getRequestPlateform', [
            'request' => [
                'method' => $request->method(),
                'url' => $request->fullUrl(),
                'headers' => $request->headers->all(),
                'body' => $request->all(),
            ],
            'bearer_token' => $token,
            'plateform' => $plateform,
        ]);

        return $plateform;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (self::resolvePlateform($request) !== null) {
            return $next($request);
        }

        return response()->json(['message' => 'Unauthenticated'], 403);
    }
}
