<?php

return [
    'ALLOWED_ORIGINS' => [
        "youpilab.com/components",
        "youpilab.com/components/backoffice",
        "youpihost.com",
        "http://localhost:3001",
        "http://localhost:3001/",
        "http://localhost:8000",
        "http://localhost:8000/",
    ],

    'PLATEFORMS_NAME' => [
        "youpilab.com/components"            => "YoupiLab Components",
        "youpilab.com/components/backoffice" => "YoupiLab Components Backoffice",
        "pay.generalinvasion.com"            => "GENERAL INVASION SARL",
        "youpihost.com"                      => "Youpihost",
        "http://localhost:3001"              => "Localhost 3001 (Test)",
        "http://localhost:3001/"             => "Localhost 3001 (Test)",
        "http://localhost:8000"              => "Localhost 8000 (Test)",
        "http://localhost:8000/"             => "Localhost 8000 (Test)",
    ],

    'PLATEFORMS_SLUG' => [
        "youpilab-components" => "YoupiLab Components",
        "youpilab-iot"        => "YoupiLab IoT",
        "youpilab-pay"        => "GENERAL INVASION SARL",
        "youpihost"           => "Youpihost",
    ],

    'PLATEFORMS_LOGOS' => [
        "youpilab.com/components"            => null,
        "youpilab.com/components/backoffice" => null,
    ],

    // La clé est volontairement mal orthographiée (PAYMENT_SEVICES), comme dans l'original.
    'PAYMENT_SEVICES' => [
        "mtn_momo_pay" => "MTN MOMO PAY",
        "feda_pay"     => "FEDAPAY",
    ],

    'TRANSACTION_TYPES' => [
        "request_payment"       => "REQUEST PAYMENT FROM USER",
        "create_payment_url"    => "CREATE PAYMENT URL",
        "check_payment_status"  => "CHECK PAYMENT STATUS",
        "check_account_balance" => "CHECK ACCOUNT BALANCE",
    ],

    'TRANSACTION_STATUS' => [
        "initialized" => "INITIALIZED",
        "created"     => "CREATED",
        "pending"     => "PENDING",
        "approuved"   => "APPROUVED",
        "success"     => "SUCCESS",
        "rejected"    => "REJECTED",
        "failed"      => "FAILED",
    ],
];
