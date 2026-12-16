<?php

namespace Tests\Feature;

use App\Models\Plateform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PlatformAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_acess_token_succeeds_for_allowed_origin_and_creates_plateform(): void
    {
        $response = $this->postJson('/api/create_acess_token', [], [
            'X-GI-Pateform-Origin' => 'youpilab.com/components',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['message', 'token'])
            ->assertJson(['message' => 'Success']);

        $token = $response->json('token');
        $this->assertIsString($token);
        $this->assertSame(60, strlen($token));

        $plateform = Plateform::where('origin', 'youpilab.com/components')->first();
        $this->assertNotNull($plateform);
        $this->assertSame('YoupiLab Components', $plateform->name);
        $this->assertSame($token, $plateform->api_token);
        $this->assertNotNull($plateform->token_created_at);
    }

    public function test_create_acess_token_rotates_token_and_invalidates_previous_token(): void
    {
        Route::middleware('auth.bearer_token')->post('/api/_test-protected', fn () => response()->json(['ok' => true]));

        $firstToken = $this->postJson('/api/create_acess_token', [], [
            'X-GI-Pateform-Origin' => 'youpihost.com',
        ])->assertStatus(200)->json('token');

        $secondToken = $this->postJson('/api/create_acess_token', [], [
            'X-GI-Pateform-Origin' => 'youpihost.com',
        ])->assertStatus(200)->json('token');

        $this->assertNotSame($firstToken, $secondToken);

        $this->withToken($firstToken)
            ->postJson('/api/_test-protected')
            ->assertStatus(403)
            ->assertExactJson(['message' => 'Unauthenticated']);

        $this->withToken($secondToken)
            ->postJson('/api/_test-protected')
            ->assertStatus(200)
            ->assertExactJson(['ok' => true]);
    }

    public function test_create_acess_token_returns_403_when_origin_missing_or_not_allowed(): void
    {
        $this->postJson('/api/create_acess_token')
            ->assertStatus(403)
            ->assertExactJson(['message' => 'Unauthorized']);

        $this->postJson('/api/create_acess_token', [], [
            'X-GI-Pateform-Origin' => '',
        ])
            ->assertStatus(403)
            ->assertExactJson(['message' => 'Unauthorized']);

        $this->postJson('/api/create_acess_token', [], [
            'X-GI-Pateform-Origin' => 'evil.example.com',
        ])
            ->assertStatus(403)
            ->assertExactJson(['message' => 'Unauthorized']);
    }

    public function test_create_acess_token_returns_200_with_exception_message_on_internal_error(): void
    {
        Config::set('constants.ALLOWED_ORIGINS', ['broken.example.com']);
        Config::set('constants.PLATEFORMS_NAME', []);

        $response = $this->postJson('/api/create_acess_token', [], [
            'X-GI-Pateform-Origin' => 'broken.example.com',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['message']);
        $this->assertStringContainsString('Undefined array key', $response->json('message'));
    }

    public function test_bearer_middleware_rejects_missing_empty_and_unknown_tokens(): void
    {
        Route::middleware('auth.bearer_token')->post('/api/_test-protected', fn () => response()->json(['ok' => true]));

        Plateform::create([
            'origin' => 'pay.generalinvasion.com',
            'name' => 'GENERAL INVASION SARL',
            'api_token' => null,
        ]);

        $this->postJson('/api/_test-protected')
            ->assertStatus(403)
            ->assertExactJson(['message' => 'Unauthenticated']);

        $this->postJson('/api/_test-protected', [], ['Authorization' => 'Bearer '])
            ->assertStatus(403)
            ->assertExactJson(['message' => 'Unauthenticated']);

        $this->withToken('invalid-token')
            ->postJson('/api/_test-protected')
            ->assertStatus(403)
            ->assertExactJson(['message' => 'Unauthenticated']);
    }
}
