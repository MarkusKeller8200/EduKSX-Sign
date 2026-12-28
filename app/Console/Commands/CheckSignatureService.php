<?php

namespace App\Console\Commands;

use App\Enums\Jurisdiction;
use App\Enums\SignatureLevel;
use App\Pdf\Overlay;
use App\Seals\ConnectorsSeal;
use App\Signature\ConnectorsSignatureService;
use App\Signature\SignatureDocument;
use App\Signature\SignatureException;
use App\Signature\SignatureService;
use App\Signature\SigneeInput;
use App\Support\Drivers;
use Illuminate\Console\Command;

/**
 * Nach dem Einrichten: Ist der Signaturdienst über EduKSX-Connectors erreichbar und vollständig eingerichtet? Der Auftrag
 * läuft nur als Probelauf mit erfundener Adresse; an DeepSign geht höchstens die Anmeldung, kein Dokument.
 */
final class CheckSignatureService extends Command
{
    protected $signature = 'sign:signaturdienst';

    protected $description = 'Anbindung an den Signaturdienst prüfen, ohne ein Dokument zu senden';

    private const REASONS = [
        'not_configured' => 'SIGN_SIGNATURE_CONNECTOR_URL und SIGN_SIGNATURE_CONNECTOR_API_KEY setzen.',
        'unreachable' => 'Die Adresse in SIGN_SIGNATURE_CONNECTOR_URL antwortet nicht.',
        'unauthorized' => 'EduKSX-Connectors lehnt den Schlüssel ab. Er muss gleich lauten wie DEEPSIGN_API_KEY dort.',
        'not_found' => 'Unter dieser Adresse gibt es keine Deepsign-API. Adresse ohne /api/v1 angeben; ohne DEEPSIGN_API_KEY bindet der Connector-Server sie nicht ein.',
        'invalid_response' => 'Die Antwort passt nicht zum Vertrag 2.0 von EduKSX-Connectors.',
        'invalid_request' => 'EduKSX-Connectors nimmt den Auftrag nicht an. Ist dort DEEPSIGN_WEBHOOK_SECRET gesetzt?',
    ];

    public function handle(SignatureService $service, ConnectorsSeal $seal, Overlay $overlay): int
    {
        if (Drivers::signature() !== 'connectors') {
            $this->warn('Der Signaturdienst ist nicht angeschlossen (SIGN_SIGNATURE_DRIVER='.Drivers::signature().').');

            return self::FAILURE;
        }
        try {
            $state = $service->check();
            $accepted = $this->dryRun($overlay);
        } catch (SignatureException $e) {
            $this->error(self::REASONS[$e->errorCode] ?? 'EduKSX-Connectors meldet einen Fehler ('.$e->errorCode.').');

            return self::FAILURE;
        }
        $this->info('EduKSX-Connectors antwortet (Deepsign-API '.$state->version.').');
        $this->line(($accepted ? 'ok    ' : 'FEHLT ').'Auftrag im Probelauf angenommen');
        $this->line(($state->configured ? 'ok    ' : 'FEHLT ').'Zugang zu DeepSign eingetragen (Client und Service-User)');
        $this->line(($state->signedIn ? 'ok    ' : 'FEHLT ').'Anmeldung bei DeepSign');
        $this->line(($state->canWrite ? 'ok    ' : 'FEHLT ').'Senden erlaubt (DEEPSIGN_SCHREIBEN=1)');
        $this->line(($state->canDelete ? 'ok    ' : 'Info  ').'Löschen nach der Abholung (DEEPSIGN_LOESCHEN=1), sonst löscht DeepSign nach 14 Tagen');
        $webhook = (string) config('sign.signature.webhook_secret') !== '' && $state->hasWebhookSecret;
        $this->line(($webhook ? 'ok    ' : 'Info  ').'Meldungen von DeepSign (DEEPSIGN_WEBHOOK_SECRET an beiden Orten), sonst Abfrage alle 15 Minuten');
        $sealReady = Drivers::seal() !== 'connectors' || $this->sealReady($seal);
        if (config('sign.signature.dry_run')) {
            $this->warn('SIGN_SIGNATURE_DRY_RUN ist eingeschaltet: Prozesse werden nicht gesendet.');
        }

        return $accepted && $state->signedIn && $state->canWrite && $sealReady ? self::SUCCESS : self::FAILURE;
    }

    /** Liest nur, welche Siegel das Konto benutzen darf; bringt keines an. */
    private function sealReady(ConnectorsSeal $seal): bool
    {
        try {
            $seal->sealId();
        } catch (SignatureException $e) {
            $this->line('FEHLT '.($e->errorCode === 'not_configured'
                ? 'Siegel bei DeepSign: keines oder mehrere gefunden. Bei mehreren SIGN_SEAL_ID setzen'
                : 'Siegel bei DeepSign: Abfrage misslungen ('.$e->errorCode.')'));

            return false;
        }
        $this->line('ok    Siegel der Organisation bei DeepSign gefunden');

        return true;
    }

    /** Probelauf erzwingen, unabhängig von der Einstellung. */
    private function dryRun(Overlay $overlay): bool
    {
        $service = new ConnectorsSignatureService((string) config('sign.signature.connector_url'), (string) config('sign.signature.connector_api_key'), true);
        try {
            $service->create(new SignatureDocument('Probelauf EduKSX-Sign', 'probelauf', $overlay->protocol('Probelauf', [], [], []), SignatureLevel::Advanced, Jurisdiction::Zertes, [
                new SigneeInput('probe@schule.example', 1, 1, 60, 60, 180, 50, 842),
            ]));
        } catch (SignatureException $e) {
            if ($e->errorCode === 'dry_run') {
                return true;
            }
            throw $e;
        }

        return false;
    }
}
