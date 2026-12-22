<?php

namespace Tests\Feature;

use App\Models\Plateform;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_routes_require_authentication(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/transactions')->assertRedirect('/admin/login');
    }

    public function test_admin_can_login_and_logout(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'secret123',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_plateform_transactions_are_isolated_by_origin(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $p1 = Plateform::create(['origin' => 'site1.com', 'name' => 'Site 1']);
        $p2 = Plateform::create(['origin' => 'site2.com', 'name' => 'Site 2']);

        Transaction::create([
            'reference' => 'REF-1',
            'initial_reference' => 'REF-1',
            'service' => 'MTN MOMO PAY',
            'origin' => $p1->origin,
            'type' => 'REQUEST PAYMENT FROM USER',
            'status' => 'SUCCESS',
            'phone_number' => '2290197000001',
            'amount' => '1500',
            'request' => '{}',
        ]);

        Transaction::create([
            'reference' => 'REF-2',
            'initial_reference' => 'REF-2',
            'service' => 'FEDAPAY',
            'origin' => $p2->origin,
            'type' => 'REQUEST PAYMENT FROM USER',
            'status' => 'PENDING',
            'phone_number' => '2290197000002',
            'amount' => '2500',
            'request' => '{}',
        ]);

        $response = $this->actingAs($user)->get("/admin/plateforms/{$p1->id}/transactions");
        $response->assertOk();
        $response->assertSee('REF-1');
        $response->assertDontSee('REF-2');
    }

    public function test_plateform_transactions_export_csv_and_detail_timeline(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $p1 = Plateform::create(['origin' => 'site1.com', 'name' => 'Site 1']);

        Transaction::create([
            'reference' => 'REF-100',
            'initial_reference' => 'REF-100',
            'service' => 'MTN MOMO PAY',
            'origin' => $p1->origin,
            'type' => 'REQUEST PAYMENT FROM USER',
            'status' => 'PENDING',
            'phone_number' => '2290197000001',
            'amount' => '1000',
            'request' => '{"amount":"1000"}',
            'response' => '{"status":"PENDING"}',
        ]);

        Transaction::create([
            'reference' => 'LOG-100',
            'initial_reference' => 'REF-100',
            'service' => 'MTN MOMO PAY',
            'origin' => $p1->origin,
            'type' => 'CHECK PAYMENT STATUS',
            'status' => 'SUCCESS',
            'phone_number' => '2290197000001',
            'request' => '{}',
            'response' => '{"status":"SUCCESSFUL"}',
        ]);

        $export = $this->actingAs($user)->get("/admin/plateforms/{$p1->id}/transactions/export");
        $export->assertOk();
        $this->assertStringContainsString('text/csv', (string) $export->headers->get('Content-Type'));
        $this->assertStringContainsString('REF-100', $export->streamedContent());

        $detail = $this->actingAs($user)->get('/admin/transactions/REF-100');
        $detail->assertOk();
        $detail->assertSee('REF-100');
        $detail->assertSee('LOG-100');
        $detail->assertSee('Vérifier le statut');
    }

    public function test_make_admin_and_refresh_pending_commands(): void
    {
        $this->artisan('pay:make-admin', ['name' => 'Super Admin', 'email' => 'super@example.com'])
            ->expectsQuestion('Mot de passe', 'password123')
            ->expectsQuestion('Confirmer le mot de passe', 'password123')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['email' => 'super@example.com']);

        config([
            'mtn.base_url' => 'https://mtn.test/collection',
            'mtn.target_environment' => 'mtnbenin',
            'mtn.api_user' => 'user',
            'mtn.api_key' => 'key',
            'mtn.subscription_key_primary' => 'sub1',
        ]);

        Http::fake([
            '*/token/' => Http::response(['access_token' => 'tok'], 200),
            '*/v1_0/requesttopay/REF-PEND' => Http::response(['status' => 'SUCCESSFUL'], 200),
        ]);

        Transaction::create([
            'reference' => 'REF-PEND',
            'initial_reference' => 'REF-PEND',
            'service' => 'MTN MOMO PAY',
            'origin' => 'site1.com',
            'type' => 'REQUEST PAYMENT FROM USER',
            'status' => 'PENDING',
            'phone_number' => '2290197000001',
            'amount' => '1000',
            'request' => '{"amount":"1000"}',
        ]);

        $this->artisan('pay:refresh-pending')->assertExitCode(0);

        $this->assertDatabaseHas('transactions', [
            'reference' => 'REF-PEND',
            'status' => 'SUCCESS',
        ]);
    }
}
