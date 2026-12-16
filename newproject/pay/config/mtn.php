<?php

return [
    'base_url'                   => env('MTN_BASE_URL', 'https://proxy.momoapi.mtn.com/collection'),
    'target_environment'         => env('MTN_TARGET_ENVIRONMENT', 'mtnbenin'),
    'api_user'                   => env('MTN_API_USER'),
    'api_key'                    => env('MTN_API_KEY'),
    'subscription_key_primary'   => env('MTN_SUBSCRIPTION_KEY_PRIMARY'),
    'subscription_key_secondary' => env('MTN_SUBSCRIPTION_KEY_SECONDARY'),
    'callback_url'               => env('MTN_CALLBACK_URL'),
];
