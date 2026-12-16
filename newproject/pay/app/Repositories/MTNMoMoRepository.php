<?php

namespace App\Repositories;

use App\Models\Transaction;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

class MTNMoMoRepository
{
    private string $baseUrl;

    private string $targetEnvironment;

    private string $apiUser;

    private string $apiKey;

    private string $subscriptionKeyPrimary;

    private string $subscriptionKeySecondary;

    private string $callbackUrl;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('mtn.base_url', 'https://proxy.momoapi.mtn.com/collection'), '/');
        $this->targetEnvironment = (string) config('mtn.target_environment', 'mtnbenin');
        $this->apiUser = (string) config('mtn.api_user', '');
        $this->apiKey = (string) config('mtn.api_key', '');
        $this->subscriptionKeyPrimary = (string) config('mtn.subscription_key_primary', '');
        $this->subscriptionKeySecondary = (string) config('mtn.subscription_key_secondary', '');
        $this->callbackUrl = (string) config('mtn.callback_url', '');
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

    public function getPaymentReference(): string
    {
        do {
            $referenceId = Uuid::uuid4()->toString();
        } while (Transaction::where('reference', $referenceId)->exists());

        return $referenceId;
    }

    public function getPayRequestBody(string|int|float $amount, string $uuid, string $phoneNum): string
    {
        return (string) json_encode([
            'amount' => (string) $amount,
            'currency' => 'XOF',
            'externalId' => $uuid,
            'payer' => [
                'partyIdType' => 'MSISDN',
                'partyId' => $phoneNum,
            ],
            'payerMessage' => 'Transaction éffectuée',
            'payeeNote' => 'Auth',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function request_payment(array $payment_info, string $origin, string $response_type): mixed
    {
        try {
            $phoneNum = $payment_info['phone_number'];
            $amount = $payment_info['amount'];
            $reference = $payment_info['reference'];

            $result = $this->launchCallToRequestToPay((string) $phoneNum, $amount, (string) $reference);

            if (($result['code'] ?? 0) == 202) {
                $data = $result;
                $data['origin'] = $origin;
                $data['initial_reference'] = $result['reference'];
                $data['amount'] = ''.$amount;
                $data['phone_number'] = ''.$phoneNum;
                $data['service'] = $this->getPaymentServiceName();
                $data['type'] = $this->getTransactionType('request_payment');
                $data['status'] = $this->getTransactionStatus('initialized');

                if (array_key_exists('callback_url', $payment_info)) {
                    $data['callback_url'] = $payment_info['callback_url'];
                }
                if (array_key_exists('comment', $payment_info)) {
                    $data['comment'] = $payment_info['comment'];
                }
                if (array_key_exists('customer_email', $payment_info)) {
                    $data['customer_email'] = $payment_info['customer_email'];
                }

                Transaction::create($data);

                if ($response_type === 'json') {
                    return response()->json([
                        'message' => 'Transaction initialisée',
                        'reference' => $result['reference'],
                        'request' => $result['request'],
                        'response' => $result['response'],
                        'code' => $result['code'],
                    ], 200);
                }

                return [];
            }

            if ($response_type === 'json') {
                return response()->json([
                    'message' => 'Transaction non initialisée ',
                    'result' => $result,
                ], 500);
            }

            return $result;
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
            $transaction = Transaction::where('initial_reference', $reference)
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if ($transaction !== null) {
                if ($transaction->request !== null && $transaction->request !== '' && $transaction->request !== '{}') {
                    $result = $this->launchCallToPaymentStatus((string) $transaction->reference);
                    $status = $result['status'] ?? null;

                    if ($status !== null) {
                        $this->syncPaymentRowStatus($transaction, (string) $status);

                        $data = $result;
                        $data['origin'] = $origin;
                        $data['service'] = $this->getPaymentServiceName();
                        $data['reference'] = $this->getPaymentReference();
                        $data['phone_number'] = $transaction->phone_number;
                        $data['type'] = $this->getTransactionType('check_payment_status');
                        $data['status'] = $this->getTransactionStatus('success');

                        Transaction::create($data);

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
                        'status' => $result,
                    ];
                }

                if ($response_type === 'json') {
                    return response()->json([
                        'message' => 'Transaction non initialisée',
                    ], 500);
                }

                return [
                    'error' => 'Transaction non initialisée',
                ];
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
            $result = $this->launchCallToAccountBalance();

            $data = $result;
            $data['origin'] = $origin;
            $data['service'] = $this->getPaymentServiceName();
            $data['type'] = $this->getTransactionType('check_account_balance');
            $data['status'] = $this->getTransactionStatus('success');
            $data['phone_number'] = '';

            Transaction::create($data);

            return response()->json([
                'message' => 'Transaction effectuée',
                'balance' => $result['balance'],
            ], 200);
        } catch (\Throwable $th) {
            return response()->json([
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    public function launchCallToRequestToPay(string $phoneNum, string|int|float $amount, string $referenceId): array
    {
        $cleanPhone = str_replace(['+', ' '], '', $phoneNum);
        $sent = $this->getPayRequestBody($amount, $referenceId, $cleanPhone);

        $response = $this->callWithSubscriptionFallback(
            function (string $accessToken, string $subscriptionKey) use ($referenceId, $sent): Response {
                return $this->httpClient()
                    ->timeout(50)
                    ->withToken($accessToken)
                    ->withHeaders([
                        'X-Reference-Id' => $referenceId,
                        'X-Callback-Url' => $this->callbackUrl,
                        'X-Target-Environment' => $this->targetEnvironment,
                        'Ocp-Apim-Subscription-Key' => $subscriptionKey,
                        'Content-Type' => 'application/json',
                    ])
                    ->withBody($sent, 'application/json')
                    ->post($this->baseUrl.'/v1_0/requesttopay');
            }
        );

        return [
            'code' => $response->status(),
            'response' => $response->body(),
            'request' => $sent,
            'reference' => $referenceId,
        ];
    }

    public function launchCallToPaymentStatus(string $referenceId): array
    {
        $response = $this->callWithSubscriptionFallback(
            function (string $accessToken, string $subscriptionKey) use ($referenceId): Response {
                return $this->httpClient()
                    ->withToken($accessToken)
                    ->withHeaders([
                        'X-Target-Environment' => $this->targetEnvironment,
                        'Ocp-Apim-Subscription-Key' => $subscriptionKey,
                    ])
                    ->get($this->baseUrl."/v1_0/requesttopay/{$referenceId}");
            }
        );

        $body = $response->body();
        $data = json_decode($body, true);

        return [
            'request' => '{}',
            'response' => $body,
            'status' => is_array($data) ? ($data['status'] ?? null) : null,
        ];
    }

    public function launchCallToAccountBalance(): array
    {
        $response = $this->callWithSubscriptionFallback(
            function (string $accessToken, string $subscriptionKey): Response {
                return $this->httpClient()
                    ->withToken($accessToken)
                    ->withHeaders([
                        'X-Target-Environment' => $this->targetEnvironment,
                        'Cache-Control' => 'no-cache',
                        'Ocp-Apim-Subscription-Key' => $subscriptionKey,
                    ])
                    ->get($this->baseUrl.'/v1_0/account/balance');
            }
        );

        $body = $response->body();
        $data = json_decode($body, true) ?? [];
        $availableBalance = $data['availableBalance'] ?? '';
        $currency = $data['currency'] ?? '';

        return [
            'request' => '{}',
            'response' => $body,
            'balance' => trim("{$availableBalance} {$currency}"),
        ];
    }

    /**
     * Execute an authenticated MTN MoMo request with primary subscription key,
     * retrying once with secondary subscription key if MTN responds 401.
     *
     * @param  callable(string, string): Response  $requestCallback
     */
    private function callWithSubscriptionFallback(callable $requestCallback): Response
    {
        [$accessToken, $subscriptionKey] = $this->resolveAccessTokenAndKey();
        $response = $requestCallback($accessToken, $subscriptionKey);

        if ($response->status() === 401 && $this->subscriptionKeySecondary !== '') {
            $fallbackKey = $subscriptionKey === $this->subscriptionKeySecondary
                ? $this->subscriptionKeyPrimary
                : $this->subscriptionKeySecondary;

            if ($fallbackKey !== '') {
                $fallbackToken = $this->fetchAccessToken($fallbackKey, forceRefresh: true);
                $response = $requestCallback($fallbackToken, $fallbackKey);
            }
        }

        return $response;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveAccessTokenAndKey(): array
    {
        $primaryKey = $this->subscriptionKeyPrimary;

        try {
            return [$this->fetchAccessToken($primaryKey), $primaryKey];
        } catch (\Throwable $e) {
            if ($this->subscriptionKeySecondary !== '') {
                return [$this->fetchAccessToken($this->subscriptionKeySecondary, forceRefresh: true), $this->subscriptionKeySecondary];
            }

            throw $e;
        }
    }

    private function fetchAccessToken(string $subscriptionKey, bool $forceRefresh = false): string
    {
        $cacheKey = 'mtn_momo_access_token:'.md5($this->baseUrl.'|'.$this->apiUser.'|'.$subscriptionKey);

        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $auth = base64_encode($this->apiUser.':'.$this->apiKey);
        $response = $this->httpClient()
            ->withHeaders([
                'Authorization' => "Basic {$auth}",
                'Ocp-Apim-Subscription-Key' => $subscriptionKey,
                'Content-Type' => 'application/x-www-form-urlencoded',
            ])
            ->withBody('', 'application/x-www-form-urlencoded')
            ->post($this->baseUrl.'/token/');

        if ($response->status() === 401) {
            throw new \RuntimeException('MTN MoMo authentication failed (401).');
        }

        $data = $response->json();
        $accessToken = is_array($data) ? ($data['access_token'] ?? null) : null;

        if (! is_string($accessToken) || $accessToken === '') {
            throw new \RuntimeException('MTN MoMo access_token missing in response.');
        }

        Cache::put($cacheKey, $accessToken, now()->addMinutes(55));

        return $accessToken;
    }

    private function httpClient(): PendingRequest
    {
        // SSL verification stays enabled (default Laravel HTTP client behavior, correction D14).
        return Http::withOptions(['verify' => true]);
    }

    private function syncPaymentRowStatus(Transaction $transaction, string $providerStatus): void
    {
        $upper = strtoupper($providerStatus);

        $mapped = match ($upper) {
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
