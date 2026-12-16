<?php

namespace Tests\Feature;

use App\Contracts\FedaPayGateway;
use App\Models\FedapayCustomer;
use App\Models\Plateform;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Config::set('fedapay', [
            'secret_key' => 'sk_sandbox_test',
            'environment' => 'sandbox',
        ]);
        Config::set('mtn', [
            'base_url' => 'https://proxy.momoapi.mtn.com/collection',
            'target_environment' => 'mtnbenin',
            'api_user' => 'api-user',
            'api_key' => 'api-key',
            'subscription_key_primary' => 'sub-primary',
            'subscription_key_secondary' => 'sub-secondary',
            'callback_url' => 'https://example.com/cb',
        ]);

        $this->token = str_repeat('x', 60);
        Plateform::create([
            'origin' => 'youpilab.com/components',
            'name' => 'YoupiLab Components',
            'api_token' => $this->token,
            'token_created_at' => now(),
        ]);
    }

    public function test_all_protected_api_routes_reject_unauthenticated_requests(): void
    {
        $routes = [
            '/api/account_balance',
            '/api/payment_status',
            '/api/request_payment',
            '/api/store_transaction_only',
            '/api/store_transaction_only_whmcs',
            '/init_payment',
        ];

        foreach ($routes as $route) {
            $this->postJson($route, [])
                ->assertStatus(403)
                ->assertExactJson(['message' => 'Unauthenticated']);
        }
    }

    public function test_account_balance_contract_for_mtn_and_unknown_service(): void
    {
        Http::fake([
            'https://proxy.momoapi.mtn.com/collection/token/' => Http::response(['access_token' => 'tok'], 200),
            'https://proxy.momoapi.mtn.com/collection/v1_0/account/balance' => Http::response([
                'availableBalance' => '150000',
                'currency' => 'XOF',
            ], 200),
        ]);

        $this->withToken($this->token)
            ->postJson('/api/account_balance', ['payment_service' => 'MTN MOMO PAY'])
            ->assertStatus(200)
            ->assertExactJson([
                'message' => 'Transaction effectuée',
                'balance' => '150000 XOF',
            ]);

        $this->assertDatabaseHas('transactions', [
            'origin' => 'youpilab.com/components',
            'service' => 'MTN MOMO PAY',
            'type' => 'CHECK ACCOUNT BALANCE',
            'status' => 'SUCCESS',
            'phone_number' => '',
            'request' => '{}',
        ]);

        $this->withToken($this->token)
            ->postJson('/api/account_balance', ['payment_service' => 'PAYPAL'])
            ->assertStatus(500)
            ->assertExactJson([
                'message' => 'Payment Service PAYPAL not found ',
                'allowed_are' => [
                    'mtn_momo_pay' => 'MTN MOMO PAY',
                    'feda_pay' => 'FEDAPAY',
                ],
            ]);

        $this->withToken($this->token)
            ->postJson('/api/account_balance', [])
            ->assertStatus(500)
            ->assertExactJson([
                'message' => 'Payment Service  not found ',
                'allowed_are' => [
                    'mtn_momo_pay' => 'MTN MOMO PAY',
                    'feda_pay' => 'FEDAPAY',
                ],
            ]);
    }

    public function test_account_balance_contract_for_fedapay(): void
    {
        $gateway = Mockery::mock(FedaPayGateway::class);
        $gateway->shouldReceive('configure')->once();
        $gateway->shouldReceive('allBalances')->once()->andReturn([
            (object) ['id' => 1, 'amount' => 4500],
            (object) ['id' => 2, 'amount' => 500],
        ]);
        $this->app->instance(FedaPayGateway::class, $gateway);

        $this->withToken($this->token)
            ->postJson('/api/account_balance', ['payment_service' => 'FEDAPAY'])
            ->assertStatus(200)
            ->assertJson([
                'message' => 'Transaction effectuée',
                'balance' => 5000,
            ])
            ->assertJsonCount(2, 'balances');
    }

    public function test_payment_status_contract_for_mtn_and_error_cases(): void
    {
        $this->withToken($this->token)
            ->postJson('/api/payment_status', ['reference' => 'MISSING'])
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Transaction inexistante']);

        $this->withToken($this->token)
            ->postJson('/api/payment_status', [])
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Undefined array key "reference"']);

        $mtnRef = '11111111-1111-4111-8111-111111111111';
        Transaction::create([
            'reference' => $mtnRef,
            'initial_reference' => $mtnRef,
            'origin' => 'youpilab.com/components',
            'service' => 'MTN MOMO PAY',
            'type' => 'REQUEST PAYMENT FROM USER',
            'status' => 'INITIALIZED',
            'phone_number' => '+2290197000000',
            'request' => '{"amount":"1000"}',
        ]);

        Http::fake([
            'https://proxy.momoapi.mtn.com/collection/token/' => Http::response(['access_token' => 'tok'], 200),
            "https://proxy.momoapi.mtn.com/collection/v1_0/requesttopay/{$mtnRef}" => Http::response(['status' => 'PENDING'], 200),
        ]);

        $this->withToken($this->token)
            ->postJson('/api/payment_status', ['reference' => $mtnRef])
            ->assertStatus(200)
            ->assertExactJson([
                'message' => 'Transaction trouvée',
                'status' => 'PENDING',
            ]);
    }

    public function test_payment_status_contract_for_fedapay(): void
    {
        $gateway = Mockery::mock(FedaPayGateway::class);
        $gateway->shouldReceive('configure')->once();
        $gateway->shouldReceive('retrieveTransaction')->once()->with(654)->andReturn((object) [
            'id' => 654,
            'status' => 'approved',
        ]);
        $this->app->instance(FedaPayGateway::class, $gateway);

        Transaction::create([
            'reference' => 'FEDA-REF-1',
            'initial_reference' => 'FEDA-REF-1',
            'feda_transaction_id' => 654,
            'origin' => 'youpilab.com/components',
            'service' => 'FEDAPAY',
            'type' => 'REQUEST PAYMENT FROM USER',
            'status' => 'INITIALIZED',
            'phone_number' => '+2290197000000',
            'request' => '{}',
        ]);

        $this->withToken($this->token)
            ->postJson('/api/payment_status', ['reference' => 'FEDA-REF-1'])
            ->assertStatus(200)
            ->assertExactJson([
                'message' => 'Transaction trouvée',
                'status' => 'SUCCESSFUL',
            ]);
    }

    public function test_request_payment_contract_for_mtn(): void
    {
        $uuid = '22222222-2222-4222-8222-222222222222';
        Http::fake([
            'https://proxy.momoapi.mtn.com/collection/token/' => Http::response(['access_token' => 'tok'], 200),
            'https://proxy.momoapi.mtn.com/collection/v1_0/requesttopay' => Http::sequence()
                ->push('', 202)
                ->push('{"code":"PAYER_NOT_FOUND"}', 404),
        ]);

        $this->withToken($this->token)
            ->postJson('/api/request_payment', [
                'payment_service' => 'MTN MOMO PAY',
                'payment_info' => [
                    'phone_number' => '+229 01 97 00 00 00',
                    'amount' => 1000,
                    'reference' => $uuid,
                ],
            ])
            ->assertStatus(200)
            ->assertJson([
                'message' => 'Transaction initialisée',
                'reference' => $uuid,
                'code' => 202,
            ])
            ->assertJsonStructure(['message', 'reference', 'request', 'response', 'code']);

        $this->withToken($this->token)
            ->postJson('/api/request_payment', [
                'payment_service' => 'MTN MOMO PAY',
                'payment_info' => [
                    'phone_number' => '+2290197000000',
                    'amount' => 1000,
                    'reference' => '33333333-3333-4333-8333-333333333333',
                ],
            ])
            ->assertStatus(500)
            ->assertJson([
                'message' => 'Transaction non initialisée ',
                'result' => [
                    'code' => 404,
                    'response' => '{"code":"PAYER_NOT_FOUND"}',
                    'reference' => '33333333-3333-4333-8333-333333333333',
                ],
            ]);
    }

    public function test_request_payment_contract_for_fedapay_and_low_amount(): void
    {
        FedapayCustomer::create([
            'firstname' => 'Awa',
            'lastname' => 'Kone',
            'email' => 'awa@example.com',
            'number' => '+2290197000000',
            'country' => 'bj',
            'feda_id' => 10,
        ]);

        $fedaTxObj = (object) ['id' => 202];
        $gateway = Mockery::mock(FedaPayGateway::class);
        $gateway->shouldReceive('configure')->twice();
        $gateway->shouldReceive('retrieveCustomer')->once()->with(10)->andReturn((object) ['id' => 10]);
        $gateway->shouldReceive('createTransaction')->once()->andReturn($fedaTxObj);
        $gateway->shouldReceive('generateTransactionToken')->once()->andReturn((object) ['token' => 'tok_feda']);
        $gateway->shouldReceive('sendTransactionNowWithToken')->once()->andReturn((object) ['ok' => true]);
        $this->app->instance(FedaPayGateway::class, $gateway);

        $this->withToken($this->token)
            ->postJson('/api/request_payment', [
                'payment_service' => 'FEDAPAY',
                'payment_info' => ['amount' => 50],
            ])
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Veuillez choisir un montant superieur a 100']);

        $this->withToken($this->token)
            ->postJson('/api/request_payment', [
                'payment_service' => 'FEDAPAY',
                'payment_info' => [
                    'reference' => 'CMD-FEDA-REQ',
                    'amount' => 1500,
                    'mode' => 'moov',
                    'phone_number' => '+2290197000000',
                    'customer_info' => [
                        'email' => 'awa@example.com',
                        'firstname' => 'Awa',
                        'lastname' => 'Kone',
                    ],
                ],
            ])
            ->assertStatus(200)
            ->assertJson([
                'message' => 'Transaction initialisée',
                'reference' => 'CMD-FEDA-REQ',
                'code' => 0,
            ]);
    }

    public function test_store_transaction_only_contract_handles_other_mode_entry_point_default_callback_and_idempotence(): void
    {
        $fedaTxObj1 = (object) ['id' => 123456];
        $fedaTxObj2 = (object) ['id' => 654321];
        $gateway = Mockery::mock(FedaPayGateway::class);
        $gateway->shouldReceive('configure')->times(5);
        $gateway->shouldReceive('createCustomer')->once()->andReturn((object) ['id' => 789]);
        $gateway->shouldReceive('createTransaction')->twice()->andReturn($fedaTxObj1, $fedaTxObj2);
        $gateway->shouldReceive('generateTransactionToken')->once()->with($fedaTxObj1)->andReturn((object) [
            'url' => 'https://process.fedapay.com/tok_other',
        ]);
        $this->app->instance(FedaPayGateway::class, $gateway);

        $firstResponse = $this->withToken($this->token)
            ->postJson('/api/store_transaction_only', [
                'payment_info' => [
                    'reference' => 'CMD-2026-0001',
                    'amount' => 5000,
                    'phone_number' => '+2290197000000',
                    'mode' => 'other_celtiis',
                    'customer_info' => [
                        'email' => 'a@b.com',
                        'firstname' => 'Awa',
                        'lastname' => 'Koné',
                        'country' => 'bj',
                        'number' => '+2290197000000',
                    ],
                ],
            ]);

        $firstResponse->assertStatus(200)
            ->assertJson([
                'message' => 'Transaction created',
                'redirect_url' => 'https://process.fedapay.com/tok_other',
                'transaction' => [
                    'feda_transaction_id' => 123456,
                    'feda_customer_id' => 789,
                    'reference' => 'CMD-2026-0001',
                    'initial_reference' => 'CMD-2026-0001',
                    'origin' => 'youpilab.com/components',
                    'service' => 'FEDAPAY',
                    'type' => 'CREATE PAYMENT URL',
                    'status' => 'PENDING',
                    'phone_number' => '+2290197000000',
                    'amount' => '5000',
                    'feda_payment_mode' => 'other_celtiis',
                    'response' => '',
                    'request' => '',
                    'callback_url' => 'TRANSACTION STATUS :status',
                ],
            ]);

        // Idempotence: second call returns existing transaction without creating a second row
        $secondResponse = $this->withToken($this->token)
            ->postJson('/api/store_transaction_only', [
                'payment_info' => [
                    'reference' => 'CMD-2026-0001',
                    'amount' => 5000,
                    'phone_number' => '+2290197000000',
                ],
            ]);

        $secondResponse->assertStatus(200)
            ->assertJson([
                'message' => 'Transaction created',
                'redirect_url' => route('entry_point', ['reference' => 'CMD-2026-0001']),
            ]);
        $this->assertSame(1, Transaction::where('reference', 'CMD-2026-0001')->count());

        // Direct mode (not "other") points to entry_point
        $this->withToken($this->token)
            ->postJson('/api/store_transaction_only', [
                'payment_info' => [
                    'reference' => 'CMD-2026-0002',
                    'amount' => 1000,
                    'phone_number' => '0197000000',
                    'mode' => 'mtn_open',
                    'callback_url' => 'https://client.com/retour?status=:status',
                    'customer_info' => [
                        'email' => 'a@b.com',
                        'firstname' => 'Awa',
                        'lastname' => 'Koné',
                        'country' => 'bj',
                        'number' => '+2290197000000',
                    ],
                ],
            ])
            ->assertStatus(200)
            ->assertJson([
                'message' => 'Transaction created',
                'redirect_url' => route('entry_point', ['reference' => 'CMD-2026-0002']),
            ]);
    }

    public function test_store_transaction_only_whmcs_redirects_with_encoded_payment_info(): void
    {
        $response = $this->withToken($this->token)
            ->post('/api/store_transaction_only_whmcs', [
                'invoice_id' => 'INV-42',
                'phone' => '+2290197000000',
                'amount' => '15000',
                'callback_url' => 'https://youpihost.com/cb',
                'email' => 'host@example.com',
                'first_name' => 'Jean',
                'last_name' => 'Dupont',
                'country' => 'BJ',
            ]);

        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('is_youpihostplateform=1', $location);
        $this->assertStringContainsString('payment_info=', $location);
    }

    public function test_init_payment_is_csrf_exempt_and_returns_exact_contract(): void
    {
        $uuid = '44444444-4444-4444-8444-444444444444';
        Http::fake([
            'https://proxy.momoapi.mtn.com/collection/token/' => Http::response(['access_token' => 'tok'], 200),
            'https://proxy.momoapi.mtn.com/collection/v1_0/requesttopay' => Http::sequence()
                ->push('', 202)
                ->push('Bad', 400),
        ]);

        // Use post() without CSRF token to verify VerifyCsrfToken exclusion
        $this->withToken($this->token)
            ->post('/init_payment', [
                'payment_service' => 'MTN MOMO PAY',
                'payment_info' => [
                    'phone_number' => '+2290197000000',
                    'amount' => 1000,
                    'reference' => $uuid,
                ],
            ])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'Payment initialisé ']);

        $this->withToken($this->token)
            ->postJson('/init_payment', [
                'payment_service' => 'MTN MOMO PAY',
                'payment_info' => [
                    'phone_number' => '+2290197000000',
                    'amount' => 1000,
                    'reference' => '55555555-5555-4555-8555-555555555555',
                ],
            ])
            ->assertStatus(500)
            ->assertJson([
                'message' => 'Paiement non initialisée',
                'result' => [
                    'code' => 400,
                    'response' => 'Bad',
                ],
            ]);

        $this->withToken($this->token)
            ->postJson('/init_payment', [
                'payment_service' => 'FEDAPAY',
                'payment_info' => ['amount' => 50],
            ])
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Veuillez choisir un montant superieur a 100']);
    }

    public function test_cors_headers_are_applied_to_api_routes(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'https://youpilab.com',
        ])->postJson('/api/create_acess_token', [], [
            'X-GI-Pateform-Origin' => 'youpilab.com/components',
        ]);

        $response->assertStatus(200)
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }
}
