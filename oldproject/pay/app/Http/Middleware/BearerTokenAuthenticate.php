<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\Plateform;

class BearerTokenAuthenticate
{
    public function handle($request, Closure $next)
    {
        $token = $request->bearerToken();
        $plateform = Plateform::where('api_token', $token)->first();

        if ($plateform != null) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Unauthenticated'
        ], 403);
    }
}
