<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Plateform;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AccessTokenController extends Controller
{
    public function create(Request $request): JsonResponse
    {
        try {
            $origin = $request->header('X-GI-Pateform-Origin');

            if ($origin !== null && $origin !== '') {
                $allowedOrigins = config('constants.ALLOWED_ORIGINS', []);
                $plateformsName = config('constants.PLATEFORMS_NAME', []);

                if (in_array($origin, $allowedOrigins, true)) {
                    $token = Str::random(60);
                    $plateform = Plateform::where('origin', $origin)->first();

                    if ($plateform === null) {
                        $plateform = Plateform::create([
                            'name' => $plateformsName[$origin],
                            'origin' => $origin,
                        ]);
                    }

                    $plateform->api_token = $token;
                    $plateform->token_created_at = now();
                    $plateform->save();

                    return response()->json([
                        'message' => 'Success',
                        'token' => $token,
                    ], 200);
                }
            }

            return response()->json([
                'message' => 'Unauthorized',
            ], 403);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 200);
        }
    }
}
