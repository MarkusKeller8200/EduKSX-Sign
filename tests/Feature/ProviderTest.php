<?php

namespace Tests\Feature;

use App\Enums\ProcessStatus;
use App\Mail\SignatureReminder;
use App\Models\Document;
use App\Models\SignatureProcess;
use App\Models\User;
use App\Processes\Maintenance;
use App\Processes\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Treiber «connectors» gegen den nachgestellten Vertrag 2.0 von EduKSX-Connectors (apis/deepsign). */
final class ProviderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $signer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['sign.signature.driver' => 'connectors', 'sign.signature.connector_url' => 'https://connectors.example/deepsign', 'sign.signature.connector_api_key' => 'nur-fuer-tests']);
        [$this->owner, $this->signer] = [$this->person(), $this->person()];
    }

    private function send(): SignatureProcess
    {
        $document = $this->upload($this->owner, $this->pdf(1))['data'];
        $process = $this->api($this->owner, 'POST', '/org/signature-processes', ['document_id' => $document['id']])->assertCreated()->json('data');
        $tag = fn (array $p): array => ['If-Match' => '"'.$p['id'].'.'.$p['lock_version'].'"'];
        $path = '/api/v1/org/signature-processes/'.$process['id'];
        $this->patchJson($path, ['participants' => [['user_id' => $this->signer->id, 'participant_role' => 'signer']]], $tag($process))->assertOk();
        $process = $this->postJson($path.'/placeholders')->assertOk()->json('data');
        $this->postJson($path.'/sending', [], $tag($process))->assertOk();

        return SignatureProcess::query()->sole();
    }

    private static function created(): array
    {
        return ['dokument_id' => 'dok-1', 'vollstaendig' => true, 'unterzeichnende' => [['nr' => 1, 'signee_id' => 'sig-1']]];
    }

    public function test_document_is_sent_once_and_the_result_stays_unchanged(): void
    {
        $signed = $this->pdf(0, 'beim Dienst unterschrieben');
        $state = 'zur_unterschrift';
        Http::fake(function (Request $request) use (&$state, $signed) {
            return match (true) {
                $request->method() === 'DELETE' => Http::response(['geloescht' => true]),
                $request->method() === 'POST' => Http::response(self::created(), 201),
                str_ends_with($request->url(), '/api/v1/documents/dok-1/signed') => Http::response($signed, 200, ['X-Sha256' => hash('sha256', $signed)]),
                default => Http::response(['status' => $state, 'unterzeichnende' => [['signee_id' => 'sig-1', 'status' => $state === 'unterschrieben' ? 'unterschrieben' : 'eingeladen']]]),
            };
        });
        $process = $this->send();
        $this->assertSame('dok-1', $process->provider_reference);
        // weder Titel noch Dateiname oder Name gehen an den Dienst
        Http::assertSent(fn (Request $r): bool => $r->method() !== 'POST' || (! str_contains($r->body(), 'Vertrag') && ! str_contains($r->body(), $this->signer->name) && $r->hasHeader('X-API-Key')));

        $this->travel(20)->minutes();
        app(Maintenance::class)->continueRunning();
        $this->assertSame(ProcessStatus::Running, $process->refresh()->status);
        $state = 'unterschrieben';
        $this->travel(20)->minutes();
        app(Maintenance::class)->continueRunning();
        $this->assertSame(ProcessStatus::Completed, $process->refresh()->status);
        $this->assertSame(hash('sha256', $signed), Document::query()->findOrFail($process->result_document_id)->currentVersion()->sha256);
        $this->assertCount(1, Http::recorded(fn (Request $r): bool => $r->method() === 'POST'));
        // nach dem Ablegen beim Dienst gelöscht
        $this->assertCount(1, Http::recorded(fn (Request $r): bool => $r->method() === 'DELETE' && $r->url() === 'https://connectors.example/deepsign/api/v1/documents/dok-1'));
    }

    public function test_order_follows_the_contract_of_connectors(): void
    {
        Http::fake(['*' => Http::response(self::created(), 201)]);
        $process = $this->send();
        $request = Http::recorded()->sole()[0];
        $this->assertSame('https://connectors.example/deepsign/api/v1/documents', $request->url());
        $order = json_decode((string) collect($request->data())->firstWhere('name', 'auftrag')['contents'], true);
        $this->assertSame(['advanced', 'zertes', true], [$order['modus'], $order['rechtsraum'], $order['starten']]);
        // DeepSign zählt die Höhe ab dem unteren Rand, EduKSX-Sign ab dem oberen
        $field = $process->fields()->sole();
        $position = $order['unterzeichnende'][0]['position'];
        $height = $position['hoehe'] / $field->height_percent * 100;
        $this->assertEqualsWithDelta($height * (1 - ($field->y_percent + $field->height_percent) / 100), $position['y'], 1.0);
        $this->assertEqualsWithDelta(842, $height, 2);
    }

    public function test_simple_signatures_are_called_timestamp(): void
    {
        config(['sign.signature.levels' => ['simple']]);
        Http::fake(['*' => Http::response(self::created(), 201)]);
        $this->send();
        Http::assertSent(fn (Request $r): bool => str_contains($r->body(), '"modus":"timestamp"'));
    }

    public function test_reminder_and_withdrawal_go_through_the_provider(): void
    {
        Http::fake(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/documents') ? Http::response(self::created(), 201) : Http::response(['vollstaendig' => true]));
        $process = $this->send();
        $service = app(ProcessService::class);
        $this->assertSame(1, $service->remind($process));
        Mail::assertNothingQueued();
        $service->withdraw($process->refresh());
        $calls = Http::recorded()->map(fn (array $pair): string => $pair[0]->method().' '.str($pair[0]->url())->after('/api/v1'))->all();
        $this->assertSame(['POST /documents', 'POST /documents/dok-1/remind', 'POST /documents/dok-1/withdraw', 'DELETE /documents/dok-1'], $calls);
    }

    public function test_failed_reminder_at_the_provider_is_sent_by_the_module(): void
    {
        Http::fake(fn (Request $r) => str_ends_with($r->url(), '/remind') ? Http::response([], 502) : Http::response(self::created(), 201));
        app(ProcessService::class)->remind($this->send());
        Mail::assertQueued(SignatureReminder::class, 1);
    }

    public function test_too_large_documents_are_refused_before_sending(): void
    {
        Http::fake();
        $document = $this->upload($this->owner, $this->pdf(1))['data'];
        $process = $this->api($this->owner, 'POST', '/org/signature-processes', ['document_id' => $document['id']])->assertCreated()->json('data');
        $file = SignatureProcess::query()->sole()->work_storage_key;
        Storage::disk((string) config('sign.files.disk'))->put((string) $file, str_repeat('x', 41 * 1024 * 1024));
        $this->expectExceptionMessage('höchstens 40 MB');
        SignatureProcess::query()->sole()->update(['has_placeholders' => false]);
        app(ProcessService::class)->send(SignatureProcess::query()->findOrFail($process['id']));
    }

    public function test_webhook_refreshes_the_cached_state_first(): void
    {
        config(['app.url' => 'https://sign.example']);
        $order = null;
        Http::fake(function (Request $r) use (&$order) {
            if (str_ends_with($r->url(), '/documents')) {
                $order = json_decode((string) collect($r->data())->firstWhere('name', 'auftrag')['contents'], true);

                return Http::response(self::created(), 201);
            }

            return Http::response(['status' => 'zur_unterschrift', 'unterzeichnende' => []]);
        });
        $this->send();
        $body = '{"eventType":"signee-completed","documentId":"dok-1"}';
        $hash = hash_hmac('sha256', $body, 'nur-fuer-tests-webhook-geheimnis');
        $this->call('POST', (string) parse_url($order['webhook_url'], PHP_URL_PATH), server: ['HTTP_X_DEEPSIGN_SIGNATURE_256' => 'sha256='.$hash], content: $body)->assertOk();
        $calls = Http::recorded()->map(fn (array $pair): string => (string) str($pair[0]->url())->after('/api/v1'))->all();
        $this->assertSame(['/documents', '/webhook', '/documents/dok-1'], $calls);
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/webhook') && $r->body() === $body && $r->hasHeader('X-DeepSign-Signature-256', $hash));
    }

    public function test_check_command_sends_nothing_and_names_what_is_missing(): void
    {
        $ready = ['version' => '0.5.0', 'konfiguriert' => true, 'schreiben' => true, 'loeschen' => false, 'webhook' => ['geheimnis' => false]];
        $state = [...$ready, 'konfiguriert' => false];
        Http::fake(function (Request $r) use (&$state) {
            return $r->method() === 'GET' ? Http::response($state) : Http::response(['probelauf' => true]);
        });
        $this->artisan('sign:signaturdienst')->expectsOutputToContain('FEHLT Zugang zu DeepSign')->assertFailed();
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'limit=1'));
        $state = $ready;
        $this->artisan('sign:signaturdienst')->assertSuccessful();
        Http::assertNotSent(fn (Request $r): bool => $r->method() !== 'GET' && ! str_ends_with($r->url(), '?probelauf=true'));
    }

    public function test_failed_or_interrupted_orders_are_never_repeated(): void
    {
        Http::fake(['*' => Http::response([], 500)]);
        $process = $this->send();
        $this->assertSame(ProcessStatus::Failed, $process->status);
        $this->assertFalse(Document::query()->sole()->isLocked());
        Http::assertSentCount(1);

        // Lauf brach mitten im Auftrag ab: Vermerk steht, Kennung des Dienstes fehlt
        $process->forceFill(['status' => 'running', 'completed_at' => null, 'failure_code' => null, 'provider_checked_at' => now()])->save();
        $this->travel(10)->minutes();
        app(Maintenance::class)->continueRunning();
        $this->assertSame(ProcessStatus::Failed, $process->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_changed_results_are_refused(): void
    {
        Http::fake(fn (Request $r) => match (true) {
            $r->method() === 'POST' => Http::response(self::created(), 201),
            str_ends_with($r->url(), '/signed') => Http::response('%PDF-verändert', 200, ['X-Sha256' => hash('sha256', 'anderes')]),
            default => Http::response(['status' => 'unterschrieben', 'unterzeichnende' => []]),
        });
        $process = $this->send();
        $this->travel(20)->minutes();
        app(Maintenance::class)->continueRunning();
        $this->assertSame(ProcessStatus::Running, $process->refresh()->status);
        $this->assertNull($process->result_document_id);
    }
}
