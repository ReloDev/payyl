<?php

namespace App\Repositories;

use App\Models\Transaction;
use Ramsey\Uuid\Uuid;

class MTNMoMoRepository
{
    /* Initialisation de la classe
        et différentes méthodes contenant des clés
    */

    protected $base_url = "https://proxy.momoapi.mtn.com/collection/v1_0";
    protected $reference_id;
    private $user;
    private $key;
    private $Ocp;
    private $auth;

    private $callback_success_url = 'https://youpilab.com/components/backoffice/api/mtn_momo/request_pay_callback';

    private function ApiUser()
    {
        $apiUser = "466d1b57-bfef-47d6-897c-d9a36b49ab5e";
        return $apiUser;
    }

    private function ApiKey()
    {
        // $apiKey = "bf21f9cebe2c477db2322c1fe67f46fb";
        $apiKey = "2963a54a6b044189a0403ccba579a21f";
        return $apiKey;
    }

    private function Ocp_Apim_Subscription_Key()
    {
        $primary = "edb2ad8c18e24bf69db48dc391e30b2d";
        $secondary = "6d9c7eadccb448a897f48044e51dfe94";

        $keys = array($primary, $secondary);
        $i = rand(0, count($keys) - 1);
        return $keys[$i];
    }

    private function B64($apiUser, $apiKey)
    {
        $auth = $apiUser . ':' . $apiKey;

        $auth = base64_encode($auth);
        return $auth;
    }


    public function getPaymentServiceName()
    {
        $payment_services = config('constants.PAYMENT_SEVICES');
        return $payment_services["mtn_momo_pay"];
    }


    public function getTransactionType($key)
    {
        $transaction_types = config('constants.TRANSACTION_TYPES');
        return $transaction_types[$key];
    }


    public function getTransactionStatus($key)
    {
        $transaction_status = config('constants.TRANSACTION_STATUS');
        return $transaction_status[$key];
    }

    /* Fin initialisation de la classe
        et différentes méthodes contenant des clés
    */


    /* Helpers */



    public function getPaymentReference()
    {
        $reference_id = "";
        do {
            $reference_id = Uuid::uuid4()->toString();
        } while (in_array($reference_id, Transaction::all('reference')->toArray()));
        return $reference_id;
    }


    public function getPayRequestBody($amount,$uuid,$phoneNum){
        return "{\n    \"amount\": \"$amount\",\n    \"currency\": \"XOF\",\n    \"externalId\": \"$uuid\",\n    \"payer\": {\n      \"partyIdType\": \"MSISDN\",\n      \"partyId\": \"$phoneNum\"\n    },\n    \"payerMessage\": \"Transaction éffectuée\",\n    \"payeeNote\": \"Auth\"\n  }";
    }

    /* Fin Helpers */


    /* Constructeur */
    public function __construct()
    {
        $this->user = $this->ApiUser();
        $this->key = $this->ApiKey();
        $this->Ocp = $this->Ocp_Apim_Subscription_Key();

        $this->auth = $this->B64($this->user, $this->key);
    }
    /* Fin Constructeur */

    /* Interfaces controlleur */


    //request payment from user
    public function request_payment($payment_info,$origin,$response_type){
        try {

            $phoneNum = $payment_info["phone_number"];
            $amount = $payment_info["amount"];
            $reference = $payment_info["reference"];

            $result = $this->launchCallToRequestToPay($phoneNum,$amount,$reference);

            //dd($result);

            $responseCode = $result["code"];

            if($responseCode == 202){


                $data = $result;
                $data["origin"] = $origin;
                $data["initial_reference"] =  $result["reference"];
                $data["amount"] = "".$amount."";
                $data["phone_number"] = "".$phoneNum."";
                $data["service"] = $this->getPaymentServiceName();
                $data["type"] = $this->getTransactionType("request_payment");
                $data["status"] = $this->getTransactionStatus("initialized");

                if(array_key_exists("callback_url",$payment_info)){
                    $data["callback_url"] = $payment_info["callback_url"];
                }
                if(array_key_exists("comment",$payment_info)){
                    $data["comment"] = $payment_info["comment"];
                }
                if(array_key_exists("customer_email",$payment_info)){
                    $data["customer_email"] = $payment_info["customer_email"];
                }

                Transaction::create($data);


                if($response_type == "json"){
                    return response()->json([
                        "message" => "Transaction initialisée",
                        "reference" => $result["reference"],
                        "request" => $result["request"],
                        "response" => $result["response"],
                        "code" => $result["code"],
                    ], 200);
                }

                //Everything went well
                return [];


            }else{
                if($response_type == "json"){

                    return response()->json([
                        "message" => "Transaction non initialisée ",
                        "result" => $result,

                    ], 500);
                }

                return $result;
            }


        } catch (\Throwable $th) {
            if($response_type == "json"){
                return response()->json([
                    'message' => $th->getMessage(),
                ], 500);
            }
            return [
                "error" => $th->getMessage()
            ];
        }
    }


    //check payment status
    public function check_payment_status($reference,$origin,$response_type){
        try {

            $transaction = Transaction::orderBy('created_at','desc')->where('initial_reference',$reference)->first();

            if($transaction != null){

                if ($transaction->request != null && $transaction->request != "" && $transaction->request != "{}") {
                    $reference = $transaction->reference;
                    $result = $this->launchCallToPaymentStatus($reference);
                    $status = null;

                    if(array_key_exists("status",$result)){
                        $status = $result["status"];
                    }

                    if($status != null){

                        $data = $result;
                        $data["origin"] = $origin;
                        $data["service"] = $this->getPaymentServiceName();
                        $data["reference"] = $this->getPaymentReference();
                        $data["phone_number"] = $transaction->phone_number;
                        $data["type"] = $this->getTransactionType("check_payment_status");
                        $data["status"] = $this->getTransactionStatus("success");


                        Transaction::create($data);

                        if($response_type == "json"){
                            return response()->json([
                                "message" => "Transaction trouvée",
                                "status" =>  $status,
                            ], 200);
                        }
                        return [
                            "status" => $status,
                        ];
                    }

                    if($response_type == "json"){
                        return response()->json([
                            "message" => "Status inconnu",
                            "status" =>  $status,
                        ], 500);
                    }

                    return [
                        "error" => "Status inconnu",
                        "status" => $result,
                    ];
                }


                if($response_type == "json"){
                    return response()->json([
                        'message' => "Transaction non initialisée",
                    ], 500);
                }

                return [
                    "error" => "Transaction non initialisée",
                ];

            }

            if($response_type == "json"){
                return response()->json([
                    'message' => "Transaction inexistante",
                ], 500);
            }

            return [
                "error" => "Transaction inexistante"
            ];

        } catch (\Throwable $th) {

            if($response_type == "json"){
                return response()->json([
                    'message' => $th->getMessage(),
                ], 500);
            }

            return [
                "error" => $th->getMessage()
            ];
        }
    }


    // payment status api
    public function payment_status($reference,$origin){
        return $this->check_payment_status($reference,$origin,"json");
    }



     // payment status direct
     public function payment_status_direct($reference,$origin){
        return $this->check_payment_status($reference,$origin,"array");
    }


    // account balance
    public function account_balance($origin){
        try {


            $result = $this->launchCallToAccountBalance();

            $data =  $result;
            $data["origin"] = $origin;
            $data["service"] = $this->getPaymentServiceName();
            $data["type"] = $this->getTransactionType("check_account_balance");
            $data["status"] = $this->getTransactionStatus("success");
            $data["phone_number"] = "";

            $transaction = Transaction::create($data);

            return response()->json([
                "message" => "Transaction effectuée",
                "balance" => $result["balance"]
            ], 200);

        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }




    /* Fin Interfaces controlleur */



    /* Méthodes dédiées au requêtes */
    public function launchCallToRequestToPay($phoneNum, $amount,$reference_id)
    {
        $token = $this->AccessToken($this->auth, $this->Ocp);
        extract($token);

        $jsonArr = $this->RequestToPay($phoneNum, $amount, $reference_id, $access_token, $this->Ocp);
        $jsonArr['reference'] = $reference_id;
        return $jsonArr;
    }

    public function launchCallToPaymentStatus($reference_id)
    {
        $token = $this->AccessToken($this->auth, $this->Ocp);
        extract($token);

        $jsonArr = $this->PaymentStatus($reference_id, $access_token, $this->Ocp);
        return $jsonArr;
    }




    public function launchCallToAccountBalance()
    {
        $token = $this->AccessToken($this->auth, $this->Ocp);
        extract($token);

        $result = $this->AccountBalance($access_token, $this->Ocp);
        return $result;
    }
    /* Fin Méthodes dédiées au requêtes */




    /* Méthodes dédiées aux requêtes brutes */
    //ACCESS TOKEN
    protected function AccessToken($auth, $Ocp)
    {
        $token = curl_init();
        curl_setopt($token, CURLOPT_URL, 'https://proxy.momoapi.mtn.com/collection/token/');
        curl_setopt($token, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($token, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($token, CURLOPT_HTTPHEADER, [
            "Authorization: Basic {$auth}",
            "Ocp-Apim-Subscription-Key: {$Ocp}",
            "Content-Type: application/x-www-form-urlencoded",
        ]);
        curl_setopt($token, CURLOPT_POSTFIELDS, '');
        curl_setopt($token, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($token, CURLOPT_SSL_VERIFYPEER, false); //ADD


        $response = curl_exec($token);
        $code = curl_getinfo($token, CURLINFO_HTTP_CODE);

        curl_close($token);
        return json_decode($response, true);
    }

    //REQUEST TO PAY
    protected function RequestToPay($phoneNum, $amount, $uuid, $access_token, $Ocp)
    {
        //mtn api doesn't support the '+' and '' symbols
        $phoneNum = str_replace("+","",$phoneNum);
        $phoneNum = str_replace(" ","",$phoneNum);


        $url = $this->base_url. "/requesttopay";

        $sent = $this->getPayRequestBody($amount,$uuid,$phoneNum);
        $pay = curl_init();
        curl_setopt($pay, CURLOPT_URL, $url);
        curl_setopt($pay, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($pay, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($pay, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer {$access_token}",
            "X-Reference-Id: {$uuid}",
            "X-Callback-Url: {$this->callback_success_url}",
            "X-Target-Environment: mtnbenin",
            "Content-Type: application/json",
            "Ocp-Apim-Subscription-Key: {$Ocp}",
        ]);
        curl_setopt($pay, CURLOPT_POSTFIELDS, $sent);
        curl_setopt($pay, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($pay, CURLOPT_SSL_VERIFYPEER, false); //ADD
        curl_setopt($pay, CURLOPT_TIMEOUT, 50);


        $response = curl_exec($pay);
        if ($response === false) {
            $response = curl_error($pay);
        }

        $code = curl_getinfo($pay, CURLINFO_HTTP_CODE);

        curl_close($pay);
        return [
            'code' => $code,
            'response' => $response,
            'request' => $sent,
        ];
    }


    // PAYMENT STATUS
    protected function PaymentStatus($uuid, $access_token, $Ocp)
    {
        $url = $this->base_url. "/requesttopay/{$uuid}";
        $status = curl_init();
        curl_setopt($status, CURLOPT_URL, $url);
        curl_setopt($status, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($status, CURLOPT_CUSTOMREQUEST, 'GET');
        curl_setopt($status, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer {$access_token}",
            "X-Target-Environment: mtnbenin",
            "Ocp-Apim-Subscription-Key: {$Ocp}",
        ]);
        curl_setopt($status, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($status, CURLOPT_SSL_VERIFYPEER, false); //ADD


        $response = curl_exec($status);
        $data = json_decode($response, true);

        return [
            'request' => "{}",
            'response' => $response,
            'status' => $data["status"]
        ];
    }


// ACCOUNT BALANCE
    function AccountBalance($access_token, $Ocp)
    {
        $url = $this->base_url. "/account/balance";
        $balance = curl_init();
        curl_setopt($balance, CURLOPT_URL, $url);
        curl_setopt($balance, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($balance, CURLOPT_CUSTOMREQUEST, 'GET');
        curl_setopt($balance, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer {$access_token}",
            "X-Target-Environment: mtnbenin",
            "Cache-Control: no-cache",
            "Ocp-Apim-Subscription-Key: {$Ocp}",
        ]);
        curl_setopt($balance, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($balance, CURLOPT_SSL_VERIFYPEER, false); //ADD


        $response = curl_exec($balance);

        curl_close($balance);
        $data = json_decode($response, true);
        extract($data);
        return [
            'request' => "{}",
            'response' => $response,
            'balance' => "$availableBalance $currency",
        ];
    }
    /* Fin Méthodes dédiées aux requêtes brutes */
}
