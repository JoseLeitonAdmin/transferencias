<?php

declare(strict_types=1);

namespace App\Clearing;

use App\Domain\Exceptions\ClearingTimeoutException;
use App\Domain\Exceptions\ClearingUnavailableException;
use App\Services\CorrelationContext;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Adapter: traduce el cliente HTTP y sus errores a excepciones de negocio (RF-05.5).
 * Conexión máx. 1 s, total máx. 3 s.
 */
class ClearingHttpTransport
{
    public function __construct(private readonly ServiceTokenSigner $signer, private readonly CorrelationContext $correlation)
    {
    }

    public function post(string $path, string $xml): TransportResponse
    {
        return $this->send(fn (PendingRequest $r, string $url) => $r->withBody($xml, 'application/xml; charset=UTF-8')->post($url), $path);
    }

    public function get(string $path): TransportResponse
    {
        return $this->send(fn (PendingRequest $r, string $url) => $r->get($url), $path);
    }

    private function send(callable $call, string $path): TransportResponse
    {
        $cfg = config('distribank.clearing');
        $url = rtrim((string) $cfg['url'], '/').$path;
        $request = Http::withToken($this->signer->sign($cfg['code']))
            ->withHeaders(['X-Correlation-ID' => $this->correlation->id(), 'Accept' => 'application/xml'])
            ->timeout($cfg['timeout'])
            ->connectTimeout($cfg['connect_timeout']);

        $t0 = hrtime(true);
        try {
            $response = $call($request, $url);
        } catch (ConnectionException $e) {
            throw $this->translate($e);
        }

        return new TransportResponse($response->status(), $response->body(), (int) ((hrtime(true) - $t0) / 1_000_000));
    }

    /**
     * Conexión rechazada, DNS o timeout de conexión: la cámara nunca recibió el mensaje → no disponible.
     * Timeout de operación con conexión establecida: la cámara pudo haberlo procesado → sin respuesta.
     * (Guzzle 8 no expone el contexto del handler: se distingue por el mensaje de cURL.)
     */
    private function translate(ConnectionException $e): \RuntimeException
    {
        $message = $e->getMessage();
        if (str_contains($message, 'cURL error 28') && str_contains($message, 'Operation timed out')) {
            return new ClearingTimeoutException();
        }

        return new ClearingUnavailableException();
    }
}
