<?php

namespace Tests\Feature;

use App\Enums\ProcessStatus;
use App\Models\Document;
use App\Models\SignatureProcess;
use App\Models\User;
use App\Processes\Maintenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Treiber «connectors» gegen den nachgestellten Vertrag von EduKSX-Connectors (apis/deepsign). */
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
                $request->method() === 'POST' => Http::response(self::created(), 201),
                str_ends_with($request->url(), '/signiert') => Http::response($signed, 200, ['X-Sha256' => hash('sha256', $signed)]),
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
            str_ends_with($r->url(), '/signiert') => Http::response('%PDF-verändert', 200, ['X-Sha256' => hash('sha256', 'anderes')]),
            default => Http::response(['status' => 'unterschrieben', 'unterzeichnende' => []]),
        });
        $process = $this->send();
        $this->travel(20)->minutes();
        app(Maintenance::class)->continueRunning();
        $this->assertSame(ProcessStatus::Running, $process->refresh()->status);
        $this->assertNull($process->result_document_id);
    }
}
