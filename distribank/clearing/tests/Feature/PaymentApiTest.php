<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Payment;
use DistriBank\Iso20022\Builders\Pacs008Builder;
use DistriBank\Iso20022\Parsers\Pacs002Parser;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET_A = 'secret-a-secret-a-secret-a-secret-a-1234';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['0001' => 'A', '0002' => 'B'] as $code => $n) {
            Participant::query()->create(['code' => $code, 'name' => "Banco $n", 'base_url' => "http://bank-$n.test", 'secret' => $code === '0001' ? self::SECRET_A : 'secret-b-secret-b-secret-b-secret-b-1234', 'status' => Participant::ACTIVO]);
        }
    }

    private function token(string $iss = '0001', string $secret = self::SECRET_A, ?string $jti = null): string
    {
        return JWT::encode(['iss' => $iss, 'aud' => 'DCL', 'jti' => $jti ?? (string) Str::uuid(), 'iat' => time(), 'exp' => time() + 60], $secret, 'HS256');
    }

    private function xml(string $amount = '10.00', string $ccy = 'USD', string $creditorAgent = '0002', string $instructing = '0001', ?string $e2e = null): string
    {
        return (new Pacs008Builder())->messageId('M'.Str::random(12))->endToEndId($e2e ?? 'E'.Str::random(12))
            ->uetr((string) Str::uuid())->amount($amount, $ccy)
            ->agents($instructing, 'DCL', '0001', $creditorAgent)->debtor('Ana', 'EC00010000000003')
            ->creditor(null, 'EC00020000000003')->build();
    }

    private function send(string $xml, ?string $token = null)
    {
        return $this->call('POST', '/api/clearing/v1/payments', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.($token ?? $this->token()), 'CONTENT_TYPE' => 'application/xml', 'HTTP_ACCEPT' => 'application/xml',
        ], $xml);
    }

    private function reason($response): array
    {
        $r = (new Pacs002Parser())->parse($response->getContent());

        return [$r->status->code, $r->status->reason];
    }

    public function test_requires_valid_service_jwt_and_rejects_replay(): void
    {
        $this->call('POST', '/api/clearing/v1/payments', [], [], [], ['CONTENT_TYPE' => 'application/xml'], $this->xml())->assertStatus(401);
        $this->send($this->xml(), $this->token(secret: 'otro-secreto-otro-secreto-otro-1234567'))->assertStatus(401);
        $jti = (string) Str::uuid();
        Http::fake(fn () => throw new ConnectionException('cURL error 7: refused'));
        $this->send($this->xml(), $this->token(jti: $jti))->assertOk();
        $this->send($this->xml(), $this->token(jti: $jti))->assertStatus(401);
    }

    public function test_invalid_messages_are_rejected_with_iso_reasons(): void
    {
        $this->assertSame(['RJCT', 'FF01'], $this->reason($this->send('<no-xml')));
        $this->assertSame(['RJCT', 'FF01'], $this->reason($this->send(file_get_contents(__DIR__.'/../Fixtures/iso/pacs008_xxe.xml'))));
        $this->assertSame(['RJCT', 'FF01'], $this->reason($this->send(str_replace('<EndToEndId>', '<EndToEndIdX>', str_replace('</EndToEndId>', '</EndToEndIdX>', $this->xml())))));
        $this->assertSame(['RJCT', 'AM03'], $this->reason($this->send($this->xml(ccy: 'EUR'))));
        $this->assertSame(['RJCT', 'AM02'], $this->reason($this->send($this->xml('10000.01'))));
        $this->assertSame(['RJCT', 'RC01'], $this->reason($this->send($this->xml(creditorAgent: '0003'))));
    }

    public function test_instructing_agent_must_match_authenticated_sender(): void
    {
        $this->send($this->xml(instructing: '0002'))->assertStatus(403);
    }

    public function test_offline_beneficiary_yields_ab08_and_duplicate_is_idempotent(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect'));
        $xml = $this->xml(e2e: 'EDUP00000001');
        $this->assertSame(['RJCT', 'AB08'], $this->reason($this->send($xml)));
        $this->assertSame(['RJCT', 'AB08'], $this->reason($this->send($xml)));
        $this->assertSame(1, Payment::query()->where('end_to_end_id', 'EDUP00000001')->count());
    }

    public function test_status_query_is_limited_to_involved_participants(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: refused'));
        $this->send($this->xml(e2e: 'ESTATUS000001'))->assertOk();
        $get = fn (string $id, string $tok) => $this->call('GET', "/api/clearing/v1/payments/$id", [], [], [], ['HTTP_AUTHORIZATION' => "Bearer $tok", 'HTTP_ACCEPT' => 'application/xml']);
        $get('ESTATUS000001', $this->token())->assertOk();
        $get('NOEXISTE', $this->token())->assertStatus(404);
    }
}
