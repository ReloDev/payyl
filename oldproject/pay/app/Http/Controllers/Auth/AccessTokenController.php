<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Plateform;
use Illuminate\Support\Str;
use DateTime;

class AccessTokenController extends Controller
{
    /**
     * Create an access token
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function create(Request $request)
    {
        try {
            $origin = $request->header('X-GI-Pateform-Origin');


            if($origin != null){

                $allowed_origins = config('constants.ALLOWED_ORIGINS');
                $plateforms_name = config('constants.PLATEFORMS_NAME');

                if(in_array($origin,$allowed_origins)){
                    $token = Str::random(60);
                    $plateform = Plateform::where('origin',$origin)->first();
                    if($plateform == null){
                        $plateform =  Plateform::create(
                            [
                                "name" => $plateforms_name[$origin],
                                "origin" => $origin,
                            ]
                        );
                    }

                    $plateform->api_token = $token;
                    $plateform->token_created_at = new DateTime;
                    $plateform->save();

                    return response()->json([
                        "message" => "Success",
                        "token" => $token
                    ], 200);
                }

            }

            return response()->json([
                'message' => 'Unauthorized'
            ], 403);

        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 200);
        }
    }
}
