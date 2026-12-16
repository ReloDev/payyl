<?php

namespace Tests\Unit;

use App\Models\Transaction;
use App\Repositories\MTNMoMoRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MTNMoMoRepositoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Config::set('mtn', [
            'base_url' => 'https://proxy.momoapi.mtn.com/collection',
            'target_environment' => 'mtnbenin',
            'api_user' => 'test-user',
            'api_key' => 'test-key',
            'subscription_key_primary' => 'primary-sub-key',
            'subscription_key_secondary' => 'secondary-sub-key',
            'callback_url' => 'https://example.com/mtn/callback',
        ]);
    }

    public function test_get_payment_reference_generates_unique_uuid_v4(): void
    {
        $repo = new MTNMoMoRepository();
        $ref = $repo->getPaymentReference();

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $ref
        );
    }

    public function test_request_payment_json_success_creates_transaction_and_strips_plus_and_spaces(): void
    {
        Http::fake([
            'https://proxy.momoapi.mtn.com/collection/token/' => Http::response([
                'access_token' => 'mtn-access-token',
                'token_type' => 'access_token',
                'expires_in' => 3600,
            ], 200),
            'https://proxy.momoapi.mtn.com/collection/v1_0/requesttopay' => Http::response('', 202),
        ]);

        $repo = new MTNMoMoRepository();
        $uuid = '11111111-1111-4111-8111-111111111111';

        $response = $repo->request_payment([
            'phone_number' => '+229 01 97 00 00 00',
            'amount' => 1500,
            'reference' => $uuid,
            'callback_url' => 'https://client.test/cb?status=:status',
            'comment' => 'Commande test',
            'customer_email' => 'client@example.com',
        ], 'youpilab.com/components', 'json');

        $this->assertSame(200, $response->getStatusCode());
        $payload = $response->getData(true);
        $this->assertSame('Transaction initialisée', $payload['message']);
        $this->assertSame($uuid, $payload['reference']);
        $this->assertSame(202, $payload['code']);

        Http::assertSent(function (ClientRequest $request): bool {
            if (! str_ends_with($request->url(), '/v1_0/requesttopay')) {
                return true;
            }

            $body = json_decode($request->body(), true);

            return $request->header('Ocp-Apim-Subscription-Key')[0] === 'primary-sub-key'
                && $request->header('X-Reference-Id')[0] === '11111111-1111-4111-8111-111111111111'
                && $body['payer']['partyId'] === '2290197000000'
                && $body['payerMessage'] === 'Transaction éffectuée'
                && $body['amount'] === '1500';
        });

        $tx = Transaction::where('reference', $uuid)->first();
        $this->assertNotNull($tx);
        $this->assertSame('MTN MOMO PAY', $tx->service);
        $this->assertSame('INITIALIZED', $tx->status);
        $this->assertSame('1500', $tx->amount);
        $this->assertSame('+229 01 97 00 00 00', $tx->phone_number);
        $this->assertSame('Commande test', $tx->comment);
        $this->assertSame('client@example.com', $tx->customer_email);
    }

    public function test_request_payment_retries_with_secondary_subscription_key_on_401(): void
    {
        Http::fake([
            'https://proxy.momoapi.mtn.com/collection/token/' => function (ClientRequest $request) {
                $key = $request->header('Ocp-Apim-Subscription-Key')[0] ?? '';
                if ($key === 'primary-sub-key') {
                    return Http::response(['message' => 'Unauthorized'], 401);
                }

                return Http::response(['access_token' => 'secondary-token'], 200);
            },
            'https://proxy.momoapi.mtn.com/collection/v1_0/requesttopay' => Http::response('', 202),
        ]);

        $repo = new MTNMoMoRepository();
        $result = $repo->request_payment([
            'phone_number' => '0197000000',
            'amount' => 500,
            'reference' => '22222222-2222-4222-8222-222222222222',
        ], 'youpilab.com/components', 'array');

        $this->assertSame([], $result);
        Http::assertSent(fn (ClientRequest $req) => str_ends_with($req->url(), '/v1_0/requesttopay')
            && $req->header('Ocp-Apim-Subscription-Key')[0] === 'secondary-sub-key'
        );
    }

    public function test_request_payment_non_202_returns_500_json_or_array_result(): void
    {
        Http::fake([
            'https://proxy.momoapi.mtn.com/collection/token/' => Http::response(['access_token' => 'tok'], 200),
            'https://proxy.momoapi.mtn.com/collection/v1_0/requesttopay' => Http::response('Bad Request', 400),
        ]);

        $repo = new MTNMoMoRepository();
        $uuid = '33333333-3333-4333-8333-333333333333';

        $jsonResp = $repo->request_payment([
            'phone_number' => '0197000000',
            'amount' => 500,
            'reference' => $uuid,
        ], 'youpilab.com/components', 'json');

        $this->assertSame(500, $jsonResp->getStatusCode());
        $data = $jsonResp->getData(true);
        $this->assertSame('Transaction non initialisée ', $data['message']);
        $this->assertSame(400, $data['result']['code']);

        $arrayResp = $repo->request_payment([
            'phone_number' => '0197000000',
            'amount' => 500,
            'reference' => $uuid,
        ], 'youpilab.com/components', 'array');

        $this->assertSame(400, $arrayResp['code']);
        $this->assertSame('Bad Request', $arrayResp['response']);
        $this->assertSame(0, Transaction::count());
    }

    public function test_check_payment_status_handles_missing_uninitialized_unknown_and_success(): void
    {
        $repo = new MTNMoMoRepository();

        // Missing transaction
        $missing = $repo->payment_status('unknown-ref', 'youpilab.com/components');
        $this->assertSame(500, $missing->getStatusCode());
        $this->assertSame(['message' => 'Transaction inexistante'], $missing->getData(true));

        // Uninitialized transaction (empty request)
        $uninitRef = '44444444-4444-4444-8444-444444444444';
        Transaction::create([
            'reference' => $uninitRef,
            'initial_reference' => $uninitRef,
            'origin' => 'youpilab.com/components',
            'service' => 'MTN MOMO PAY',
            'type' => 'CREATE PAYMENT URL',
            'status' => 'PENDING',
            'phone_number' => '+2290197000000',
            'request' => '',
        ]);

        $uninit = $repo->payment_status($uninitRef, 'youpilab.com/components');
        $this->assertSame(500, $uninit->getStatusCode());
        $this->assertSame(['message' => 'Transaction non initialisée'], $uninit->getData(true));

        // Initialized transaction -> status null
        $initRef = '55555555-5555-4555-8555-555555555555';
        $tx = Transaction::create([
            'reference' => $initRef,
            'initial_reference' => $initRef,
            'origin' => 'youpilab.com/components',
            'service' => 'MTN MOMO PAY',
            'type' => 'REQUEST PAYMENT FROM USER',
            'status' => 'INITIALIZED',
            'phone_number' => '+2290197000000',
            'request' => '{"amount":"1000"}',
        ]);

        Http::fake([
            'https://proxy.momoapi.mtn.com/collection/token/' => Http::response(['access_token' => 'tok'], 200),
            "https://proxy.momoapi.mtn.com/collection/v1_0/requesttopay/{$initRef}" => Http::sequence()
                ->push(['note' => 'no-status'], 200)
                ->push(['status' => 'SUCCESSFUL'], 200),
        ]);

        $unknownStatus = $repo->payment_status($initRef, 'youpilab.com/components');
        $this->assertSame(500, $unknownStatus->getStatusCode());
        $this->assertSame(['message' => 'Status inconnu', 'status' => null], $unknownStatus->getData(true));

        $successStatus = $repo->payment_status($initRef, 'youpilab.com/components');
        $this->assertSame(200, $successStatus->getStatusCode());
        $this->assertSame(['message' => 'Transaction trouvée', 'status' => 'SUCCESSFUL'], $successStatus->getData(true));

        $tx->refresh();
        $this->assertSame('SUCCESS', $tx->status);

        $log = Transaction::where('type', 'CHECK PAYMENT STATUS')->first();
        $this->assertNotNull($log);
        $this->assertNull($log->initial_reference);
        $this->assertSame('SUCCESS', $log->status);
    }

    public function test_account_balance_returns_formatted_balance_and_logs_transaction(): void
    {
        Http::fake([
            'https://proxy.momoapi.mtn.com/collection/token/' => Http::response(['access_token' => 'tok'], 200),
            'https://proxy.momoapi.mtn.com/collection/v1_0/account/balance' => Http::response([
                'availableBalance' => '150000',
                'currency' => 'XOF',
            ], 200),
        ]);

        $repo = new MTNMoMoRepository();
        $response = $repo->account_balance('youpilab.com/components');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([
            'message' => 'Transaction effectuée',
            'balance' => '150000 XOF',
        ], $response->getData(true));

        $log = Transaction::where('type', 'CHECK ACCOUNT BALANCE')->first();
        $this->assertNotNull($log);
        $this->assertSame('MTN MOMO PAY', $log->service);
        $this->assertSame('SUCCESS', $log->status);
        $this->assertSame('', $log->phone_number);
        $this->assertSame('{}', $log->request);
    }
}
