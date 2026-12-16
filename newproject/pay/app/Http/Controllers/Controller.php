<?php

namespace App\Http\Controllers;

use App\Http\Middleware\BearerTokenAuthenticate;
use App\Models\Plateform;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function getRequestPlateform(Request $request): ?Plateform
    {
        return BearerTokenAuthenticate::resolvePlateform($request);
    }
}
