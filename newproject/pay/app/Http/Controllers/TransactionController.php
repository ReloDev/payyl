<?php

namespace App\Http\Controllers;

use App\Mail\TransactionStatusMail;
use App\Models\Plateform;
use App\Models\Transaction;
use App\Repositories\FedaPayRepository;
use App\Repositories\MTNMoMoRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public array $all_fedapay_modes = [
        'bj' => [
            'mtn_open' => 'MTN',
            'moov' => 'MOOV',
            'other_celtiis' => 'CELTIIS',
            'other_bmo' => 'BMO',
            'other_coris_money' => 'CORIS MONEY',
        ],
        'tg' => [
            'moov_tg' => 'MOOV',
            'togocel' => 'TOGOCEL',
        ],
        'ne' => [
            'airtel_ne' => 'AIRTEL',
        ],
        'ci' => [
            'mtn_ci' => 'MTN',
            'other_moov' => 'MOOV',
            'other_wave' => 'WAVE',
            'other_orange' => 'ORANGE',
        ],
        'sn' => [
            'free' => 'Free Sénégal',
            'other_wave' => 'WAVE',
            'other_orange' => 'ORANGE',
        ],
        'gn' => [
            'mtn_open_gn' => 'MTN',
        ],
        'bf' => [
            'other_moov' => 'MOOV',
            'other_orange' => 'ORANGE',
        ],
        'ml' => [
            'other_orange' => 'ORANGE',
        ],
        'other_country' => [
            'other_mode' => 'Visa/MasterCard',
        ],
    ];

    public array $countries = [
        'bj' => 'Bénin',
        'tg' => 'Togo',
        'ne' => 'Niger',
        'ci' => "Côte d'Ivoire",
        'sn' => 'Sénégal',
        'gn' => 'Guinée',
        'ml' => 'Mali',
        'bf' => 'Burkina Faso',
        'other_country' => 'Autre',
    ];

    public function __construct(
        protected MTNMoMoRepository $mtnMomoRepository,
        protected FedaPayRepository $fedaPayRepository,
    ) {
    }

    public function getPaymentServiceName(): string
    {
        return config('constants.PAYMENT_SEVICES')['mtn_momo_pay'];
    }

    public function getTransactionType(string $key): string
    {
        return config('constants.TRANSACTION_TYPES')[$key];
    }

    public function getTransactionStatus(string $key): string
    {
        return config('constants.TRANSACTION_STATUS')[$key];
    }

    public function normalizePhone(?string $phone, ?string $country = null): ?string
    {
        if ($phone === null || $phone === 'null') {
            return $phone;
        }

        if (! config('pay.phone_force_bj_prefix', true) && $country !== null && $country !== '' && $country !== 'bj') {
            return $phone;
        }

        if (str_starts_with($phone, '22901') || str_starts_with($phone, '+22901')) {
            return $phone;
        }

        if (! str_starts_with($phone, '01')) {
            return str_starts_with($phone, '+229')
                ? '+22901'.substr($phone, 4)
                : '+22901'.$phone;
        }

        return '+229'.$phone;
    }

    public function account_balance(Request $request): JsonResponse
    {
        try {
            $plateform = $this->getRequestPlateform($request);
            if ($plateform === null) {
                $response = response()->json(['message' => 'Unauthenticated'], 403);
                Log::info('account_balance api response', [
                    'status' => $response->getStatusCode(),
                    'body' => $response->getData(true),
                ]);

                return $response;
            }

            $inputs = $request->all();
            $service = $inputs['payment_service'] ?? null;
            $paymentServices = config('constants.PAYMENT_SEVICES');

            if ($service === $paymentServices['mtn_momo_pay']) {
                $response = $this->mtnMomoRepository->account_balance($plateform->origin);
            } elseif ($service === $paymentServices['feda_pay']) {
                $response = $this->fedaPayRepository->account_balance($plateform->origin);
            } else {
                $response = $this->unknownServiceResponse($service, $paymentServices);
            }

            Log::info('account_balance api response', [
                'service' => $service,
                'origin' => $plateform->origin,
                'status' => $response->getStatusCode(),
                'body' => $response->getData(true),
            ]);

            return $response;
        } catch (\Throwable $th) {
            $response = response()->json([
                'message' => $th->getMessage(),
            ], 500);

            Log::error('account_balance api exception', [
                'exception' => get_class($th),
                'message' => $th->getMessage(),
                'status' => $response->getStatusCode(),
                'body' => $response->getData(true),
            ]);

            return $response;
        }
    }

    public function payment_status(Request $request): JsonResponse
    {
        try {
            $plateform = $this->getRequestPlateform($request);
            if ($plateform === null) {
                return response()->json(['message' => 'Unauthenticated'], 403);
            }

            $inputs = $request->all();
            $reference = $inputs['reference'];

            $transaction = Transaction::where('initial_reference', $reference)
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if ($transaction === null) {
                return response()->json([
                    'message' => 'Transaction inexistante',
                ], 500);
            }

            $service = $transaction->service;
            $paymentServices = config('constants.PAYMENT_SEVICES');

            if ($service === $paymentServices['mtn_momo_pay']) {
                return $this->mtnMomoRepository->payment_status($reference, $plateform->origin);
            }

            if ($service === $paymentServices['feda_pay']) {
                return $this->fedaPayRepository->payment_status($reference, $plateform->origin);
            }

            return $this->unknownServiceResponse($service, $paymentServices);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    public function request_payment(Request $request): JsonResponse
    {
        try {
            $plateform = $this->getRequestPlateform($request);
            if ($plateform === null) {
                return response()->json(['message' => 'Unauthenticated'], 403);
            }

            $inputs = $request->all();
            $service = $inputs['payment_service'] ?? null;
            $paymentServices = config('constants.PAYMENT_SEVICES');

            if ($service === $paymentServices['mtn_momo_pay']) {
                return $this->mtnMomoRepository->request_payment($inputs['payment_info'], $plateform->origin, 'json');
            }

            if ($service === $paymentServices['feda_pay']) {
                $paymentInfo = $inputs['payment_info'];
                if (isset($paymentInfo['amount']) && $paymentInfo['amount'] < 100) {
                    return response()->json([
                        'message' => 'Veuillez choisir un montant superieur a 100',
                    ], 500);
                }

                return $this->fedaPayRepository->request_payment($paymentInfo, $plateform->origin, 'json');
            }

            return $this->unknownServiceResponse($service, $paymentServices);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    public function store_transaction_only(Request $request): JsonResponse
    {
        try {
            $plateform = $this->getRequestPlateform($request);
            if ($plateform === null) {
                return response()->json(['message' => 'Unauthenticated'], 403);
            }

            $inputs = $request->all();
            $service = $inputs['payment_service'] ?? null;
            $paymentServices = config('constants.PAYMENT_SEVICES');

            if ($service && ! in_array($service, $paymentServices, true)) {
                return $this->unknownServiceResponse($service, $paymentServices);
            }

            if (! $service) {
                $service = $paymentServices['feda_pay'];
            }

            $paymentInfo = $inputs['payment_info'];
            $reference = $paymentInfo['reference'];
            $transaction = Transaction::where('reference', $reference)->first();
            $redirectUrl = null;

            if ($transaction === null) {
                $data = [];
                $isFedapay = ($service === $paymentServices['feda_pay']);

                $details = $this->fedaPayRepository->store_transaction_and_customer($paymentInfo, $isFedapay);

                if ($details !== null) {
                    $data['feda_transaction_id'] = $details['feda_transaction'];
                    $data['feda_customer_id'] = $details['feda_customer'];
                    $redirectUrl = $details['redirect_url'];
                }

                $data['reference'] = $reference;
                $data['initial_reference'] = $reference;
                $data['origin'] = $plateform->origin;
                $data['service'] = $service;
                $data['type'] = $this->getTransactionType('create_payment_url');
                $data['status'] = $this->getTransactionStatus('pending');
                $data['phone_number'] = $paymentInfo['phone_number'];
                $data['amount'] = ''.$paymentInfo['amount'];

                if (isset($paymentInfo['mode'])) {
                    $data['feda_payment_mode'] = ''.$paymentInfo['mode'];
                }

                $data['response'] = '';
                $data['request'] = '';
                $data['callback_url'] = array_key_exists('callback_url', $paymentInfo)
                    ? $paymentInfo['callback_url']
                    : 'TRANSACTION STATUS :status';

                $transaction = Transaction::create($data);
            }

            if ($redirectUrl === null) {
                $redirectUrl = route('entry_point', ['reference' => $reference]);
                if (array_key_exists('logo', $paymentInfo) && $paymentInfo['logo']) {
                    $redirectUrl .= (str_contains($redirectUrl, '?') ? '&' : '?').'logo='.urlencode((string) $paymentInfo['logo']);
                }
            }

            return response()->json([
                'message' => 'Transaction created',
                'transaction' => $transaction,
                'redirect_url' => $redirectUrl,
            ], 200);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    public function store_transaction_only_whmcs(Request $request): JsonResponse|RedirectResponse
    {
        try {
            $plateform = $this->getRequestPlateform($request);
            if ($plateform === null) {
                return response()->json(['message' => 'Unauthenticated'], 403);
            }

            $paymentInfo = [
                'reference' => $request->input('invoice_id'),
                'phone_number' => $request->input('phone'),
                'amount' => intval($request->input('amount')),
                'callback_urls' => $request->input('callback_url'),
                'customer_info' => [
                    'email' => $request->input('email'),
                    'firstname' => $request->input('first_name'),
                    'lastname' => $request->input('last_name'),
                    'country' => strtolower((string) $request->input('country')),
                    'number' => $request->input('phone'),
                ],
            ];

            return redirect()->route('start_pay_to', [
                'payment_info' => urlencode((string) json_encode($paymentInfo)),
                'is_youpihostplateform' => 1,
            ]);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    public function init_payment(Request $request): JsonResponse
    {
        try {
            $plateform = $this->getRequestPlateform($request);
            if ($plateform === null) {
                return response()->json(['message' => 'Unauthenticated'], 403);
            }

            $inputs = $request->all();
            $paymentInfo = $inputs['payment_info'];
            $service = $inputs['payment_service'] ?? null;
            $paymentServices = config('constants.PAYMENT_SEVICES');

            $res = [
                'error' => 'Payment Service '.$service.' not found ',
            ];

            if ($service === $paymentServices['mtn_momo_pay']) {
                $res = $this->mtnMomoRepository->request_payment($paymentInfo, $plateform->origin, 'array');
            }

            if ($service === $paymentServices['feda_pay']) {
                if ($paymentInfo['amount'] < 100) {
                    return response()->json([
                        'message' => 'Veuillez choisir un montant superieur a 100',
                    ], 500);
                }

                $res = $this->fedaPayRepository->request_payment($paymentInfo, $plateform->origin, 'array');
            }

            if (count($res) !== 0) {
                return response()->json([
                    'message' => 'Paiement non initialisée',
                    'result' => $res,
                ], 500);
            }

            return response()->json([
                'message' => 'Payment initialisé ',
            ], 200);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    public function make_payment(
        string $reference,
        ?string $phone_number = null,
        ?string $mode = null,
        ?string $country = null
    ): View|RedirectResponse|Response|string {
        $allTransactions = Transaction::where('initial_reference', $reference)->get();
        $paymentServices = config('constants.PAYMENT_SEVICES');

        if (count($allTransactions) <= 3) {
            $transaction = Transaction::where('initial_reference', $reference)
                ->orderBy('id', 'asc')
                ->first();

            if ($transaction !== null) {
                if ($phone_number !== null && $phone_number !== 'null') {
                    $phone_number = $this->normalizePhone($phone_number, $country);
                    $transaction->phone_number = (string) $phone_number;
                    $transaction->save();
                }

                $phone_number = $transaction->phone_number;
                $referenceId = $this->mtnMomoRepository->getPaymentReference();
                $origin = $transaction->origin;

                $paymentInfo = [
                    'phone_number' => $transaction->phone_number,
                    'amount' => $transaction->amount,
                    'reference' => $referenceId,
                    'callback_url' => $transaction->callback_url,
                ];

                $callback_url = $transaction->callback_url;
                $service = $transaction->service;

                if ($service === $paymentServices['feda_pay']) {
                    $customerInfo = $this->fedaPayRepository->get_customer_info($transaction->feda_customer_id);

                    if ($phone_number !== null && $phone_number !== 'null') {
                        $customerInfo['number'] = $phone_number;
                    }
                    if ($country !== null && $country !== 'null') {
                        $customerInfo['country'] = $country;
                    }

                    $paymentInfo['customer_info'] = $customerInfo;
                    $paymentInfo['mode'] = $mode;
                }

                $res = [
                    'error' => 'Payment Service '.$service.' not found ',
                ];

                if ($service === $paymentServices['mtn_momo_pay']) {
                    $res = $this->mtnMomoRepository->request_payment($paymentInfo, $origin, 'array');
                }

                if ($service === $paymentServices['feda_pay']) {
                    if ((int) $transaction->amount < 100) {
                        return response('Veuillez choisir un montant superieur a 100', 200);
                    }

                    $res = $this->fedaPayRepository->request_payment($paymentInfo, $origin, 'array');
                }

                if (count($res) !== 0) {
                    $detail = $res['error'] ?? json_encode($res);

                    return response("Une erreur s'est produite : ".$detail, 200);
                }

                $done = Transaction::where('reference', $referenceId)->first();
                if ($done !== null) {
                    $done->initial_reference = $reference;
                    $done->save();
                }

                $count_transactions = count($allTransactions);
                $check_status_url = route('payment_status_json', ['reference' => ':reference']);

                return view('secure_payment', compact(
                    'reference',
                    'callback_url',
                    'count_transactions',
                    'check_status_url',
                    'mode',
                    'country',
                    'phone_number'
                ));
            }
        } else {
            $transaction = Transaction::where('initial_reference', $reference)
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if ($transaction !== null) {
                if ($phone_number !== null && $phone_number !== 'null' && $phone_number !== $transaction->phone_number) {
                    $phone_number = $this->normalizePhone($phone_number, $country);
                    $transaction->phone_number = (string) $phone_number;
                    $transaction->save();
                }

                $origin = $transaction->origin;
                $callbackUrl = (string) ($transaction->callback_url ?? '');
                $res = $this->checkStatusDirectForService($transaction->service, $reference, $origin);

                if (array_key_exists('error', $res)) {
                    return response("Une erreur s'est produite : ".$res['error'], 200);
                }

                $status = $res['status'];

                if (str_contains($callbackUrl, 'http')) {
                    $url = $this->buildCallbackUrlWithStatus($callbackUrl, $status);

                    if (str_contains($url, ':reference')) {
                        $url = str_replace(':reference', $reference, $url);

                        return redirect($url);
                    }

                    if (str_contains($url, 'backoffice')) {
                        try {
                            Http::get($url)->throw();
                        } catch (\Throwable $th) {
                            return response(" Une erreur s'est produite : ".$th->getMessage(), 200);
                        }
                    }

                    return redirect($url);
                }

                return view('payment_status', compact('status'));
            }
        }

        $not_found = true;

        return view('secure_payment', compact('not_found'));
    }

    public function start_payment(Request $request): View|RedirectResponse|Response|string
    {
        $reference = (string) $request->input('reference');
        $phoneNumber = $request->input('phone');
        $mode = $request->input('mode');
        $country = $request->input('country');

        return $this->make_payment($reference, $phoneNumber, $mode, $country);
    }

    public function start_pay_to(Request $request): View|RedirectResponse
    {
        if ($request->status !== null) {
            $status = match ($request->status) {
                'pending' => 'PENDING',
                'approved', 'refunded', 'transferred' => 'SUCCESSFUL',
                default => 'FAILED',
            };

            $initialTransaction = Transaction::where('feda_transaction_id', $request->id)->first();
            if ($initialTransaction === null) {
                return view('payment_status', compact('status'));
            }

            $this->syncStoredStatus($initialTransaction, $status);

            if ($initialTransaction->customer_email !== null && $initialTransaction->customer_email !== '') {
                $this->sendStatusMailOnce($status, $initialTransaction);
            }

            session()->put('from_back', 1);

            return redirect()->route('default_callback', ['status' => $status]);
        }

        $plateformsSlugs = config('constants.PLATEFORMS_SLUG');
        $fedapay_modes = $this->all_fedapay_modes['bj'];
        $all_fedapay_modes = $this->all_fedapay_modes;
        $countries = $this->countries;
        $plateform_name = $plateformsSlugs['youpilab-pay'];

        $defaultOrigin = config('pay.default_platform_origin', 'pay.generalinvasion.com');
        $defaultName = config('pay.default_platform_name', 'GENERAL INVASION SARL');

        if (Plateform::where('origin', $defaultOrigin)->first() === null) {
            Plateform::create([
                'name' => $defaultName,
                'origin' => $defaultOrigin,
            ]);
        }

        return view('welcome-init', compact(
            'plateform_name',
            'fedapay_modes',
            'all_fedapay_modes',
            'countries'
        ));
    }

    public function start_payment_init(Request $request): View|RedirectResponse|Response|JsonResponse|string
    {
        $phoneRule = 'required|regex:/^\+?\d{1,4}?[-.\s]?\(?\d{1,3}?\)?[-.\s]?\d{1,4}[-.\s]?\d{1,4}[-.\s]?\d{1,9}$/';

        $request->validate([
            'lastname' => 'required|string|max:250',
            'firstname' => 'required|string|max:250',
            'email' => 'required|email',
            'amount' => 'required|numeric',
            'phone' => $phoneRule,
            'comment' => 'nullable|string',
        ]);

        try {
            $inputs = $request->all();
            $data = [];

            $plateformName = $inputs['plateform_name'];
            $plateform = Plateform::where('name', $plateformName)->first();

            $country = $inputs['country'] ?? null;
            $phoneNumber = $this->normalizePhone($inputs['phone'], $country);

            if ($request->filled('reference')) {
                $ref = (string) $request->input('reference');
                $transaction = Transaction::where('initial_reference', $ref)->first();

                if ($transaction === null) {
                    return response()->json([
                        'message' => "Transaction '".$ref."' not found",
                    ], 500);
                }

                $customerInfo = ['country' => $country ?? 'bj'];

                if ($transaction->feda_customer_id) {
                    $customerInfo = $this->fedaPayRepository->get_customer_info($transaction->feda_customer_id);
                    if (! empty($customerInfo)) {
                        if ($inputs['amount'] != $transaction->amount) {
                            return response()->json([
                                'message' => "Le montant de la transaction doit etre de '".$transaction->amount."' !",
                            ], 500);
                        }

                        if ($inputs['email'] != $customerInfo['email']) {
                            return response()->json([
                                'message' => 'Adresse email invalide',
                            ], 500);
                        }
                    } else {
                        $customerInfo = ['country' => $country ?? 'bj'];
                    }
                }

                $transaction->phone_number = (string) $phoneNumber;
                if (isset($inputs['mode'])) {
                    $transaction->feda_payment_mode = $inputs['mode'];
                }
                $transaction->save();

                if (isset($inputs['mode']) && str_contains($inputs['mode'], 'other')) {
                    $redirectUrl = $this->fedaPayRepository->transaction_url($transaction);

                    return redirect($redirectUrl);
                }

                return $this->make_payment(
                    $transaction->initial_reference,
                    $transaction->phone_number,
                    $transaction->feda_payment_mode,
                    $customerInfo['country'] ?? 'bj'
                );
            }

            $referenceId = $this->mtnMomoRepository->getPaymentReference();

            $paymentInfo = [
                'phone_number' => $phoneNumber,
                'reference' => $referenceId,
                'amount' => $inputs['amount'],
                'mode' => $inputs['mode'],
                'comment' => $inputs['comment'] ?? null,
                'customer_email' => $inputs['email'],
                'callback_url' => '',
                'customer_info' => [
                    'number' => $phoneNumber,
                    'country' => $inputs['country'],
                    'email' => $inputs['email'],
                    'firstname' => $inputs['firstname'],
                    'lastname' => $inputs['lastname'],
                    'mode' => $inputs['mode'],
                ],
            ];

            $paymentServices = config('constants.PAYMENT_SEVICES');
            $service = $paymentServices['feda_pay'];
            $redirectUrl = '';

            if ($service === $paymentServices['feda_pay']) {
                $details = $this->fedaPayRepository->store_transaction_and_customer($paymentInfo);
                if ($details !== null) {
                    $data['feda_transaction_id'] = $details['feda_transaction'];
                    $data['feda_customer_id'] = $details['feda_customer'];
                    $redirectUrl = (string) $details['redirect_url'];
                }
            }

            $data['reference'] = $referenceId;
            $data['initial_reference'] = $referenceId;
            $data['origin'] = $plateform->origin;
            $data['service'] = $service;
            $data['type'] = $this->getTransactionType('request_payment');
            $data['status'] = $this->getTransactionStatus('initialized');
            $data['phone_number'] = (string) $paymentInfo['phone_number'];
            $data['customer_email'] = $paymentInfo['customer_email'];
            $data['amount'] = ''.$paymentInfo['amount'];
            $data['comment'] = $paymentInfo['comment'];

            if (isset($paymentInfo['mode'])) {
                $data['feda_payment_mode'] = ''.$paymentInfo['mode'];
            }

            $data['response'] = '';
            $data['request'] = '';
            $data['callback_url'] = str_contains((string) $inputs['mode'], 'other')
                ? route('start_pay_to')
                : route('default_callback', ['status' => ':status']);

            Transaction::create($data);

            if (str_contains((string) $inputs['mode'], 'other')) {
                return redirect($redirectUrl);
            }

            return $this->make_payment($referenceId, $phoneNumber, $inputs['mode'], $inputs['country']);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    public function entry_point(Request $request, string $reference): View|Response|string
    {
        $count = Transaction::where('initial_reference', $reference)->count();

        if ($count >= 3) {
            return response("Une erreur s'est produite : Le lien de la transaction a expiré", 200);
        }

        $transaction = Transaction::where('initial_reference', $reference)
            ->orderBy('id', 'asc')
            ->first();

        if ($transaction !== null) {
            $plateformsLogos = config('constants.PLATEFORMS_LOGOS', []);

            $plateform_name = 'Inconnue';
            $plateform_logo = null;
            $plateform = Plateform::where('origin', $transaction->origin)->first();
            if ($plateform !== null) {
                $plateform_name = $plateform->name;
                $plateform_logo = $plateformsLogos[$plateform_name]
                    ?? $plateformsLogos[$plateform->origin]
                    ?? null;
            }

            $paymentServices = config('constants.PAYMENT_SEVICES');
            $customer_info = [
                'mode' => 'mtn_open',
                'country' => 'bj',
            ];

            if ($transaction->feda_customer_id !== null) {
                $fetched = $this->fedaPayRepository->get_customer_info($transaction->feda_customer_id);
                if (! empty($fetched)) {
                    $customer_info = $fetched;
                }
            }

            if ($transaction->service === $paymentServices['feda_pay']) {
                $customer_info['mode'] = $transaction->feda_payment_mode ?? 'mtn_open';
            }

            $fedapay_modes = $this->all_fedapay_modes['bj'];
            $all_fedapay_modes = $this->all_fedapay_modes;
            $countries = $this->countries;

            $customer_info['phone'] = $transaction->phone_number;
            $customer_info['amount'] = $transaction->amount;

            $custom_logo = $request->query('logo');

            return view('welcome-init', compact(
                'plateform_name',
                'plateform_logo',
                'custom_logo',
                'fedapay_modes',
                'all_fedapay_modes',
                'countries',
                'customer_info',
                'reference'
            ));
        }

        $not_found = true;

        return view('welcome', compact('not_found'));
    }

    public function quit(string $reference): View|RedirectResponse|Response|string
    {
        $transaction = Transaction::where('initial_reference', $reference)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if ($transaction !== null) {
            $origin = $transaction->origin;
            $callbackUrl = (string) ($transaction->callback_url ?? '');
            $res = $this->checkStatusDirectForService($transaction->service, $reference, $origin);

            if (array_key_exists('error', $res)) {
                return response("Une erreur s'est produite : ".$res['error'], 200);
            }

            $status = $res['status'];

            if (str_contains($callbackUrl, 'http')) {
                $url = str_replace(':status', $status, $callbackUrl);
                if (str_contains($url, ':reference')) {
                    $url = str_replace(':reference', $reference, $url);
                }

                if (str_contains($url, 'backoffice')) {
                    try {
                        Http::get($url)->throw();
                    } catch (\Throwable $th) {
                        return response("Une erreur s'est produite : ".$th->getMessage(), 200);
                    }
                }

                return redirect($url);
            }

            return view('payment_status', compact('status'));
        }

        return response("Une erreur s'est produite : Transaction inexistante", 200);
    }

    public function payment_status_json(string $reference): JsonResponse
    {
        try {
            $transaction = Transaction::where('initial_reference', $reference)
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if ($transaction === null) {
                return response()->json([
                    'message' => 'Transaction inexistante',
                ], 500);
            }

            $origin = $transaction->origin;
            $callbackUrl = (string) ($transaction->callback_url ?? '');
            $res = $this->checkStatusDirectForService($transaction->service, $reference, $origin);

            if (array_key_exists('error', $res)) {
                return response()->json([
                    'message' => $res['error'],
                ], 500);
            }

            $status = $res['status'];

            if (str_contains($callbackUrl, 'http')) {
                $url = $this->buildCallbackUrlWithStatus($callbackUrl, $status);

                if (str_contains($url, 'backoffice')) {
                    try {
                        Http::get(str_replace(':reference', $reference, $url))->throw();
                    } catch (\Throwable $th) {
                        return response()->json([
                            'message' => $th->getMessage(),
                        ], 500);
                    }

                    session()->put('from_back', 1);
                    $url = route('default_callback', ['status' => $status]);
                }
            } else {
                session()->put('from_back', 1);
                $url = route('default_callback', ['status' => $status]);
            }

            if ($status !== 'pending' && $status !== 'PENDING') {
                $finalStatus = in_array($status, ['approved', 'refunded', 'transferred', 'SUCCESSFUL'], true)
                    ? 'SUCCESSFUL'
                    : 'FAILED';

                $initialTransaction = Transaction::where('reference', $reference)->first()
                    ?? Transaction::where('initial_reference', $reference)->orderBy('id', 'asc')->first();

                if ($initialTransaction !== null && $initialTransaction->customer_email !== null && $initialTransaction->customer_email !== '') {
                    $this->sendStatusMailOnce($finalStatus, $initialTransaction);
                }
            }

            return response()->json([
                'status' => $status,
                'url' => $url,
            ], 200);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    private function unknownServiceResponse(mixed $service, array $paymentServices): JsonResponse
    {
        return response()->json([
            'message' => 'Payment Service '.$service.' not found ',
            'allowed_are' => $paymentServices,
        ], 500);
    }

    private function checkStatusDirectForService(string $service, string $reference, string $origin): array
    {
        $paymentServices = config('constants.PAYMENT_SEVICES');

        if ($service === $paymentServices['mtn_momo_pay']) {
            return $this->mtnMomoRepository->payment_status_direct($reference, $origin);
        }

        if ($service === $paymentServices['feda_pay']) {
            return $this->fedaPayRepository->payment_status_direct($reference, $origin);
        }

        return ['error' => 'Payment Service '.$service.' not found '];
    }

    private function buildCallbackUrlWithStatus(string $callbackUrl, string $status): string
    {
        if (str_contains($callbackUrl, ':status')) {
            return str_replace(':status', $status, $callbackUrl);
        }

        return $callbackUrl.(str_contains($callbackUrl, '?') ? '&' : '?').'status='.$status;
    }

    private function sendStatusMailOnce(string $finalStatus, Transaction $transaction): void
    {
        $refKey = $transaction->initial_reference ?: $transaction->reference;
        if (Cache::add("mail_sent:{$refKey}:{$finalStatus}", 1, now()->addDay())) {
            Mail::to($transaction->customer_email)->send(new TransactionStatusMail($finalStatus, $transaction));
        }
    }

    private function syncStoredStatus(Transaction $transaction, string $providerStatus): void
    {
        $mapped = match (strtoupper($providerStatus)) {
            'PENDING' => $this->getTransactionStatus('pending'),
            'SUCCESSFUL', 'APPROVED', 'REFUNDED', 'TRANSFERRED' => $this->getTransactionStatus('success'),
            default => $this->getTransactionStatus('failed'),
        };

        if ($transaction->status !== $mapped) {
            $transaction->status = $mapped;
            $transaction->save();
        }
    }
}
