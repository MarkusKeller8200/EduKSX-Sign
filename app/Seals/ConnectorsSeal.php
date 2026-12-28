<?php

namespace App\Seals;

use App\Signature\SignatureException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Siegel der Organisation bei DeepSign über EduKSX-Connectors (`apis/deepsign`): GET /overview/signature-options nennt die
 * Siegel, POST /service/file/seal (multipart datei + daten) bringt eines an und liefert die Datei gleich zurück. Dieselbe
 * Adresse und derselbe Schlüssel wie beim Signaturdienst.
 *
 * Position in PDF-Punkten ab der Ecke unten links wie bei den Unterschriftsfeldern. Fehler nur als feste Codes
 * (SignatureException). Jeder Aufruf kann kosten, darum wird nie von selbst wiederholt.
 */
final class ConnectorsSeal
{
    /** Grenze von DeepSign je Dokument. */
    public const MAX_BYTES = 40 * 1024 * 1024;

    private const ID_PATTERN = '/^[A-Za-z0-9-]{1,64}$/';

    private readonly string $baseUrl;

    public function __construct(
        string $baseUrl,
        private readonly string $apiKey,
        private readonly string $sealId,
        private readonly bool $dryRun,
        private readonly int $timeout = 60,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /** @param  array{pageNumber: int, x: float, y: float, width: float, height: float}|null  $position  ohne Angabe unsichtbar */
    public function apply(string $pdf, ?array $position): string
    {
        $id = $this->sealId();
        $order = ['acceptSealIds' => [$id], 'sealId' => $id];
        if ($position !== null) {
            $order['autographPosition'] = $position;
        }
        $response = $this->call(fn (PendingRequest $http): Response => $http->accept('application/pdf, application/json')
            ->attach('datei', $pdf, 'dokument.pdf', ['Content-Type' => 'application/pdf'])
            ->post('/service/file/seal'.($this->dryRun ? '?probelauf=true' : ''), ['daten' => (string) json_encode($order)]));
        if ($response->status() === 200 && $response->json('probelauf') === true) {
            throw new SignatureException('dry_run');
        }
        if ($response->status() === 202) {
            // der Dienst verlangt eine Freigabe durch eine Person; das geht ohne Aufsicht nicht
            throw new SignatureException('incomplete');
        }
        if (! $response->successful()) {
            throw SignatureException::fromStatus($response->status());
        }
        if (! str_starts_with($response->body(), '%PDF-')) {
            throw new SignatureException('invalid_response');
        }

        return $response->body();
    }

    /** Kennung aus der Einstellung, sonst das einzige Siegel des Kontos. */
    public function sealId(): string
    {
        $available = $this->available();
        $id = $this->sealId !== '' ? $this->sealId : (count($available) === 1 ? $available[0] : '');
        if (! in_array($id, $available, true)) {
            throw new SignatureException('not_configured');
        }

        return $id;
    }

    /** @return list<string> Kennungen der Siegel, die das Konto benutzen darf */
    private function available(): array
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->get('/overview/signature-options'));
        if ($response->status() !== 200) {
            throw SignatureException::fromStatus($response->status());
        }
        $seals = $response->json('seals');
        if (! is_array($seals)) {
            throw new SignatureException('invalid_response');
        }
        $ids = array_map(fn (mixed $seal): mixed => is_array($seal) ? ($seal['id'] ?? null) : null, $seals);

        return array_values(array_filter($ids, fn (mixed $id): bool => is_string($id) && preg_match(self::ID_PATTERN, $id) === 1));
    }

    /** @param  callable(PendingRequest): Response  $request */
    private function call(callable $request): Response
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            throw new SignatureException('not_configured');
        }
        try {
            return $request(Http::baseUrl($this->baseUrl.'/api/v1')->withHeaders(['X-API-Key' => $this->apiKey])
                ->acceptJson()->connectTimeout(10)->timeout($this->timeout));
        } catch (ConnectionException) {
            throw new SignatureException('unreachable');
        }
    }
}
