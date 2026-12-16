<?php

namespace App\Contracts;

interface FedaPayGateway
{
    public function configure(string $apiKey, string $environment): void;

    public function createCustomer(array $data): object;

    public function findCustomerByEmail(string $email): ?object;

    public function updateCustomer(int $id, array $data): object;

    public function retrieveCustomer(int $id): object;

    public function createTransaction(array $data): object;

    public function retrieveTransaction(int $id): ?object;

    public function generateTransactionToken(object $transaction): object;

    public function sendTransactionNowWithToken(object $transaction, string $mode, string $token, array $params): mixed;

    /**
     * @return array<int, mixed>
     */
    public function allBalances(): array;
}
