<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Mail\TransactionStatusMail;
use App\Models\Plateform;
use App\Models\Transaction;
use App\Repositories\FedaPayRepository;
use App\Repositories\MTNMoMoRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;

class TransactionController extends Controller
{

    protected $mtnMomoRepository;
    protected $fedaPayRepository;



    public $all_fedapay_modes = [
        "bj" => [
            "mtn_open" => "MTN",
            "moov" => "MOOV",
            "other_celtiis" => "CELTIIS",
            "other_bmo" => "BMO",
            "other_coris_money" => "CORIS MONEY",
        ],
        "tg" => [
            "moov_tg" => "MOOV",
            "togocel" => "TOGOCEL"
        ],
        "ne" => [
            "airtel_ne" => "AIRTEL"
        ],
        "ci" => [
            "mtn_ci" => "MTN",
            "other_moov" => "MOOV",
            "other_wave" => "WAVE",
            "other_orange" => "ORANGE",
        ],
        "sn" => [
            "free" => "Free Sénégal",
            "other_wave" => "WAVE",
            "other_orange" => "ORANGE",
        ],
        "gn" => [
            "mtn_open_gn" => "MTN"
        ],
        "bf" => [
            "other_moov" => "MOOV",
            "other_orange" => "ORANGE",
        ],
        "ml" => [
            "other_orange" => "ORANGE",
        ],
        "other_country" => [
            "other_mode" => "Visa/MasterCard",
        ],

    ];

        /* "airtel" => "AIRTEL",
        "togocel" => "TOGOCEL",
        "free" => "Free Sénégal", */
        // "sbin" => "Celtiis",
    public $countries = [
        'bj'=>"Bénin",
        'tg'=>"Togo",
        'ne'=>"Niger",
        'ci'=>"Côte d'Ivoire",
        'sn'=>"Sénégal",
        'gn'=>"Guinée",
        'ml'=>"Mali",
        'bf'=>"Burkina Faso",
        'other_country'=>"Autre",
    ];

    protected $fedapay_modes = [
        "moov" => "MOOV",
        "mtn_open" => "MTN",
        // "sbin" => "Celtiis",
    ];

    public function __construct()
    {
        $this->mtnMomoRepository = new MTNMoMoRepository;
        $this->fedaPayRepository = new FedaPayRepository;
    }

    public function getRequestPlateform($request){
        $token = $request->bearerToken();
        $plateform = Plateform::where('api_token', $token)->first();

        Log::info("getRequestPlateform", [
            'request' => [
                'method' => $request->method(),
                'url' => $request->fullUrl(),
                'headers' => $request->headers->all(),
                'body' => $request->all(),
            ],
            'bearer_token' => $token,
            'plateform' => $plateform,
        ]);

        return $plateform;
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




     /**
     * Store Just the transaction
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function store_transaction_only(Request $request){
        try {


            $plateform = $this->getRequestPlateform($request);
            if ($plateform == null) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 403);

            }


            $inputs = $request->all();
            $service = isset($inputs["payment_service"]) ? $inputs["payment_service"] : null;
            $payment_services = config('constants.PAYMENT_SEVICES');

            $service_exist = false;
            foreach ($payment_services as $key => $one) {
                if($one == $service){
                    $service_exist = true;
                    break;
                }
            }

            if($service && !$service_exist){
                return response()->json([
                    'message' => "Payment Service ".$service." not found ",
                    'allowed_are' => $payment_services,
                ], 500);
            }

            if(!$service){
                $service = $payment_services["feda_pay"];
            }


            $payment_info = $inputs["payment_info"];

            $reference = $payment_info["reference"];
            $transaction = Transaction::where("reference",$reference)->first();
            $redirect_url = null;
            if($transaction == null){
                $data = [];
                $is_fedapay = $service == $payment_services["feda_pay"];

                //store customer and transaction if fedapay


                $details = $this->fedaPayRepository->store_transaction_and_customer($payment_info,$is_fedapay);

                //dd($details);
                if($details != null){
                    $data["feda_transaction_id"] = $details['feda_transaction'];
                    $data["feda_customer_id"] = $details['feda_customer'];
                    $redirect_url = $details['redirect_url'];
                }

                $data["reference"] = $reference;
                $data["initial_reference"] = $reference;
                $data["origin"] = $plateform->origin;
                $data["service"] = $service;
                $data["type"] = $this->getTransactionType("create_payment_url");
                $data["status"] = $this->getTransactionStatus("pending");
                $data["phone_number"] = $payment_info["phone_number"];
                $data["amount"] = "".$payment_info["amount"]."";
                if(isset($payment_info["mode"])){
                    $data["feda_payment_mode"] = "".$payment_info["mode"]."";
                }

                $data["response"] = "";
                $data["request"] = "";

                if(array_key_exists("callback_url",$payment_info)){
                    $data["callback_url"] = $payment_info["callback_url"];
                }else{
                    $data["callback_url"] = "TRANSACTION STATUS :status";
                }

                $transaction = Transaction::create($data);

            }

            if($redirect_url == null){
                $redirect_url = route('entry_point',['reference' => $reference]);
            }

            return response()->json([
                'message' => "Transaction created",
                "transaction" => $transaction,
                "redirect_url" => $redirect_url,
            ], 200);

        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }


    /**
     * Request payment from a user
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function request_payment(Request $request){


        $plateform = $this->getRequestPlateform($request);
        if ($plateform == null) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 403);

        }


        $inputs = $request->all();
        $service = $inputs["payment_service"];
        $payment_services = config('constants.PAYMENT_SEVICES');

        //MTN MOMO PAY
        if($service == $payment_services["mtn_momo_pay"]){

            return $this->mtnMomoRepository->request_payment($inputs["payment_info"],$plateform->origin,"json");
        }

         //FEDAPAY
        if($service == $payment_services["feda_pay"]){

            if (isset($inputs["payment_info"]["amount"])) {
                if ($inputs["payment_info"]["amount"] < 100 ){
                    return response()->json([
                        'message' => "Veuillez choisir un montant superieur a 100"
                    ], 500);
                }
            }
            return $this->fedaPayRepository->request_payment($inputs["payment_info"],$plateform->origin,"json");
        }

        return response()->json([
            'message' => "Payment Service ".$service." not found ",
            'allowed_are' => $payment_services,
        ], 500);
    }

    /**
     * To get account balance
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function account_balance(Request $request){

        $plateform = $this->getRequestPlateform($request);
        if ($plateform == null) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 403);
        }

        $inputs = $request->all();
        $service = $inputs["payment_service"];
        $payment_services = config('constants.PAYMENT_SEVICES');

        //MTN MOMO PAY
        if($service == $payment_services["mtn_momo_pay"]){
            return $this->mtnMomoRepository->account_balance($plateform->origin);
        }

         //FEDAPAY
        if($service == $payment_services["feda_pay"]){
            return $this->fedaPayRepository->account_balance($plateform->origin);
        }

        return response()->json([
            'message' => "Payment Service ".$service." not found ",
            'allowed_are' => $payment_services,
        ], 500);


    }


    /**
     * To get payment status
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function payment_status(Request $request){
        $plateform = $this->getRequestPlateform($request);
        if ($plateform == null) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 403);

        }


        $inputs = $request->all();

        $transaction = Transaction::orderBy('id','desc')->where("initial_reference",$inputs["reference"])->first();

        $service = $transaction->service;
        $payment_services = config('constants.PAYMENT_SEVICES');

        //MTN MOMO PAY
        if($service == $payment_services["mtn_momo_pay"]){
            return $this->mtnMomoRepository->payment_status($inputs["reference"],$plateform->origin);
        }

         //FEDAPAY
        if($service == $payment_services["feda_pay"]){
            return $this->fedaPayRepository->payment_status($inputs["reference"],$plateform->origin);
        }

        return response()->json([
            'message' => "Payment Service ".$service." not found ",
            'allowed_are' => $payment_services,
        ], 500);


    }

    /**
     * To make payment
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function init_payment(Request $request){

        try {

            $plateform = $this->getRequestPlateform($request);
            if ($plateform == null) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 403);

            }

            $inputs = $request->all();
            $payment_info = $inputs["payment_info"];


            $service = $inputs["payment_service"];
            $payment_services = config('constants.PAYMENT_SEVICES');

            $res = [
                'error' => "Payment Service ".$service." not found ",
            ];

            //MTN MOMO PAY
            if($service == $payment_services["mtn_momo_pay"]){
                $res = $this->mtnMomoRepository->request_payment($payment_info,$plateform->origin,"array");
            }

             //FEDAPAY
            if($service == $payment_services["feda_pay"]){

                if ($payment_info["amount"] < 100) {
                    return response()->json([
                        'message' => "Veuillez choisir un montant superieur a 100",
                    ], 500);
                }
               $res = $this->fedaPayRepository->request_payment($payment_info,$plateform->origin,"array");

            }

           //il y a erreur
           if(count($res) != 0){
                    return response()->json([
                        'message' => "Paiement non initialisée",
                        "result" => $res
                    ], 500);
            }

            return response()->json([
                'message' => "Payment initialisé ",
            ], 200);

        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }

    }


    /**
     * To make payment
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function make_payment($reference,$phone_number = null,$mode=null,$country=null){


        $all_transactions = Transaction::where("initial_reference",$reference)->get();

        //dd($reference,$all_transactions,count($all_transactions));
        if(count($all_transactions) <= 3){

            $transaction = Transaction::where("initial_reference",$reference)->first();

            if($transaction != null){

                if($phone_number!=null && $phone_number!="null"){
                     //if phone number doesn't starts with 22901
                    if(!(substr( $phone_number, 0, 5 ) === "22901" || substr( $phone_number, 0, 6 ) === "+22901")){

                        if(!(substr( $phone_number, 0, 2 ) === "01")){
                            if((substr( $phone_number, 0, 4 ) === "+229")){
                                $phone_number = '+22901' . substr( $phone_number, 4);
                            }else{
                                $phone_number = '+22901' . $phone_number;
                            }
                        }else{
                             $phone_number = '+229' . $phone_number;
                        }
                         $data['customer_phone_number'] = $phone_number;
                     }
                    $transaction->phone_number = $phone_number;
                    $transaction->save();
                }

                $phone_number = $transaction->phone_number;

                $reference_id = $this->mtnMomoRepository->getPaymentReference();

                $origin = $transaction->origin;
                $payment_info = [
                    "phone_number" => $transaction->phone_number,
                    "amount" => $transaction->amount,
                    "reference" => $reference_id,
                    "callback_url" => $transaction->callback_url,
                ];


                //"call_back" => route("workspace.orders")

                $callback_url =  $transaction->callback_url;
                $service = $transaction->service;
                $payment_services = config('constants.PAYMENT_SEVICES');

                if($service == $payment_services["feda_pay"]){
                    $customer_info = $this->fedaPayRepository->get_customer_info($transaction->feda_customer_id);

                    if($phone_number!=null && $phone_number!="null"){
                        $customer_info["number"] = $phone_number;
                    }
                    if($country!=null && $country!="null"){
                        $customer_info["country"] = $country;
                    }



                    $payment_info['customer_info'] = $customer_info;
                    //dd($mode);
                    $payment_info['mode'] = $mode;

                    //dd($payment_info);

                }

                $res = [
                    'error' => "Payment Service ".$service." not found ",
                ];

                //MTN MOMO PAY
                if($service == $payment_services["mtn_momo_pay"] || $mode == "mtn_open"){
                    $res = $this->mtnMomoRepository->request_payment($payment_info,$origin,"array");
                }

                 //FEDAPAY
                if($service == $payment_services["feda_pay"] && $mode != "mtn_open"){
                 
                   if ($transaction->amount < 100) {
                    return "Veuillez choisir un montant superieur a 100";
                   }
                   $res = $this->fedaPayRepository->request_payment($payment_info,$origin,"array");

                }

                if(count($res) != 0){
                    //dd($res);
                    return "Une erreur s'est produite : ". $res['error'];
                }

               //lier la trans qui vient d'être faite avec celle actuelle

               $done = Transaction::where("reference",$reference_id)->first();
               $done->initial_reference = $reference;
               $done->save();

                $count_transactions = count($all_transactions);

                $check_status_url = route('payment_status_json',['reference'=>':reference']);

                //dd($phone_number);

                return view('secure_payment',compact('reference','callback_url','count_transactions','check_status_url','mode','country','phone_number'));
            }

        }else{

            $transaction = Transaction::orderBy('id','desc')->where("initial_reference",$reference)->first();

            if($transaction != null){

                if($phone_number!=null && $phone_number != $transaction->phone_number){

                    //if phone number doesn't starts with 22901
                    if(!(substr( $phone_number, 0, 5 ) === "22901" || substr( $phone_number, 0, 6 ) === "+22901")){

                        if(!(substr( $phone_number, 0, 2 ) === "01")){
                            if((substr( $phone_number, 0, 4 ) === "+229")){
                                $phone_number = '+22901' . substr( $phone_number, 4);
                            }else{
                                $phone_number = '+22901' . $phone_number;
                            }
                        }else{
                             $phone_number = '+229' . $phone_number;
                        }
                         $data['customer_phone_number'] = $phone_number;
                     }

                    $transaction->phone_number = $phone_number;
                    $transaction->save();
                }

               //dd($transaction->phone_number);

                $origin = $transaction->origin;
                $payment_info = [
                    "phone_number" => $transaction->phone_number,
                    "amount" => $transaction->amount,
                    "reference" => $transaction->reference,
                    "callback_url" => $transaction->callback_url,

                ];

                //"call_back" => route("workspace.orders")

                $callback_url =  $transaction->callback_url;
                $service = $transaction->service;
                $payment_services = config('constants.PAYMENT_SEVICES');

                $res = [
                    'error' => "Payment Service ".$service." not found ",
                ];

                //MTN MOMO PAY
                if($service == $payment_services["mtn_momo_pay"]){
                    $res = $this->mtnMomoRepository->payment_status_direct($reference,$origin);
                }

                 //FEDAPAY
                if($service == $payment_services["feda_pay"]){
                   $res = $this->fedaPayRepository->payment_status_direct($reference,$origin);

                }

                if(array_key_exists("error",$res)){
                    //dd($res);
                    return "Une erreur s'est produite : ". $res['error'];
                 }

                 $status = $res["status"];

                 if(str_contains($callback_url ,"http")){
                    $url = $callback_url;
                    if(str_contains($url,":status")){
                        $url = str_replace(":status",$status,$callback_url);
                    }else {
                        if(str_contains($callback_url,"?")){
                            $url = $callback_url."&status=".$status;
                        }else{
                            $url = $callback_url."?status=".$status;
                        }
                    }
                     if(str_contains($url,":reference")){
                         $url = str_replace(":reference",$reference,$url);
                         return redirect($url);
                     }else{
                         try {
                             $client = new \GuzzleHttp\Client();
                             $response = $client->request("GET", $url);
                             $decoded_response = json_decode($response->getBody(), true);
                             //dd("success on guzzle call back url",$decoded_response);
                         } catch (\Throwable $th) {
                             //dd("error on guzzle call back url",$th);
                             return " Une erreur s'est produite : ". $th->getMessage();
                         }

                     }

                     return redirect($url);
                 }

                 $statusText = str_replace(":status",$status,$callback_url);

                 return view('payment_status',compact('status'));
            }

        }

        $not_found = true;
        return view('secure_payment',compact('not_found'));


    }


    public function start_payment(Request $request){
        $reference = $request->input("reference");
        $phone_number = $request->input("phone");
        $mode = $request->input("mode");
        $country = $request->input("country");


        return $this->make_payment($reference,$phone_number,$mode,$country);

    }




    /**
     * Payment entry point to pay for
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function start_pay_to(Request $request){

        if($request->status != null){
            $feda_transaction_status = $request->status;
            $status = "FAILED";
            if($feda_transaction_status == "pending"){
                $status = "PENDING";
            }elseif (in_array($feda_transaction_status,["approved","refunded","transferred"])) {
                $status = "SUCCESSFUL";
            }elseif (in_array($feda_transaction_status,["declined","canceled"])) {
                $status = "FAILED";
            }


            $initial_transaction = Transaction::where("feda_transaction_id",$request->id)->first();
            if($initial_transaction->customer_email != null){
                Mail::to($initial_transaction->customer_email)->send(new TransactionStatusMail($status, $initial_transaction));
            }


            session()->flash('from_back',1);
            return redirect()->route('default_callback', ['status' => $status]);
        }

        $plateforms_slugs = config('constants.PLATEFORMS_SLUG');
        $fedapay_modes = $this->all_fedapay_modes['bj'];
        $all_fedapay_modes = $this->all_fedapay_modes;
        $countries = $this->countries;
        $plateform_name = $plateforms_slugs["youpilab-pay"];

        $plateform = Plateform::where('origin',"pay.generalinvasion.com")->first();
        if($plateform == null){
            $plateform =  Plateform::create(
                [
                    "name" => "GENERAL INVASION SARL",
                    "origin" => "pay.generalinvasion.com",
                ]
            );
        }

        //dd($transaction);
        return view('welcome-init',compact('plateform_name','fedapay_modes','all_fedapay_modes','countries'));
    }



    /**
     * To make payment
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function start_payment_init(Request $request){

        $phone_rule = "required|regex:/^\\+?\\d{1,4}?[-.\\s]?\\(?\\d{1,3}?\\)?[-.\\s]?\\d{1,4}[-.\\s]?\\d{1,4}[-.\\s]?\\d{1,9}$/";


        //dd($request);
        $this->validate($request,[
            'lastname' => 'required|string|max:250',
            'firstname' => 'required|string|max:250',
            'email' => 'required|email',
            'amount' => 'required|numeric',
            'phone' => $phone_rule,
            'comment' => 'nullable|string',
        ]);


        try {

            $inputs = $request->all();
            $data = [];



            $plateform_name = $inputs["plateform_name"];

            $plateform = Plateform::where('name', $plateform_name)->first();

            $phone_number = $inputs["phone"];
            if($phone_number!=null && $phone_number!="null"){
                //if phone number doesn't starts with 22901
               if(!(substr( $phone_number, 0, 5 ) === "22901" || substr( $phone_number, 0, 6 ) === "+22901")){

                   if(!(substr( $phone_number, 0, 2 ) === "01")){
                        if((substr( $phone_number, 0, 4 ) === "+229")){
                            $phone_number = '+22901' . substr( $phone_number, 4);
                        }else{
                            $phone_number = '+22901' . $phone_number;
                        }
                   }else{
                        $phone_number = '+229' . $phone_number;
                   }
                    $data['customer_phone_number'] = $phone_number;
                }
           }

            //if the transaction was already created
            if($request->has("reference")){
                $transaction = Transaction::where("initial_reference",$request->reference)->first();

                if($transaction != null){

                    $customer_info = [
                        'country' => 'bj'
                    ];

                    if($transaction->feda_customer_id){
                        $customer_info = $this->fedaPayRepository->get_customer_info($transaction->feda_customer_id);

                        if($inputs["email"] != $customer_info["email"] || $inputs["amount"] != $transaction->amount){
                            $amount = $transaction->amount;
                            $email = $customer_info["email"];
                            if($inputs["amount"] != $transaction->amount){
                                return response()->json([
                                    'message' => "Le montant de la transaction doit etre de '".$amount."' !",
                                ], 500);
                            }else{
                                return response()->json([
                                    'message' => "Adresse email invalide",
                                ], 500);
                            }
                        }
                    }


                    $transaction->phone_number = $phone_number;
                    if (isset($inputs["mode"])) {
                        $transaction->feda_payment_mode = $inputs["mode"];
                    }
                    $transaction->save();

                    if(str_contains($inputs['mode'],"other")){ //payment avec redirection
                        $redirect_url = $this->fedaPayRepository->transaction_url($transaction);
                        return redirect($redirect_url);
                    }


                    return $this->make_payment($transaction->initial_reference,$transaction->phone_number,$transaction->feda_payment_mode,$customer_info["country"]);
                }else{
                    $ref = $request->reference;
                    return response()->json([
                        'message' => "Transaction '".$ref."' not found",
                    ], 500);
                }
            }

           $reference_id = $this->mtnMomoRepository->getPaymentReference();

           $payment_info = [
               "phone_number" => $phone_number,
               "reference" => $reference_id,
               "amount" => $inputs["amount"],
               "mode" => $inputs["mode"],
               "comment" => $inputs["comment"],
               "customer_email" => $inputs["email"],
               "callback_url" => "",
           ];

           $customer_info = [
            "number" => $phone_number,
            "country" => $inputs["country"],
            "email" => $inputs["email"],
            "firstname" => $inputs["firstname"],
            "lastname" => $inputs["lastname"],
            "mode" => $inputs["mode"],
           ];
           $payment_info['customer_info'] = $customer_info;



            $payment_services = config('constants.PAYMENT_SEVICES');
            $service =  $payment_services["feda_pay"];
            $redirect_url = "";

            $match = [];
            if(preg_match("/mtn/",$inputs["mode"],$match) && $inputs["country"] == "bj"){
                $service =  $payment_services["mtn_momo_pay"];
            }

            if($service == $payment_services["feda_pay"]){
                $details = $this->fedaPayRepository->store_transaction_and_customer($payment_info);

                if($details != null){
                    $data["feda_transaction_id"] = $details['feda_transaction'];
                    $data["feda_customer_id"] = $details['feda_customer'];
                    $redirect_url = $details['redirect_url'];
                }
            }

            $data["reference"] = $reference_id;
            $data["initial_reference"] = $reference_id;
            $data["origin"] = $plateform->origin;
            $data["service"] = $service;
            $data["type"] = $this->getTransactionType("request_payment");
            $data["status"] = $this->getTransactionStatus("initialized");
            $data["phone_number"] = $payment_info["phone_number"];
            $data["customer_email"] = $payment_info["customer_email"];
            $data["amount"] = "".$payment_info["amount"]."";
            if(isset($payment_info["mode"])){
                $data["feda_payment_mode"] = "".$payment_info["mode"]."";
            }

            $data["response"] = "";
            $data["request"] = "";

            //$data["callback_url"] = "https://youpihost.com";
         
          $data["callback_url"] = route('default_callback',['status' => ":status"]);
            if(str_contains($inputs['mode'],"other")){
                $data["callback_url"] = route('start_pay_to');
            }
          
          	

            $transaction = Transaction::create($data);

            if(str_contains($inputs['mode'],"other")){ //payment avec redirection
               return redirect($redirect_url);
            }




            return $this->make_payment($reference_id,$phone_number,$inputs["mode"],$inputs["country"]);

        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }

    }


    /**
     * Payment entry point
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function entry_point($reference){

        $transaction = Transaction::orderBy('created_at','desc')->where('initial_reference',$reference)->first();

        //dd($transaction);
        $count = Transaction::where("initial_reference",$reference)->count();

        if($count >=3 ){
            return "Une erreur s'est produite : Le lien de la transaction a expiré";
        }
        if($transaction != null){

            $callback_url =  $transaction->callback_url;
            $statusText = null;

            if(str_contains($callback_url ,"http")){

                $url = $callback_url;
                if(str_contains($url,":status")){
                    $url = str_replace(":status","FAILED",$callback_url);
                }else {
                    if(str_contains($callback_url,"?")){
                        $url = $callback_url."&status=FAILED";
                    }else{
                        $url = $callback_url."?status=FAILED";
                    }
                }

                $callback_url = $url;
                $callback_url = str_replace(":reference",$reference,$callback_url);

            }else{

                $statusText = str_replace(":status","FAILED",$callback_url);
            }

            $plateforms_logos = config('constants.PLATEFORMS_LOGOS');


            $plateform_name = "Inconnue";
            $plateform_logo = null;
            $plateform = Plateform::where('origin', $transaction->origin)->first();
            if($plateform != null){
                $plateform_name = $plateform->name;
                if(isset($plateforms_logos[$plateform_name])){
                    $plateform_logo = $plateforms_logos[$plateform_name];
                }
            }

            $amount = $transaction->amount;
            $phone = $transaction->phone_number;
            $service = $transaction->service;

            $service_name = "MTN mobile money";
            $payment_services = config('constants.PAYMENT_SEVICES');

            $mode = "mtn_open";
            $country = "bj";
            $customer_info = [
                "mode" => $mode,
                "country" => $country,
            ];


            if($transaction->feda_customer_id != null){
                $customer_info = $this->fedaPayRepository->get_customer_info($transaction->feda_customer_id);
            }

            if($service == $payment_services["feda_pay"]){
                $service_name = "Mobile Money";
                $customer_info["mode"] = $transaction->feda_payment_mode?? "mtn_open";
            }

            $fedapay_modes = $this->all_fedapay_modes['bj'];
            $all_fedapay_modes = $this->all_fedapay_modes;
            $countries = $this->countries;

            $customer_info["phone"] = $phone;
            $customer_info["amount"] = $amount;

            //dd($customer_info,$transaction,$all_fedapay_modes);


            //dd($transaction);

            return view('welcome-init',compact('plateform_name','plateform_logo','fedapay_modes','all_fedapay_modes','countries','customer_info','reference'));

            //return view('welcome',compact('reference','callback_url','statusText','amount','plateform_name','phone','service','fedapay_modes','service_name','all_fedapay_modes','countries','mode','country'));

        }

        $not_found = true;
        return view('welcome',compact('not_found'));

    }

    /**
     * To quit
     *
     * @return \Illuminate\Http\Response in Json Format
     */
    public function quit($reference){


        $transaction = Transaction::orderBy("created_at",'desc')->where("initial_reference",$reference)->first();

       //dd($transaction);
        if($transaction != null){

            $origin = $transaction->origin;
            $payment_info = [
                "phone_number" => $transaction->phone_number,
                "amount" => $transaction->amount,
                "reference" => $transaction->reference,
                "callback_url" => $transaction->callback_url,

            ];

            //"call_back" => route("workspace.orders")

            $callback_url =  $transaction->callback_url;
            $service = $transaction->service;
            $payment_services = config('constants.PAYMENT_SEVICES');

            $res = [
                'error' => "Payment Service ".$service." not found ",
            ];

            //MTN MOMO PAY
            if($service == $payment_services["mtn_momo_pay"]){
                $res = $this->mtnMomoRepository->payment_status_direct($reference,$origin);
            }

             //FEDAPAY
            if($service == $payment_services["feda_pay"]){
               $res = $this->fedaPayRepository->payment_status_direct($reference,$origin);

            }

            if(array_key_exists("error",$res)){
                //dd($res);
                return "Une erreur s'est produite : ". $res['error'];
            }


              $status = $res["status"];

              if(str_contains($callback_url ,"http")){

                  $url = str_replace(":status",$status,$callback_url);

                  if(str_contains($url,":reference")){
                      $url = str_replace(":reference",$reference,$url);
                  }
                  
                if(str_contains($url,"backoffice")){
                      try {
                          $client = new \GuzzleHttp\Client();
                          $response = $client->request("GET", $url);
                          $decoded_response = json_decode($response->getBody(), true);
                      } catch (\Throwable $th) {
                          //dd("error on guzzle call back url",$th);
                          return "Une erreur s'est produite : ". $th->getMessage();
                      }

                  }


                  return redirect($url);
              }

              $statusText = str_replace(":status",$status,$callback_url);

              return view('payment_status',compact('status'));
        }

        return "Une erreur s'est produite : Transaction inexistante";

    }


    public function payment_status_json($reference){

        try {

        $transaction = Transaction::orderBy('created_at','desc')->where('initial_reference',$reference)->first();

        //dd($transaction);
         if($transaction != null){

             $origin = $transaction->origin;
             $payment_info = [
                 "phone_number" => $transaction->phone_number,
                 "amount" => $transaction->amount,
                 "reference" => $reference,
                 "callback_url" => $transaction->callback_url,

             ];

             $callback_url =  $transaction->callback_url?? "";
             $service = $transaction->service;
             $payment_services = config('constants.PAYMENT_SEVICES');

             $res = [
                 'error' => "Payment Service ".$service." not found ",
             ];

             //MTN MOMO PAY
             if($service == $payment_services["mtn_momo_pay"]){
                $res = $this->mtnMomoRepository->payment_status_direct($reference,$origin);
             }

              //FEDAPAY
             if($service == $payment_services["feda_pay"]){
                $res = $this->fedaPayRepository->payment_status_direct($reference,$origin);

             }

             if(array_key_exists("error",$res)){
                 //dd($res);
                   return response()->json([
                       'message' => $res["error"]
                   ], 500);
               }


               $status = $res["status"];
               $url = "";
               if(str_contains($callback_url ,"http")){
                    $url = $callback_url;
                    if(str_contains($url,":status")){
                        $url = str_replace(":status",$status,$callback_url);
                    }else {
                        if(str_contains($callback_url,"?")){
                            $url = $callback_url."&status=".$status;
                        }else{
                            $url = $callback_url."?status=".$status;
                        }
                    }
                   if(str_contains($url,"backoffice")){
                       //vient du backoffice
                       try {
                           $client = new \GuzzleHttp\Client();
                           $response = $client->request("GET", $url);
                           $decoded_response = json_decode($response->getBody(), true);
                       } catch (\Throwable $th) {
                           return response()->json([
                               'message' => $th->getMessage(),
                           ], 500);
                       }

                       session()->flash('from_back',1);
                       $url = route('default_callback',['status' => $status]);
                   }
               }else{
                    session()->flash('from_back',1);
                   $url = route('default_callback',['status' => $status]);
               }

               $final_status = $status;
               if($final_status != "pending" && $final_status != "PENDING"){
                    if(in_array($status,["approved","refunded","transferred"])){
                        $final_status = "SUCCESSFUL";
                    }
                    if(in_array($status,["approved","refunded","transferred"])){
                        $final_status = "FAILED";
                    }

                    $initial_transaction = Transaction::where("reference",$reference)->first();
                    if($initial_transaction->customer_email != null){
                        Mail::to($initial_transaction->customer_email)->send(new TransactionStatusMail($final_status, $initial_transaction));
                    }
               }

               return response()->json([
                   'status' => $status,
                   'url' => $url
               ], 200);



         }


         return response()->json([
             'message' => "Transaction inexistante"
         ], 500);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }

    }

    public function test(){

        \FedaPay\FedaPay::setApiKey("sk_live_jUGJPmz-_u17EQMaK8FmvVct");

        \FedaPay\FedaPay::setEnvironment('live'); //or setEnvironment('live'); sandbox



        $response = \FedaPay\Balance::all();
        //$response = \FedaPay\Event::all();
        //$meta = $response->meta;

      /*   $last_page = $response->meta->total_pages;
        $response = \FedaPay\Event::all(['per_page' => 1000]);
        $events = $response->events; */
        //$meta = $response->meta;

      /*   return response()->json([
            "response" => $response,
            "meta" => $meta,
        ], 200); */

        return "test";
    }
  
  public function store_transaction_only_whmcs(Request $request){
        try {


            $plateform = $this->getRequestPlateform($request);
            if ($plateform == null) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 403);
            }


            $inputs = $request->all();
            $service = "FEDAPAY";
            $payment_services = config('constants.PAYMENT_SEVICES');

            $service_exist = false;
            foreach ($payment_services as $key => $one) {
                if($one == $service){
                    $service_exist = true;
                    break;
                }
            }

            if($service_exist){

                // $payment_info = $inputs["payment_info"];

                $payment_info = [
                    "reference" => $request->input("invoice_id"),
                    "phone_number" => $request->input("phone"),
                    "amount" => intval($request->input("amount")),
                    "callback_urls" =>  $request->input("callback_url"),
                    "customer_info" => [
                        "email" => $request->input("email"),
                        "firstname" => $request->input("first_name"),
                        "lastname" => $request->input("last_name"),
                        "country" => strtolower($request->input("country")),
                        "number" => $request->input("phone"),
                    ]
                ];
              

               return redirect()->route('start_pay_to', [
                'payment_info' => urlencode(json_encode($payment_info)),
                 'is_youpihostplateform' => 1
                ]);
            }
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

}
