<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\JwtService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private function token(string $email = 'cliente2@bancoa.test', ?array $scopes = null): string
    {
        $this->seed(DatabaseSeeder::class);
        return app(JwtService::class)->issue(User::where('email', $email)->first(), $scopes)['access_token'];
    }

    public function test_requires_token_and_scope(): void
    {
        $this->getJson('/api/v1/accounts')->assertStatus(401);
        $t = $this->token(scopes: ['accounts:read']);
        $this->withToken($t)->getJson('/api/v1/accounts')->assertOk()->assertHeader('X-Correlation-ID');
        $this->withToken($t)->postJson('/api/v1/transfers', [], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(403);
    }

    public function test_idempotency_key_is_mandatory(): void
    {
        $t = $this->token();
        $this->withToken($t)->postJson('/api/v1/transfers', ['origin_account' => 'x', 'destination_account' => 'y', 'amount' => '1'])->assertStatus(422);
    }

    public function test_foreign_account_is_forbidden(): void
    {
        $t = $this->token();
        $other = User::where('email', 'cliente1@bancoa.test')->first()->accounts()->first();
        $this->withToken($t)->postJson(
            '/api/v1/transfers',
            ['origin_account' => $other->code, 'destination_account' => $other->code, 'amount' => '1'],
            ['Idempotency-Key' => (string) Str::uuid()]
        )->assertStatus(403);
    }

    public function test_revoked_token_gets_401(): void
    {
        $t = $this->token();
        $this->withToken($t)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($t)->getJson('/api/v1/accounts')->assertStatus(401);
    }
}
