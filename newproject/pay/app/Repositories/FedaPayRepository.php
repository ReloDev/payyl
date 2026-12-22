<?php

namespace App\Repositories;

use App\Contracts\FedaPayGateway;
use App\Models\FedapayCustomer;
use App\Models\Transaction;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

class FedaPayRepository
{
    public function __construct(private readonly FedaPayGateway $gateway)
    {
    }

    public function getPaymentServiceName(): string
    {
        return config('constants.PAYMENT_SEVICES')['feda_pay'];
    }

    public function getTransactionType(string $key): string
    {
        return config('constants.TRANSACTION_TYPES')[$key];
    }

    public function getTransactionStatus(string $key): string
    {
        return config('constants.TRANSACTION_STATUS')[$key];
    }

    public function getPaymentReference(): string
    {
        do {
            $referenceId = Uuid::uuid4()->toString();
        } while (Transaction::where('reference', $referenceId)->exists());

        return $referenceId;
    }

    public function config(): void
    {
        $this->gateway->configure(
            (string) config('fedapay.secret_key', ''),
            config('fedapay.environment') ?: 'sandbox'
        );
    }

    public function create_customer(array $data): object
    {
        $this->config();

        $customerData = [
            'firstname' => $data['firstname'],
            'lastname' => $data['lastname'],
            'email' => $data['email'],
            'phone_number' => [
                'number' => $data['number'],
                'country' => $data['country'] ?? 'bj',
            ],
        ];

        try {
            $customer = $this->gateway->createCustomer($customerData);
            if (isset($customer->id)) {
                return $customer;
            }
        } catch (\Throwable) {
            // Fall back to targeted email lookup in case FedaPay rejected due to an existing customer.
        }

        $existing = $this->gateway->findCustomerByEmail((string) $data['email']);
        if ($existing !== null && isset($existing->id)) {
            return $this->update_customer((int) $existing->id, $customerData);
        }

        throw new \RuntimeException('la création du client a échoué');
    }

    public function update_customer(int $id, array $newData): object
    {
        $this->config();

        return $this->gateway->updateCustomer($id, $newData);
    }

    public function create_transaction(array $data, ?int $customerId): object
    {
        $this->config();

        $payload = [
            'description' => $data['description'],
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? ['iso' => 'XOF'],
            'callback_url' => $data['callback_url'] ?? null,
            'mode' => $data['mode'],
        ];

        if ($customerId !== null) {
            $payload['customer'] = ['id' => $customerId];
        }

        return $this->gateway->createTransaction($payload);
    }

    public function get_customer_info(?int $fedaCustomerId): array
    {
        if ($fedaCustomerId === null) {
            return [];
        }

        $customer = FedapayCustomer::where('feda_id', $fedaCustomerId)->first();
        if ($customer === null) {
            return [];
        }

        return [
            'number' => $customer->number,
            'country' => $customer->country,
            'firstname' => $customer->firstname,
            'lastname' => $customer->lastname,
            'email' => $customer->email,
        ];
    }

    public function transaction_url(Transaction $transaction): string
    {
        $this->config();

        $fedaTransaction = null;
        if ($transaction->feda_transaction_id) {
            $fedaTransaction = $this->gateway->retrieveTransaction((int) $transaction->feda_transaction_id);
        }

        if ($fedaTransaction === null) {
            $currency = $transaction->feda_currency_json
                ? json_decode($transaction->feda_currency_json, true)
                : ['iso' => 'XOF'];

            $fedaTransaction = $this->create_transaction([
                'description' => $transaction->reference,
                'amount' => intval($transaction->amount),
                'currency' => is_array($currency) ? $currency : ['iso' => 'XOF'],
                'callback_url' => $transaction->callback_url,
                'mode' => $transaction->feda_payment_mode ?? 'mtn_open',
            ], $transaction->feda_customer_id);
        }

        return $this->gateway->generateTransactionToken($fedaTransaction)->url;
    }

    public function store_transaction_and_customer(array $data, bool $isFedapay = true): ?array
    {
        if ($isFedapay) {
            $this->config();
        }

        $hasCustomerInfo = isset($data['customer_info'])
            && is_array($data['customer_info'])
            && array_key_exists('email', $data['customer_info'])
            && array_key_exists('firstname', $data['customer_info'])
            && array_key_exists('lastname', $data['customer_info']);

        $customer = null;
        if ($hasCustomerInfo) {
            $customer = $this->syncCustomer(
                $data['customer_info'],
                $data['phone_number'] ?? null,
                $isFedapay
            );
        }

        if ($isFedapay && isset($data['mode'])) {
            $fedaTransaction = $this->create_transaction([
                'description' => $data['reference'],
                'amount' => intval($data['amount']),
                'currency' => $data['currency'] ?? ['iso' => 'XOF'],
                'callback_url' => $data['callback_url'] ?? null,
                'mode' => $data['mode'],
            ], $customer?->feda_id);

            $redirectUrl = null;
            if (str_contains((string) $data['mode'], 'other')) {
                $redirectUrl = $this->gateway->generateTransactionToken($fedaTransaction)->url;
            }

            return [
                'feda_transaction' => $fedaTransaction->id,
                'feda_customer' => $customer?->feda_id,
                'redirect_url' => $redirectUrl,
            ];
        }

        if ($customer === null) {
            return null;
        }

        return [
            'feda_transaction' => null,
            'feda_customer' => $customer->feda_id,
            'redirect_url' => null,
        ];
    }

    public function request_payment(array $payment_info, string $origin, string $response_type): mixed
    {
        try {
            $this->config();

            $customerInfo = $payment_info['customer_info'];
            $reference = $payment_info['reference'];
            $amount = $payment_info['amount'];
            $mode = $payment_info['mode'];
            $phoneNumber = $payment_info['phone_number'];

            $customer = $this->syncCustomer($customerInfo, (string) $phoneNumber, true);

            $country = $customerInfo['country'] ?? 'bj';
            $number = $customerInfo['number'] ?? (string) $phoneNumber;

            $this->gateway->retrieveCustomer((int) $customer->feda_id);

            $fedaTransaction = $this->create_transaction([
                'description' => $reference,
                'amount' => intval($amount),
                'currency' => $payment_info['currency'] ?? ['iso' => 'XOF'],
                'callback_url' => $payment_info['callback_url'] ?? null,
                'mode' => $mode,
            ], $customer->feda_id);

            $token = $this->gateway->generateTransactionToken($fedaTransaction)->token;

            $phoneParams = [
                'phone_number' => [
                    'number' => $number,
                    'country' => $country,
                ],
            ];

            $result = $this->gateway->sendTransactionNowWithToken($fedaTransaction, (string) $mode, (string) $token, $phoneParams);
            if ($result === null) {
                $result = '{}';
            }

            $sent = [
                'mode' => $mode,
                'token' => $token,
                'phone_number' => $phoneParams['phone_number'],
                'method' => 'Transaction::sendNowWithToken',
                'transaction_details' => $fedaTransaction,
            ];

            $data = [
                'request' => ''.json_encode($sent),
                'response' => is_string($result) ? $result : ''.json_encode($result),
                'reference' => $reference,
                'initial_reference' => $reference,
                'feda_transaction_id' => $fedaTransaction->id,
                'feda_customer_id' => $customer->feda_id,
                'feda_payment_mode' => $mode,
                'origin' => $origin,
                'amount' => ''.$amount,
                'phone_number' => ''.$phoneNumber,
                'service' => $this->getPaymentServiceName(),
                'type' => $this->getTransactionType('request_payment'),
                'status' => $this->getTransactionStatus('initialized'),
            ];

            if (array_key_exists('callback_url', $payment_info)) {
                $data['callback_url'] = $payment_info['callback_url'];
            }
            if (array_key_exists('customer_email', $payment_info)) {
                $data['customer_email'] = $payment_info['customer_email'];
            }
            if (array_key_exists('comment', $payment_info)) {
                $data['comment'] = $payment_info['comment'];
            }

            Transaction::create($data);

            if ($response_type === 'json') {
                return response()->json([
                    'message' => 'Transaction initialisée',
                    'reference' => $data['reference'],
                    'request' => $data['request'],
                    'response' => $data['response'],
                    'code' => 0,
                ], 200);
            }

            return [];
        } catch (\Throwable $th) {
            if ($response_type === 'json') {
                return response()->json([
                    'message' => $th->getMessage(),
                ], 500);
            }

            return [
                'error' => $th->getMessage(),
            ];
        }
    }

    public function check_payment_status(string $reference, string $origin, string $response_type): mixed
    {
        try {
            $this->config();

            $transaction = Transaction::where('initial_reference', $reference)
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if ($transaction !== null && $transaction->feda_transaction_id !== null) {
                $fedaTransaction = $this->gateway->retrieveTransaction((int) $transaction->feda_transaction_id);

                if ($fedaTransaction !== null) {
                    $fedaStatus = $fedaTransaction->status ?? null;
                    $status = match ($fedaStatus) {
                        'pending' => 'PENDING',
                        'approved', 'refunded', 'transferred' => 'SUCCESSFUL',
                        'declined', 'canceled' => 'FAILED',
                        default => null,
                    };

                    if ($status !== null) {
                        $this->syncPaymentRowStatus($transaction, $status);

                        $sent = [
                            'id' => $transaction->feda_transaction_id,
                            'method' => 'Transaction::retrieve',
                        ];

                        Transaction::create([
                            'origin' => $origin,
                            'service' => $this->getPaymentServiceName(),
                            'reference' => $this->getPaymentReference(),
                            'phone_number' => $transaction->phone_number,
                            'type' => $this->getTransactionType('check_payment_status'),
                            'status' => $this->getTransactionStatus('success'),
                            'request' => ''.json_encode($sent),
                            'response' => ''.json_encode($fedaTransaction),
                        ]);

                        if ($response_type === 'json') {
                            return response()->json([
                                'message' => 'Transaction trouvée',
                                'status' => $status,
                            ], 200);
                        }

                        return [
                            'status' => $status,
                        ];
                    }

                    if ($response_type === 'json') {
                        return response()->json([
                            'message' => 'Status inconnu',
                            'status' => null,
                        ], 500);
                    }

                    return [
                        'error' => 'Status inconnu',
                        'status' => null,
                    ];
                }
            }

            if ($response_type === 'json') {
                return response()->json([
                    'message' => 'Transaction inexistante',
                ], 500);
            }

            return [
                'error' => 'Transaction inexistante',
            ];
        } catch (\Throwable $th) {
            if ($response_type === 'json') {
                return response()->json([
                    'message' => $th->getMessage(),
                ], 500);
            }

            return [
                'error' => $th->getMessage(),
            ];
        }
    }

    public function payment_status(string $reference, string $origin): mixed
    {
        return $this->check_payment_status($reference, $origin, 'json');
    }

    public function payment_status_direct(string $reference, string $origin): mixed
    {
        return $this->check_payment_status($reference, $origin, 'array');
    }

    public function account_balance(string $origin): mixed
    {
        try {
            $this->config();

            $balances = $this->gateway->allBalances();

            Log::info('FedaPay account_balance response', [
                'origin' => $origin,
                'environment' => config('fedapay.environment') ?: 'sandbox',
                'balances' => $balances,
            ]);

            $totalBalance = 0;
            foreach ($balances as $one) {
                $totalBalance += $one->amount;
            }

            return response()->json([
                'message' => 'Transaction effectuée',
                'balance' => $totalBalance,
                'balances' => $balances,
            ], 200);
        } catch (\Throwable $th) {
            $context = [
                'origin' => $origin,
                'environment' => config('fedapay.environment') ?: 'sandbox',
                'exception' => get_class($th),
                'code' => $th->getCode(),
                'message' => $th->getMessage(),
            ];

            if (method_exists($th, 'getHttpStatus')) {
                $context['http_status'] = $th->getHttpStatus();
            }
            if (method_exists($th, 'getHttpBody')) {
                $context['http_body'] = $th->getHttpBody();
            }
            if (method_exists($th, 'getJsonBody')) {
                $context['json_body'] = $th->getJsonBody();
            }

            Log::error('FedaPay account_balance error', $context);

            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    private function syncCustomer(array $customerInfo, ?string $fallbackPhoneNumber, bool $syncWithFedaPay): FedapayCustomer
    {
        $normalized = [
            'firstname' => (string) $customerInfo['firstname'],
            'lastname' => (string) $customerInfo['lastname'],
            'email' => (string) $customerInfo['email'],
            'number' => (string) ($customerInfo['number'] ?? $fallbackPhoneNumber ?? ''),
            'country' => (string) ($customerInfo['country'] ?? 'bj'),
        ];

        $customer = FedapayCustomer::where('email', $normalized['email'])->first();

        if ($customer === null) {
            $customer = FedapayCustomer::create($normalized);
        }

        if ($syncWithFedaPay) {
            if ($customer->feda_id === null) {
                $fedaCustomer = $this->create_customer($normalized);
                $customer->feda_id = $fedaCustomer->id;
                $customer->save();
            }

            $localUpdates = [];
            $fedaUpdates = [];

            foreach (['firstname', 'lastname', 'email'] as $field) {
                if ($customer->{$field} !== $normalized[$field]) {
                    $localUpdates[$field] = $normalized[$field];
                    $fedaUpdates[$field] = $normalized[$field];
                }
            }

            if ($customer->number !== $normalized['number']) {
                $localUpdates['number'] = $normalized['number'];
                $fedaUpdates['phone_number']['number'] = $normalized['number'];
            }

            if ($customer->country !== $normalized['country']) {
                $localUpdates['country'] = $normalized['country'];
                $fedaUpdates['phone_number']['country'] = $normalized['country'];
            }

            if ($localUpdates !== []) {
                $customer->update($localUpdates);
                $this->update_customer((int) $customer->feda_id, $fedaUpdates);
            }
        }

        return $customer;
    }

    private function syncPaymentRowStatus(Transaction $transaction, string $status): void
    {
        $mapped = match ($status) {
            'PENDING' => $this->getTransactionStatus('pending'),
            'SUCCESSFUL' => $this->getTransactionStatus('success'),
            default => $this->getTransactionStatus('failed'),
        };

        if ($transaction->status !== $mapped) {
            $transaction->status = $mapped;
            $transaction->save();
        }
    }
}
