<?php

namespace App\Repositories;

use App\Models\Transaction;
use App\Models\FedapayCustomer;
use Ramsey\Uuid\Uuid;

class FedaPayRepository
{
    //protected $public_key = "pk_sandbox_IIymW6DT5NwCJPYHfR65vfMk";
    //protected $secret_key =   "sk_sandbox_brhhNtf86pB63MvFgR9oZ5aI";
    protected $secret_key =   "sk_live_jUGJPmz-_u17EQMaK8FmvVct";//"sk_live_jUGJPmz-_u17EQMaK8FmvVct";

    /*
    Helpers
    */


    public function getPaymentServiceName()
    {
        $payment_services = config('constants.PAYMENT_SEVICES');
        return $payment_services["feda_pay"];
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

    public function getPaymentReference()
    {
        $reference_id = "";
        do {
            $reference_id = Uuid::uuid4()->toString();
        } while (in_array($reference_id, Transaction::all('reference')->toArray()));
        return $reference_id;
    }

     /*
    Helpers end
    */

    public function config(){

        \FedaPay\FedaPay::setApiKey($this->secret_key);

        /* Specify whether you want to run your query in test or live mode */
        \FedaPay\FedaPay::setEnvironment('live'); //or setEnvironment('live'); sandbox

    }

    public function create_customer($data){

        $this->config();

        $customer_data = array(
            "firstname" => $data['firstname'],
            "lastname" => $data['lastname'],
            "email" => $data['email'],
            "phone_number" => [
              "number" => $data['number'],
              "country" => isset($data['country']) ? $data['country'] : 'bj' // 'bj' Benin code
            ]
        );

        $response = \FedaPay\Customer::all();

        $total_customers_count = $response->meta->total_count;

        $response = \FedaPay\Customer::all(['per_page' => $total_customers_count]);
        $customers = $response->customers;

        $existings = [];
        foreach ($customers as $key => $one) {
            if($one->email == $data['email']){
                $existings[] = $one->id;
            }
        }

        if(count($existings) > 0){
            $to_keep = $existings[0];
            $customer = $this->update_customer($to_keep,$customer_data);
            return $customer;
        }


       $customer = \FedaPay\Customer::create($customer_data);

        return $customer;
    }


    public function update_customer($id,$new_data){

        $this->config();

        $customer = \FedaPay\Customer::update($id,$new_data);
        return $customer;
    }

    public function create_transaction($data,$customer_id){

        $this->config();

        $transaction = \FedaPay\Transaction::create([
            'description' => $data['description'],
            'amount' => $data['amount'],
            'currency' => isset($data['currency'])? $data['currency'] : ['iso' => 'XOF'],
            'callback_url' => $data['callback_url'],
            'mode' => $data['mode'],
            'customer' => ['id' => $customer_id]
          ]);

        return $transaction;
    }

    public function get_customer_info($feda_customer_id){

        $info = [];
        $customer = FedapayCustomer::where("feda_id",$feda_customer_id)->first();
        if($customer != null){
            $info = [
            "number" => $customer->number,
            "country" => $customer->country,
            "firstname" => $customer->firstname,
            "lastname" => $customer->lastname,
            "email" => $customer->email,
            ];
        }
        return $info;
    }

    public function transaction_url($transaction){
        $this->config();
        
        $feda_tr = null;
        if($transaction->feda_transaction_id){
            $feda_tr = \FedaPay\Transaction::retrieve($transaction->feda_transaction_id);
        }

        if ($feda_tr == null) {
            $feda_tr = $this->create_transaction([
                "description" => $transaction->reference,
                'amount' => intval($transaction->amount),
                'currency' => $transaction->feda_currency_json ? (array) json_decode($transaction->feda_currency_json) : ['iso' => 'XOF'],
                'callback_url' => $transaction->callback_url,
                'mode' => $transaction->feda_payment_mode?? "mtn_open",
            ],$transaction->feda_customer_id);
        }

        return $feda_tr->generateToken()->url;

    }


    public function store_transaction_and_customer($data,$is_fedapay=true){

        $this->config();
        $has_customer_info = isset($data["customer_info"]) && is_array($data["customer_info"]) && array_key_exists("email",$data["customer_info"]) && array_key_exists("firstname",$data["customer_info"]) && array_key_exists("lastname",$data["customer_info"]);
        $customer = null;
        

        if($has_customer_info){

            $customer_info =  $data["customer_info"];
            if(!isset($customer_info["number"])){
                $customer_info["number"] = $data["phone_number"];
            }
            $customer_email = $customer_info['email'];

            if(!isset($customer_info['country'])){
                $customer_info['country'] = 'bj';
            }

            $customer = FedapayCustomer::where('email',$customer_email)->first();

            $feda_customer = null;
            if($customer == null){
                $customer = FedapayCustomer::create($customer_info);
                $feda_customer = $this->create_customer($customer_info);

                $customer->feda_id = $feda_customer->id;
                $customer->save();
            }


            //dd($customer,$feda_customer);

            if($customer->feda_id == null){
                $feda_customer = $this->create_customer($customer_info);
                $customer->feda_id = $feda_customer->id;
                $customer->save();
            }

            $new_customer_info = [];

            if($customer->firstname != $customer_info['firstname']){
                $new_customer_info["firstname"] = $customer_info['firstname'];
            }
            if($customer->lastname != $customer_info['lastname']){
                $new_customer_info["lastname"] = $customer_info['lastname'];
            }
            if($customer->email != $customer_info['email']){
                $new_customer_info["email"] = $customer_info['email'];
            }

            $new_feda_customer_info = $new_customer_info;

            if($customer->number != $customer_info['number']){
                $new_customer_info["number"] = $customer_info['number'];
                $new_feda_customer_info["phone_number"] = [
                    "number" => $customer_info['number']
                ];

            }
            if($customer->country != $customer_info['country']){
                $new_customer_info["country"] = $customer_info['country'];
                if(!array_key_exists("phone_number",$new_feda_customer_info)){
                    $new_feda_customer_info["phone_number"] = [];
                }
                $new_feda_customer_info["phone_number"]["country"] = $customer_info['country'];
            }

            if(count($new_customer_info) > 0){
                $customer->update($new_customer_info);
                $this->update_customer($customer->feda_id,$new_feda_customer_info);
            }
            
        }

        if ($is_fedapay && isset($data['mode'])) {
            $transaction_info = [
                "description" => $data['reference'],
                'amount' => intval($data['amount']),
                'currency' => isset($data['currency'])? $data['currency'] : ['iso' => 'XOF'],
                'callback_url' => isset($data['callback_url'])? $data['callback_url'] : null,
                'mode' => $data['mode'],
            ];

            $feda_transaction = $this->create_transaction($transaction_info,$customer->feda_id);

            $redirect_url = null;
            if(str_contains($data['mode'],"other")){ //payment avec redirection
                $redirect_url = $feda_transaction->generateToken()->url;
            }

            return [
                'feda_transaction' => $feda_transaction->id,
                'feda_customer' => $customer->feda_id,
                'redirect_url' => $redirect_url,
            ];
        }else{
            return  [
                'feda_transaction' => null,
                'feda_customer' => $customer ? $customer->feda_id : null,
                'redirect_url' => null,
            ];
        }
    }

    //request payment from user
    public function request_payment($payment_info,$origin,$response_type){


        try {
            $this->config();

            $customer_info =  $payment_info["customer_info"];
            $customer_email = $customer_info['email'];

            if(!isset($customer_info['country'])){
                $customer_info['country'] = 'bj';
            }

            $customer = FedapayCustomer::where('email',$customer_email)->first();


            if($customer == null){
                $customer = FedapayCustomer::create($customer_info);
                $feda_customer = $this->create_customer($customer_info);

                $customer->feda_id = $feda_customer->id;
                $customer->save();
            }

            if($customer->feda_id == null){
                $feda_customer = $this->create_customer($customer_info);

                $customer->feda_id = $feda_customer->id;
                $customer->save();
            }


            if($customer->country != $customer_info['country'] || $customer->number != $customer_info['number'] || $customer->country != $customer_info['country']){
                $customer->number = $customer_info['number'];
                $customer->country = $customer_info['country'];
                $customer->save();

                $this->update_customer($customer->feda_id,[
                    "phone_number" => [
                        "number" => $customer_info['number'],
                        "country" => $customer_info['country'],
                    ]
                ]);

            }

            $transaction_info = [
                "description" => $payment_info['reference'],
                'amount' => intval($payment_info['amount']),
                'currency' => isset($payment_info['currency'])? $payment_info['currency'] : ['iso' => 'XOF'],
                'callback_url' => isset($payment_info['callback_url'])? $payment_info['callback_url'] : null,
                'mode' => $payment_info['mode'],
            ];

            $response = \FedaPay\Customer::retrieve($customer->feda_id);
            $feda_transaction = $this->create_transaction($transaction_info,$customer->feda_id);

            $token = $feda_transaction->generateToken()->token;
            $mode = $transaction_info["mode"]; // 'mtn_open', 'moov', 'mtn_ci', 'moov_tg'
            $phonenumber =  [
                "phonenumber" => $customer_info['number'],
                "country" => $customer_info['country'],
            ];

            $result =  $feda_transaction->sendNowWithToken($mode, $token, $phonenumber);
            if($result == null){
                $result = '{}';
            }



            $sent = [
                "mode" => $mode,
                "token" => $token,
                "phonenumber" => $phonenumber,
                "method" => "Transaction::sendNowWithToken",
                "transaction_details" => $feda_transaction,
            ];

            $data = [];

            $data["request"] = ''.json_encode($sent);
            $data["response"] = ''.json_encode($result);
            $data["reference"] = $payment_info['reference'];
            $data["initial_reference"] = $payment_info['reference'];

            if(array_key_exists("callback_url",$payment_info)){
                $data["callback_url"] = $payment_info["callback_url"];
            }

            if(array_key_exists("customer_email",$payment_info)){
                $data["customer_email"] = $payment_info["customer_email"];
            }

            $data["feda_transaction_id"] = $feda_transaction->id;
            $data["feda_customer_id"] = $customer->feda_id;
            $data["feda_payment_mode"] = $mode;

            $data["origin"] = $origin;
            $data["amount"] = $payment_info['amount'];
            $data["phone_number"] = $payment_info["phone_number"];
            $data["service"] = $this->getPaymentServiceName();
            $data["type"] = $this->getTransactionType("request_payment");
            $data["status"] = $this->getTransactionStatus("initialized");


            /* $transaction = Transaction::where("reference",$payment_info['reference'])->first();
            if($transaction == null){
                Transaction::create($data);
            }else{
                $transaction->update([$data]);
            } */


            Transaction::create($data);

           //dd($data["response"]);

            if($response_type == "json"){

                return response()->json([
                    "message" => "Transaction initialisée",
                    "reference" => $data["reference"],
                    "request" => $data["request"],
                    "response" => $data["response"],
                    "code" => 0,
                ], 200);
            }


            //Everything went well
            return [];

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

            $this->config();


            $transaction = Transaction::orderBy('created_at','desc')->where('initial_reference',$reference)->first();

            if($transaction != null){

                if($transaction->feda_transaction_id != null){

                        $feda_transaction = \FedaPay\Transaction::retrieve($transaction->feda_transaction_id);

                        if($feda_transaction != null){

                            $status = null;

                            $feda_transaction_status = $feda_transaction->status;

                            //adapt status
                            //possible values : pending |  approved | declined | canceled | refunded | transferred

                            if($feda_transaction_status == "pending"){
                                $status = "PENDING";
                            }elseif (in_array($feda_transaction_status,["approved","refunded","transferred"])) {
                                $status = "SUCCESSFUL";
                            }elseif (in_array($feda_transaction_status,["declined","canceled"])) {
                                $status = "FAILED";
                            }

                            if($status != null){

                                $data = [];
                                $data["origin"] = $origin;
                                $data["service"] = $this->getPaymentServiceName();
                                $data["reference"] = $this->getPaymentReference();
                                $data["phone_number"] = $transaction->phone_number;
                                $data["type"] = $this->getTransactionType("check_payment_status");
                                $data["status"] = $this->getTransactionStatus("success");

                                $sent = [
                                    "id" => $transaction->feda_transaction_id,
                                    "method" => "Transaction::retrieve",
                                ];

                                $data["request"] = ''.json_encode($sent);
                                $data["response"] = ''.json_encode($feda_transaction);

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
                            "status" => $status,
                        ];
                    }
                }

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

            $this->config();

            $response = \FedaPay\Balance::all();
            $balances = $response->balances;

            $total_balance = 0;
            foreach ($balances as $key => $one) {
                $total_balance+= $one->amount;
            }

            return response()->json([
                "message" => "Transaction effectuée",
                "balance" => $total_balance,
                "balances" => $balances,
            ], 200);

        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

}
