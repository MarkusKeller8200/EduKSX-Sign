<?php

namespace App\Signature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Treiber «connectors»: Deepsign-API in EduKSX-Connectors (`apis/deepsign`, Vertrag in deren README):
 * POST /dokumente (multipart datei + auftrag), GET /dokumente/{id}, GET /dokumente/{id}/signiert (X-Sha256),
 * POST /dokumente/{id}/zurueckziehen, DELETE /dokumente/{id}; Schlüssel im Kopf X-API-Key; schreibende Aufrufe mit
 * ?probelauf=true, solange sign.signature.dry_run gilt.
 *
 * Positionen in PDF-Punkten (1/72 Zoll) ab der Ecke oben links. Ob der Anbieter Punkte oder Millimeter erwartet, ist am
 * Testkonto zu prüfen (Konzept Abschnitt 8).
 *
 * Keine Rohantworten, Adressen oder Inhalte in Ausnahmen oder Protokollen: Fehler werden auf feste
 * Codes abgebildet (SignatureException), die HTTP-Ausnahmen von Laravel (mit Antworttext) werden nicht verwendet.
 */
final class ConnectorsSignatureService implements SignatureService
{
    private const ID_PATTERN = '/^[A-Za-z0-9-]{1,64}$/';

    private const STATUS = [
        'entwurf' => 'draft', 'zur_unterschrift' => 'in_progress', 'unterschrieben' => 'signed',
        'zurueckgezogen' => 'withdrawn', 'abgelehnt' => 'rejected',
    ];

    private const SIGNEE_STATUS = [
        'wartet' => 'waiting', 'eingeladen' => 'invited', 'in_bearbeitung' => 'in_progress',
        'unterschrieben' => 'signed', 'abgelehnt' => 'rejected',
    ];

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly bool $dryRun,
        private readonly int $timeout = 60,
    ) {}

    public function provider(): string
    {
        return 'connectors';
    }

    public function create(SignatureDocument $document): CreatedDocument
    {
        $order = [
            'titel' => $document->title,
            'referenz' => $document->reference,
            'modus' => $document->level->value,
            'rechtsraum' => $document->jurisdiction->value,
            'starten' => true,
            'unterzeichnende' => array_map(fn (SigneeInput $s): array => [
                'email' => $s->email,
                'reihenfolge' => $s->order,
                'position' => [
                    'seite' => $s->page,
                    'x' => round($s->x, 1),
                    'y' => round($s->y, 1),
                    'breite' => round($s->width, 1),
                    'hoehe' => round($s->height, 1),
                ],
            ], $document->signees),
        ];
        if ($document->webhookUrl !== null) {
            $order['webhook_url'] = $document->webhookUrl;
        }
        $response = $this->call(fn (PendingRequest $http): Response => $http
            ->attach('datei', $document->pdf, 'dokument.pdf', ['Content-Type' => 'application/pdf'])
            ->post($this->write('/dokumente'), ['auftrag' => (string) json_encode($order, JSON_UNESCAPED_UNICODE)]));
        if ($response->status() === 200 && $response->json('probelauf') === true) {
            throw new SignatureException('dry_run');
        }
        if ($response->status() !== 201) {
            throw $response->status() === 409 ? new SignatureException('incomplete') : SignatureException::fromStatus($response->status());
        }
        $id = $response->json('dokument_id');
        if (! is_string($id) || preg_match(self::ID_PATTERN, $id) !== 1 || $response->json('vollstaendig') !== true) {
            throw new SignatureException('invalid_response');
        }
        $refs = array_fill(0, count($document->signees), null);
        foreach ((array) $response->json('unterzeichnende', []) as $signee) {
            $nr = is_array($signee) ? (int) ($signee['nr'] ?? 0) : 0;
            $ref = is_array($signee) ? ($signee['signee_id'] ?? null) : null;
            if ($nr >= 1 && $nr <= count($refs) && is_string($ref) && preg_match(self::ID_PATTERN, $ref) === 1) {
                $refs[$nr - 1] = $ref;
            }
        }

        return new CreatedDocument($id, array_values($refs));
    }

    public function status(string $documentId): RemoteStatus
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->get('/dokumente/'.self::id($documentId)));
        if ($response->status() !== 200) {
            throw SignatureException::fromStatus($response->status());
        }
        $status = self::STATUS[(string) $response->json('status')] ?? null;
        if ($status === null) {
            throw new SignatureException('invalid_response');
        }
        $signees = [];
        foreach ((array) $response->json('unterzeichnende', []) as $signee) {
            $ref = is_array($signee) ? ($signee['signee_id'] ?? null) : null;
            if (is_string($ref) && preg_match(self::ID_PATTERN, $ref) === 1) {
                $signees[$ref] = self::SIGNEE_STATUS[(string) ($signee['status'] ?? '')] ?? 'invited';
            }
        }

        return new RemoteStatus($status, $signees);
    }

    public function download(string $documentId): string
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->accept('application/pdf')->get('/dokumente/'.self::id($documentId).'/signiert'));
        if ($response->status() !== 200) {
            throw SignatureException::fromStatus($response->status());
        }
        $bytes = $response->body();
        $expected = strtolower(trim((string) $response->header('X-Sha256')));
        if (! str_starts_with($bytes, '%PDF-') || $expected === '' || ! hash_equals($expected, hash('sha256', $bytes))) {
            throw new SignatureException('hash_mismatch');
        }

        return $bytes;
    }

    public function withdraw(string $documentId): void
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->post($this->write('/dokumente/'.self::id($documentId).'/zurueckziehen')));
        if ($response->status() !== 200) {
            throw SignatureException::fromStatus($response->status());
        }
    }

    public function delete(string $documentId): void
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->delete($this->write('/dokumente/'.self::id($documentId))));
        if ($response->status() !== 200 && $response->status() !== 404) {
            throw SignatureException::fromStatus($response->status());
        }
    }

    /** @param  callable(PendingRequest): Response  $request */
    private function call(callable $request): Response
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            throw new SignatureException('not_configured');
        }
        try {
            return $request(Http::baseUrl($this->baseUrl)
                ->withHeaders(['X-API-Key' => $this->apiKey])
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout($this->timeout));
        } catch (ConnectionException) {
            throw new SignatureException('unreachable');
        }
    }

    private function write(string $path): string
    {
        return $this->dryRun ? $path.'?probelauf=true' : $path;
    }

    private static function id(string $documentId): string
    {
        if (preg_match(self::ID_PATTERN, $documentId) !== 1) {
            throw new SignatureException('invalid_request');
        }

        return $documentId;
    }
}
