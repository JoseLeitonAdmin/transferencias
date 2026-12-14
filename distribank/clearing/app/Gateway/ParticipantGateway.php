<?php

declare(strict_types=1);

namespace App\Gateway;

use App\Auth\ParticipantTokens;
use App\Domain\Exceptions\ParticipantOfflineException;
use App\Domain\Exceptions\ParticipantTimeoutException;
use App\Models\Participant;
use App\Services\CorrelationContext;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Adapter: HTTP + JWT hacia los bancos; traduce errores de transporte a excepciones de negocio. */
class ParticipantGateway
{
    public function __construct(private readonly ParticipantTokens $tokens, private readonly CorrelationContext $correlation)
    {
    }

    /** IF-02: entrega el pacs.008 al banco beneficiario y devuelve su pacs.002 (cuerpo XML). Máx. 2 s. */
    public function deliverPacs008(Participant $p, string $xml): string
    {
        $response = $this->call($p, fn ($r) => $r->withBody($xml, 'application/xml; charset=UTF-8')->post($this->url($p, '/api/clearing/v1/inbound/pacs008')));

        return $response->body();
    }

    /** IF-03: notifica el pacs.002 final; solo HTTP 200 cuenta como entregado. */
    public function notifyPacs002(Participant $p, string $xml): void
    {
        $response = $this->call($p, fn ($r) => $r->withBody($xml, 'application/xml; charset=UTF-8')->post($this->url($p, '/api/clearing/v1/inbound/pacs002')));
        if ($response->status() !== 200) {
            throw new \RuntimeException('El banco respondió HTTP '.$response->status());
        }
    }

    /** Salud del participante para el panel del operador. */
    public function health(Participant $p): bool
    {
        try {
            return Http::timeout(1)->connectTimeout(1)->get($this->url($p, '/health?scope=db'))->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    private function url(Participant $p, string $path): string
    {
        return rtrim($p->base_url, '/').$path;
    }

    private function call(Participant $p, callable $send): \Illuminate\Http\Client\Response
    {
        $request = Http::withToken($this->tokens->sign($p))
            ->withHeaders(['X-Correlation-ID' => $this->correlation->id(), 'Accept' => 'application/xml'])
            ->timeout(config('distribank.participant_timeout'))
            ->connectTimeout(config('distribank.participant_connect_timeout'));

        try {
            return $send($request);
        } catch (ConnectionException $e) {
            // Timeout con conexión establecida → AB05; rechazo, DNS o timeout de conexión → AB08 (fuera de línea).
            // Guzzle 8 no expone el contexto del handler: se distingue por el mensaje de cURL.
            $message = $e->getMessage();
            if (str_contains($message, 'cURL error 28') && str_contains($message, 'Operation timed out')) {
                throw new ParticipantTimeoutException();
            }
            throw new ParticipantOfflineException();
        }
    }
}
