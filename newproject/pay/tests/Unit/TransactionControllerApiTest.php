<?php

namespace Tests\Unit;

use App\Http\Controllers\TransactionController;
use App\Models\Plateform;
use App\Models\Transaction;
use App\Repositories\FedaPayRepository;
use App\Repositories\MTNMoMoRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class TransactionControllerApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_helper_methods_return_configured_constants(): void
    {
        $mtn = Mockery::mock(MTNMoMoRepository::class);
        $feda = Mockery::mock(FedaPayRepository::class);
        $controller = new TransactionController($mtn, $feda);

        $this->assertSame('MTN MOMO PAY', $controller->getPaymentServiceName());
        $this->assertSame('CREATE PAYMENT URL', $controller->getTransactionType('create_payment_url'));
        $this->assertSame('INITIALIZED', $controller->getTransactionStatus('initialized'));
    }

    public function test_account_balance_dispatches_to_matching_repository(): void
    {
        Plateform::create([
            'origin' => 'youpilab.com/components',
            'name' => 'YoupiLab Components',
            'api_token' => 'unit-token-1',
        ]);

        $mtn = Mockery::mock(MTNMoMoRepository::class);
        $mtn->shouldReceive('account_balance')
            ->once()
            ->with('youpilab.com/components')
            ->andReturn(response()->json(['message' => 'Transaction effectuée', 'balance' => '5000 XOF'], 200));

        $feda = Mockery::mock(FedaPayRepository::class);
        $feda->shouldReceive('account_balance')
            ->once()
            ->with('youpilab.com/components')
            ->andReturn(response()->json(['message' => 'Transaction effectuée', 'balance' => 1200, 'balances' => []], 200));

        $controller = new TransactionController($mtn, $feda);

        $mtnRequest = Request::create('/api/account_balance', 'POST', ['payment_service' => 'MTN MOMO PAY']);
        $mtnRequest->headers->set('Authorization', 'Bearer unit-token-1');
        $this->assertSame(200, $controller->account_balance($mtnRequest)->getStatusCode());

        $fedaRequest = Request::create('/api/account_balance', 'POST', ['payment_service' => 'FEDAPAY']);
        $fedaRequest->headers->set('Authorization', 'Bearer unit-token-1');
        $this->assertSame(200, $controller->account_balance($fedaRequest)->getStatusCode());
    }

    public function test_init_payment_returns_expected_responses_for_success_failure_and_unknown_service(): void
    {
        Plateform::create([
            'origin' => 'youpilab.com/components',
            'name' => 'YoupiLab Components',
            'api_token' => 'unit-token-2',
        ]);

        $mtn = Mockery::mock(MTNMoMoRepository::class);
        $mtn->shouldReceive('request_payment')
            ->once()
            ->andReturn([]);
        $mtn->shouldReceive('request_payment')
            ->once()
            ->andReturn(['code' => 400, 'response' => 'err']);

        $feda = Mockery::mock(FedaPayRepository::class);
        $controller = new TransactionController($mtn, $feda);

        $okReq = Request::create('/init_payment', 'POST', [
            'payment_service' => 'MTN MOMO PAY',
            'payment_info' => ['phone_number' => '0197000000', 'amount' => 500, 'reference' => 'uuid-1'],
        ]);
        $okReq->headers->set('Authorization', 'Bearer unit-token-2');
        $okResp = $controller->init_payment($okReq);
        $this->assertSame(200, $okResp->getStatusCode());
        $this->assertSame(['message' => 'Payment initialisé '], $okResp->getData(true));

        $failReq = Request::create('/init_payment', 'POST', [
            'payment_service' => 'MTN MOMO PAY',
            'payment_info' => ['phone_number' => '0197000000', 'amount' => 500, 'reference' => 'uuid-2'],
        ]);
        $failReq->headers->set('Authorization', 'Bearer unit-token-2');
        $failResp = $controller->init_payment($failReq);
        $this->assertSame(500, $failResp->getStatusCode());
        $this->assertSame('Paiement non initialisée', $failResp->getData(true)['message']);

        $unknownReq = Request::create('/init_payment', 'POST', [
            'payment_service' => 'STRIPE',
            'payment_info' => ['amount' => 500],
        ]);
        $unknownReq->headers->set('Authorization', 'Bearer unit-token-2');
        $unknownResp = $controller->init_payment($unknownReq);
        $this->assertSame(500, $unknownResp->getStatusCode());
        $this->assertSame('Payment Service STRIPE not found ', $unknownResp->getData(true)['result']['error']);
    }

    public function test_payment_status_selects_latest_transaction_and_handles_missing_reference(): void
    {
        Plateform::create([
            'origin' => 'youpilab.com/components',
            'name' => 'YoupiLab Components',
            'api_token' => 'unit-token-3',
        ]);

        Transaction::create([
            'reference' => 'REF-OLD',
            'initial_reference' => 'REF-INIT',
            'origin' => 'youpilab.com/components',
            'service' => 'MTN MOMO PAY',
            'type' => 'CREATE PAYMENT URL',
            'status' => 'PENDING',
            'phone_number' => '+2290197000000',
            'request' => '',
        ]);

        Transaction::create([
            'reference' => 'REF-NEW',
            'initial_reference' => 'REF-INIT',
            'origin' => 'youpilab.com/components',
            'service' => 'FEDAPAY',
            'type' => 'REQUEST PAYMENT FROM USER',
            'status' => 'INITIALIZED',
            'phone_number' => '+2290197000000',
            'request' => '{}',
            'feda_transaction_id' => 99,
        ]);

        $mtn = Mockery::mock(MTNMoMoRepository::class);
        $feda = Mockery::mock(FedaPayRepository::class);
        $feda->shouldReceive('payment_status')
            ->once()
            ->with('REF-INIT', 'youpilab.com/components')
            ->andReturn(response()->json(['message' => 'Transaction trouvée', 'status' => 'SUCCESSFUL'], 200));

        $controller = new TransactionController($mtn, $feda);

        $req = Request::create('/api/payment_status', 'POST', ['reference' => 'REF-INIT']);
        $req->headers->set('Authorization', 'Bearer unit-token-3');
        $resp = $controller->payment_status($req);
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertSame(['message' => 'Transaction trouvée', 'status' => 'SUCCESSFUL'], $resp->getData(true));

        $missingReq = Request::create('/api/payment_status', 'POST', ['reference' => 'DOES-NOT-EXIST']);
        $missingReq->headers->set('Authorization', 'Bearer unit-token-3');
        $missingResp = $controller->payment_status($missingReq);
        $this->assertSame(500, $missingResp->getStatusCode());
        $this->assertSame(['message' => 'Transaction inexistante'], $missingResp->getData(true));
    }
}
