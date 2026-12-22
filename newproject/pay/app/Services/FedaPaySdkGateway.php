<?php

namespace App\Services;

use App\Contracts\FedaPayGateway;
use FedaPay\Balance;
use FedaPay\Customer;
use FedaPay\FedaPay;
use FedaPay\Transaction;
use Illuminate\Support\Facades\Log;

class FedaPaySdkGateway implements FedaPayGateway
{
    public function configure(string $apiKey, string $environment): void
    {
        FedaPay::setApiKey($apiKey);
        FedaPay::setEnvironment($environment);
    }

    public function createCustomer(array $data): object
    {
        return Customer::create($data);
    }

    public function findCustomerByEmail(string $email): ?object
    {
        $page = 1;

        do {
            $response = Customer::all(['page' => $page, 'per_page' => 50]);
            $customers = $response->customers ?? [];

            foreach ($customers as $customer) {
                if (isset($customer->email) && strcasecmp((string) $customer->email, $email) === 0) {
                    return $customer;
                }
            }

            $meta = $response->meta ?? null;
            $nextPage = $meta->next_page ?? null;
            $page++;
        } while ($nextPage !== null);

        return null;
    }

    public function updateCustomer(int $id, array $data): object
    {
        return Customer::update($id, $data);
    }

    public function retrieveCustomer(int $id): object
    {
        return Customer::retrieve($id);
    }

    public function createTransaction(array $data): object
    {
        return Transaction::create($data);
    }

    public function retrieveTransaction(int $id): ?object
    {
        return Transaction::retrieve($id);
    }

    public function generateTransactionToken(object $transaction): object
    {
        return $transaction->generateToken();
    }

    public function sendTransactionNowWithToken(object $transaction, string $mode, string $token, array $params): mixed
    {
        return $transaction->sendNowWithToken($mode, $token, $params);
    }

    public function allBalances(): array
    {
        try {
            $response = Balance::all();

            Log::info('FedaPay SDK Balance::all raw response', [
                'environment' => FedaPay::getEnvironment(),
                'response' => $response,
            ]);

            return $response->balances ?? [];
        } catch (\Throwable $th) {
            Log::error('FedaPay SDK Balance::all error', [
                'environment' => FedaPay::getEnvironment(),
                'exception' => get_class($th),
                'message' => $th->getMessage(),
                'http_status' => method_exists($th, 'getHttpStatus') ? $th->getHttpStatus() : null,
                'http_body' => method_exists($th, 'getHttpBody') ? $th->getHttpBody() : null,
                'json_body' => method_exists($th, 'getJsonBody') ? $th->getJsonBody() : null,
            ]);

            throw $th;
        }
    }
}
