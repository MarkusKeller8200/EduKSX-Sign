<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Document;
use App\Models\Seal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Siegel über EduKSX-Connectors (apis/deepsign, POST /service/file/seal), Dienst nachgestellt. */
final class ProviderSealTest extends TestCase
{
    use RefreshDatabase;

    private const SEAL = '2c3d4e5f-6a7b-4c8d-9e0f-1a2b3c4d5e6f';

    private User $officer;

    /** @var list<array{id: string, name: string}> */
    private array $seals = [['id' => self::SEAL, 'name' => 'Schule']];

    protected function setUp(): void
    {
        parent::setUp();
        config(['sign.seal.driver' => 'connectors', 'sign.signature.connector_url' => 'https://connectors.example/deepsign', 'sign.signature.connector_api_key' => 'nur-fuer-tests']);
        $this->officer = $this->person(Role::SealOfficer);
    }

    private function provider(string $body, int $status = 200): void
    {
        Http::fake(fn (Request $r) => $r->method() === 'GET' ? Http::response(['modes' => [], 'seals' => $this->seals]) : Http::response($body, $status));
    }

    private function sealed(): string
    {
        return $this->pdf(0, 'beim Dienst versiegelt')."\n% /ByteRange [0 10 20 30]\n";
    }

    /** @return array<string, mixed>|null */
    private function order(): ?array
    {
        $post = Http::recorded(fn (Request $r): bool => $r->method() === 'POST')->first();

        return $post === null ? null : json_decode((string) collect($post[0]->data())->firstWhere('name', 'daten')['contents'], true);
    }

    public function test_sealed_file_is_stored_unchanged_and_recorded_as_real(): void
    {
        $sealed = $this->sealed();
        $this->provider($sealed, 201);
        $document = $this->upload($this->officer, $this->pdf())['data'];
        $id = $this->api($this->officer, 'POST', '/org/seals', ['document_id' => $document['id']])->assertCreated()->json('data.id');
        $this->assertSame(hash('sha256', $sealed), Document::query()->findOrFail($id)->currentVersion()->sha256);
        $seal = Seal::query()->sole();
        $this->assertSame(['connectors', false, 'advanced'], [$seal->provider, $seal->is_test, $seal->seal_level->value]);

        $order = $this->order();
        $this->assertSame([[self::SEAL], self::SEAL, 1], [$order['acceptSealIds'], $order['sealId'], $order['autographPosition']['pageNumber']]);
        // Höhe ab dem unteren Rand: 2 % Abstand oben, 6.5 % hoch auf einer Seite A4
        $this->assertEqualsWithDelta(842 * 0.915, $order['autographPosition']['y'], 1);
        // der Dateiname geht nicht an den Dienst
        Http::assertSent(fn (Request $r): bool => $r->method() !== 'POST' || ! str_contains($r->body(), 'Vertrag'));
    }

    public function test_invisible_seal_has_no_position(): void
    {
        $this->provider($this->sealed());
        $document = $this->upload($this->officer, $this->pdf())['data'];
        $this->api($this->officer, 'POST', '/org/seals', ['document_id' => $document['id'], 'is_visible' => false])->assertCreated();
        $this->assertArrayNotHasKey('autographPosition', $this->order());
    }

    public function test_errors_leave_nothing_behind_and_are_not_repeated(): void
    {
        $document = $this->upload($this->officer, $this->pdf())['data'];
        $answer = null;
        Http::fake(function (Request $r) use (&$answer) {
            return $r->method() === 'GET' ? Http::response(['seals' => $this->seals]) : Http::response(...$answer);
        });
        // Fehler, Freigabe nötig, JSON statt PDF, PDF ohne Siegel, Probelauf
        $answers = [['geheime Meldung', 502], [['fileKey' => 'x'], 202], [['fileKey' => 'x'], 201], [$this->pdf(), 200], [['probelauf' => true], 200]];
        foreach ($answers as $answer) {
            $this->api($this->officer, 'POST', '/org/seals', ['document_id' => $document['id']])->assertStatus(503)->assertDontSee('geheime');
        }
        $this->assertCount(count($answers), Http::recorded(fn (Request $r): bool => $r->method() === 'POST'));
        $this->assertSame([1, 0], [Document::query()->count(), Seal::query()->count()]);
    }

    public function test_only_the_level_of_the_certificate_and_a_clear_seal_are_used(): void
    {
        $this->provider($this->sealed());
        $document = $this->upload($this->officer, $this->pdf())['data'];
        $seal = fn (array $more = []) => $this->api($this->officer, 'POST', '/org/seals', ['document_id' => $document['id'], ...$more]);
        $seal(['seal_level' => 'qualified'])->assertStatus(422);
        $seal(['jurisdiction' => 'eidas'])->assertStatus(422);
        // mehrere Siegel: ohne SIGN_SEAL_ID wird keines erraten
        $this->seals[] = ['id' => 'anderes-siegel', 'name' => 'Gemeinde'];
        $seal()->assertStatus(503);
        $this->assertNull($this->order());
        config(['sign.seal.id' => 'anderes-siegel']);
        $seal()->assertCreated();
        $this->assertSame('anderes-siegel', $this->order()['sealId']);
    }

    public function test_check_command_looks_for_the_seal(): void
    {
        config(['sign.signature.driver' => 'connectors']);
        Http::fake(fn (Request $r) => match (true) {
            str_contains($r->url(), 'signature-options') => Http::response(['seals' => $this->seals]),
            $r->method() === 'GET' => Http::response(['version' => '0.5.0', 'konfiguriert' => true, 'schreiben' => true, 'loeschen' => true, 'webhook' => ['geheimnis' => false]]),
            default => Http::response(['probelauf' => true]),
        });
        $this->artisan('sign:signaturdienst')->expectsOutputToContain('ok    Siegel der Organisation')->assertSuccessful();
        $this->seals = [];
        $this->artisan('sign:signaturdienst')->expectsOutputToContain('FEHLT Siegel')->assertFailed();
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/file/seal'));
    }
}
