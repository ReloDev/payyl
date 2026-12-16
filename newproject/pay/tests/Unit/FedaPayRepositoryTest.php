<?php

namespace Tests\Unit;

use App\Contracts\FedaPayGateway;
use App\Models\FedapayCustomer;
use App\Models\Transaction;
use App\Repositories\FedaPayRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Mockery;
use Tests\TestCase;

class FedaPayRepositoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('fedapay', [
            'secret_key' => 'sk_sandbox_test_key',
            'environment' => 'sandbox',
        ]);
    }

    public function test_config_uses_values_from_fedapay_config(): void
    {
        $gateway = Mockery::mock(FedaPayGateway::class);
        $gateway->shouldReceive('configure')
            ->once()
            ->with('sk_sandbox_test_key', 'sandbox');

        $repo = new FedaPayRepository($gateway);
        $repo->config();
        $this->addToAssertionCount(1);
    }

    public function test_create_customer_falls_back_to_email_lookup_and_throws_on_failure(): void
    {
        $gateway = Mockery::mock(FedaPayGateway::class);
        $gateway->shouldReceive('configure')->twice()->with('sk_sandbox_test_key', 'sandbox');
        $gateway->shouldReceive('createCustomer')->once()->andThrow(new \RuntimeException('Email already exists'));
        $gateway->shouldReceive('findCustomerByEmail')->once()->with('awa@example.com')->andReturn((object) ['id' => 42]);
        $gateway->shouldReceive('updateCustomer')->once()->with(42, Mockery::type('array'))->andReturn((object) ['id' => 42]);

        $repo = new FedaPayRepository($gateway);
        $customer = $repo->create_customer([
            'firstname' => 'Awa',
            'lastname' => 'Kone',
            'email' => 'awa@example.com',
            'number' => '+2290197000000',
            'country' => 'bj',
        ]);

        $this->assertSame(42, $customer->id);

        $failingGateway = Mockery::mock(FedaPayGateway::class);
        $failingGateway->shouldReceive('configure')->once();
        $failingGateway->shouldReceive('createCustomer')->once()->andThrow(new \RuntimeException('Denied'));
        $failingGateway->shouldReceive('findCustomerByEmail')->once()->andReturn(null);

        $failingRepo = new FedaPayRepository($failingGateway);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('la création du client a échoué');
        $failingRepo->create_customer([
            'firstname' => 'Awa',
            'lastname' => 'Kone',
            'email' => 'awa@example.com',
            'number' => '+2290197000000',
        ]);
    }

    public function test_store_transaction_and_customer_handles_non_fedapay_and_redirect_other_mode(): void
    {
        $gateway = Mockery::mock(FedaPayGateway::class);
        $repo = new FedaPayRepository($gateway);

        // Non-FedaPay: creates local customer only, no gateway call
        $nonFeda = $repo->store_transaction_and_customer([
            'reference' => 'REF-MTN-1',
            'amount' => 1000,
            'phone_number' => '+2290197000000',
            'customer_info' => [
                'email' => 'local@example.com',
                'firstname' => 'Jean',
                'lastname' => 'Doe',
            ],
        ], false);

        $this->assertSame([
            'feda_transaction' => null,
            'feda_customer' => null,
            'redirect_url' => null,
        ], $nonFeda);
        $this->assertDatabaseHas('fedapay_customers', ['email' => 'local@example.com', 'country' => 'bj']);

        // FedaPay with "other_" mode generates redirect URL
        $fedaTxObj = (object) ['id' => 999];
        $gateway->shouldReceive('configure')->times(3);
        $gateway->shouldReceive('createCustomer')->once()->andReturn((object) ['id' => 77]);
        $gateway->shouldReceive('createTransaction')->once()->andReturn($fedaTxObj);
        $gateway->shouldReceive('generateTransactionToken')->once()->with($fedaTxObj)->andReturn((object) [
            'url' => 'https://process.fedapay.com/tok_123',
        ]);

        $fedaRes = $repo->store_transaction_and_customer([
            'reference' => 'REF-FEDA-1',
            'amount' => 5000,
            'phone_number' => '+2290197000000',
            'mode' => 'other_celtiis',
            'customer_info' => [
                'email' => 'feda@example.com',
                'firstname' => 'Awa',
                'lastname' => 'Kone',
                'country' => 'bj',
            ],
        ], true);

        $this->assertSame([
            'feda_transaction' => 999,
            'feda_customer' => 77,
            'redirect_url' => 'https://process.fedapay.com/tok_123',
        ], $fedaRes);
    }

    public function test_request_payment_sends_nested_phone_number_and_creates_transaction(): void
    {
        FedapayCustomer::create([
            'firstname' => 'Awa',
            'lastname' => 'Kone',
            'email' => 'awa@example.com',
            'number' => '+2290197000000',
            'country' => 'bj',
            'feda_id' => 88,
        ]);

        $fedaTxObj = (object) ['id' => 555];
        $gateway = Mockery::mock(FedaPayGateway::class);
        $gateway->shouldReceive('configure')->twice();
        $gateway->shouldReceive('retrieveCustomer')->once()->with(88)->andReturn((object) ['id' => 88]);
        $gateway->shouldReceive('createTransaction')->once()->andReturn($fedaTxObj);
        $gateway->shouldReceive('generateTransactionToken')->once()->with($fedaTxObj)->andReturn((object) [
            'token' => 'tok_direct_123',
        ]);
        $gateway->shouldReceive('sendTransactionNowWithToken')
            ->once()
            ->with($fedaTxObj, 'moov', 'tok_direct_123', [
                'phone_number' => [
                    'number' => '+2290197000000',
                    'country' => 'bj',
                ],
            ])
            ->andReturn((object) ['status' => 'pending']);

        $repo = new FedaPayRepository($gateway);
        $response = $repo->request_payment([
            'reference' => 'CMD-FEDA-1',
            'amount' => 2500,
            'mode' => 'moov',
            'phone_number' => '+2290197000000',
            'customer_email' => 'awa@example.com',
            'customer_info' => [
                'email' => 'awa@example.com',
                'firstname' => 'Awa',
                'lastname' => 'Kone',
            ],
        ], 'youpilab.com/components', 'json');

        $this->assertSame(200, $response->getStatusCode());
        $data = $response->getData(true);
        $this->assertSame('Transaction initialisée', $data['message']);
        $this->assertSame('CMD-FEDA-1', $data['reference']);
        $this->assertSame(0, $data['code']);

        $this->assertDatabaseHas('transactions', [
            'reference' => 'CMD-FEDA-1',
            'initial_reference' => 'CMD-FEDA-1',
            'service' => 'FEDAPAY',
            'status' => 'INITIALIZED',
            'feda_transaction_id' => 555,
            'feda_customer_id' => 88,
            'feda_payment_mode' => 'moov',
            'amount' => '2500',
        ]);
    }

    public function test_check_payment_status_maps_statuses_updates_payment_row_and_logs(): void
    {
        $tx = Transaction::create([
            'reference' => 'CMD-CHK-1',
            'initial_reference' => 'CMD-CHK-1',
            'feda_transaction_id' => 321,
            'origin' => 'youpilab.com/components',
            'service' => 'FEDAPAY',
            'type' => 'REQUEST PAYMENT FROM USER',
            'status' => 'INITIALIZED',
            'phone_number' => '+2290197000000',
            'request' => '{}',
        ]);

        $gateway = Mockery::mock(FedaPayGateway::class);
        $gateway->shouldReceive('configure')->times(3);
        $gateway->shouldReceive('retrieveTransaction')
            ->times(3)
            ->with(321)
            ->andReturn(
                (object) ['id' => 321, 'status' => 'approved'],
                (object) ['id' => 321, 'status' => 'canceled'],
                (object) ['id' => 321, 'status' => 'weird_unknown']
            );

        $repo = new FedaPayRepository($gateway);

        $approved = $repo->payment_status('CMD-CHK-1', 'youpilab.com/components');
        $this->assertSame(200, $approved->getStatusCode());
        $this->assertSame(['message' => 'Transaction trouvée', 'status' => 'SUCCESSFUL'], $approved->getData(true));
        $this->assertSame('SUCCESS', $tx->fresh()->status);

        $canceled = $repo->payment_status_direct('CMD-CHK-1', 'youpilab.com/components');
        $this->assertSame(['status' => 'FAILED'], $canceled);
        $this->assertSame('FAILED', $tx->fresh()->status);

        $unknown = $repo->payment_status('CMD-CHK-1', 'youpilab.com/components');
        $this->assertSame(500, $unknown->getStatusCode());
        $this->assertSame(['message' => 'Status inconnu', 'status' => null], $unknown->getData(true));
    }

    public function test_account_balance_sums_balances_and_does_not_write_transaction_log(): void
    {
        $gateway = Mockery::mock(FedaPayGateway::class);
        $gateway->shouldReceive('configure')->once();
        $gateway->shouldReceive('allBalances')->once()->andReturn([
            (object) ['id' => 1, 'amount' => 10000],
            (object) ['id' => 2, 'amount' => 2500],
        ]);

        $repo = new FedaPayRepository($gateway);
        $response = $repo->account_balance('youpilab.com/components');

        $this->assertSame(200, $response->getStatusCode());
        $data = $response->getData(true);
        $this->assertSame('Transaction effectuée', $data['message']);
        $this->assertSame(12500, $data['balance']);
        $this->assertCount(2, $data['balances']);
        $this->assertSame(0, Transaction::count());
    }
}
