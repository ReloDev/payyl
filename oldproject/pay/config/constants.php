<?php

//To store constant shared by the app

//Created by AWOLOSSOU Albéric on November 26th 2024

return [

    /*
    |--------------------------------------------------------------------------
    | ALLOWED ORIGINS
    |--------------------------------------------------------------------------
    |
    | These are the allowed origin to use this plateform
    |
    */


    'ALLOWED_ORIGINS' => [
        "youpilab.com/components",
        "youpilab.com/components/backoffice",
        "youpihost.com",
    ],

    /*
    |--------------------------------------------------------------------------
    | PLATEFORMS NAME
    |--------------------------------------------------------------------------
    |
    | These are the allowed origin plateform name
    |
    */

    'PLATEFORMS_NAME' => [
        "youpilab.com/components" => "YoupiLab Components",
        "youpilab.com/components/backoffice" => "YoupiLab Components Backoffice",
        "pay.generalinvasion.com" => "GENERAL INVASION SARL",
      	"youpihost.com" => "Youpihost",
    ],

     /*
    |--------------------------------------------------------------------------
    | PLATEFORMS SLUGS
    |--------------------------------------------------------------------------
    |
    | These are the allowed origin plateform slugs
    |
    */

    'PLATEFORMS_SLUG' => [
        "youpilab-components" => "YoupiLab Components",
        "youpilab-iot" => "YoupiLab IoT",
        "youpilab-pay" => "GENERAL INVASION SARL",
      	"youpihost" => "Youpihost",
    ],

    /*
    |--------------------------------------------------------------------------
    | PLATEFORMS LOGO
    |--------------------------------------------------------------------------
    |
    | These are the allowed origin plateform logos
    |
    */

    'PLATEFORMS_LOGOS' => [
        "youpilab.com/components" => null, //default
        "youpilab.com/components/backoffice" => null, //default
    ],

     /*
    |--------------------------------------------------------------------------
    | PAYMENT SEVICES
    |--------------------------------------------------------------------------
    |
    | These are the payment services used
    |
    */

    'PAYMENT_SEVICES' => [
        "mtn_momo_pay" => "MTN MOMO PAY",
        "feda_pay" => "FEDAPAY",
    ],


      /*
    |--------------------------------------------------------------------------
    | TRANSACTION TYPEs
    |--------------------------------------------------------------------------
    |
    | These are the possible transactions type
    |
    */

    'TRANSACTION_TYPES' => [
        "request_payment" => "REQUEST PAYMENT FROM USER",
        "create_payment_url" => "CREATE PAYMENT URL",
        "check_payment_status" => "CHECK PAYMENT STATUS",
        "check_account_balance" => "CHECK ACCOUNT BALANCE",
    ],

     /*
    |--------------------------------------------------------------------------
    | TRANSACTION STATUS
    |--------------------------------------------------------------------------
    |
    | These are the possible transactions status
    |
    */

    'TRANSACTION_STATUS' => [
        "initialized" => "INITIALIZED",
        "created" => "CREATED",
        "pending" => "PENDING",
        "approuved" => "APPROUVED",
        "success" => "SUCCESS",
        "rejected" => "REJECTED",
        "failed" => "FAILED",
    ],


];
