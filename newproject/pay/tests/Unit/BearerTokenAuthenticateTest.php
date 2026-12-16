<?php

namespace Tests\Unit;

use App\Http\Middleware\BearerTokenAuthenticate;
use App\Models\Plateform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class BearerTokenAuthenticateTest extends TestCase
{
    use RefreshDatabase;

    public function test_middleware_rejects_missing_and_empty_bearer_token_even_when_null_token_platform_exists(): void
    {
        Plateform::create([
            'origin' => 'pay.generalinvasion.com',
            'name' => 'GENERAL INVASION SARL',
            'api_token' => null,
        ]);

        $middleware = new BearerTokenAuthenticate();
        $next = fn () => response()->json(['ok' => true], 200);

        $noHeaderResponse = $middleware->handle(Request::create('/api/test', 'POST'), $next);
        $this->assertSame(403, $noHeaderResponse->getStatusCode());
        $this->assertSame('{"message":"Unauthenticated"}', $noHeaderResponse->getContent());

        $emptyHeaderRequest = Request::create('/api/test', 'POST', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ',
        ]);
        $emptyHeaderResponse = $middleware->handle($emptyHeaderRequest, $next);
        $this->assertSame(403, $emptyHeaderResponse->getStatusCode());
        $this->assertSame('{"message":"Unauthenticated"}', $emptyHeaderResponse->getContent());
    }

    public function test_middleware_rejects_unknown_token_and_allows_valid_token(): void
    {
        $token = str_repeat('a', 60);
        $plateform = Plateform::create([
            'origin' => 'youpilab.com/components',
            'name' => 'YoupiLab Components',
            'api_token' => $token,
        ]);

        $middleware = new BearerTokenAuthenticate();
        $next = fn () => response()->json(['ok' => true], 200);

        $badRequest = Request::create('/api/test', 'POST', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.str_repeat('b', 60),
        ]);
        $badResponse = $middleware->handle($badRequest, $next);
        $this->assertSame(403, $badResponse->getStatusCode());

        $goodRequest = Request::create('/api/test', 'POST', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);
        $goodResponse = $middleware->handle($goodRequest, $next);
        $this->assertSame(200, $goodResponse->getStatusCode());
        $this->assertSame('{"ok":true}', $goodResponse->getContent());

        $resolved = BearerTokenAuthenticate::resolvePlateform($goodRequest);
        $this->assertNotNull($resolved);
        $this->assertSame($plateform->id, $resolved->id);
    }
}
