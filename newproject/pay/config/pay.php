<?php

return [
    'phone_force_bj_prefix'   => filter_var(env('PAY_PHONE_FORCE_BJ_PREFIX', true), FILTER_VALIDATE_BOOLEAN),
    'default_platform_origin' => env('PAY_DEFAULT_PLATFORM_ORIGIN', 'pay.generalinvasion.com'),
    'default_platform_name'   => env('PAY_DEFAULT_PLATFORM_NAME', 'GENERAL INVASION SARL'),
];
