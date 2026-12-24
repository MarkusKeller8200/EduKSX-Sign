<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Document;
use App\Models\SignatureCallback;
use App\Models\SignatureProcess;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Modules\Callbacks;
use EduKSX\Core\Events\Signer;
use EduKSX\Core\OrganizationContext;
use EduKSX\Core\Service\ServiceAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class ModuleApiTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/org/signature-processes/module-requests';

    /** @param  list<string>  $scopes */
    private function token(string $module, array $scopes, ?string $organization = null): string
    {
        $organization ??= (string) config('sign.organization_id');
        $admin = User::query()->where('role', Role::Admin->value)->first() ?? $this->person(Role::Admin);
        $service = app(ServiceAccounts::class);
        $account = $service->create($admin, $module, 'Test', $scopes, $organization);

        return $service->createToken($admin, $account, 'Test', 30)['plain'];
    }

    private function body(User $signer): array
    {
        return [
            'title' => 'Arbeitszeit 2026', 'file_name' => 'Arbeitszeit.pdf', 'file_base64' => base64_encode($this->pdf(1)), 'source_reference' => 'time/42', 'sender_label' => 'Arbeitszeit',
            'callback_url' => 'https://time.eduksx.example/rueckmeldung', 'participants' => [['email' => $signer->email, 'participant_role' => 'signer']],
        ];
    }

    public function test_module_gets_signature_once_and_is_told(): void
    {
        Mail::fake();
        Http::fake(['time.eduksx.example/*' => Http::response(null, 204)]);
        $signer = $this->person();
        $token = $this->token('time', ['sign:signature_processes.read', 'sign:signature_processes.write']);
        $body = $this->body($signer);
        $this->withToken($token)->postJson(self::PATH, $body)->assertStatus(422);
        $first = $this->withToken($token)->postJson(self::PATH, $body, ['Idempotency-Key' => 'a-1'])->assertCreated()->json('data');
        $this->assertSame('running', $first['status']);
        $again = $this->withToken($token)->postJson(self::PATH, $body, ['Idempotency-Key' => 'a-1'])->assertOk()->json('data');
        $this->assertSame($first['id'], $again['id']);
        $this->withToken($token)->postJson(self::PATH, ['title' => 'Anders'] + $body, ['Idempotency-Key' => 'a-1'])->assertStatus(409);
        $this->withToken($token)->getJson(self::PATH.'/'.$first['id'].'/result')->assertNotFound();
        $this->assertSame(1, SignatureProcess::query()->count());

        OrganizationContext::set((string) config('sign.organization_id'));
        config(['sign.signature.code_from_level' => 'qualified']);
        $request = SignatureRequest::query()->sole();
        $this->assertSame($signer->id, $request->user_id);
        $request->process->forceFill(['signature_level' => 'simple'])->save();
        $this->withToken('')->api($signer, 'POST', "/me/signature-requests/{$request->id}/signing")->assertOk();

        app('auth')->forgetGuards();
        $response = $this->withToken($token)->get(self::PATH.'/'.$first['id'].'/result')->assertOk();
        $this->assertSame($response->headers->get('X-Sha256'), hash('sha256', $response->streamedContent()));

        Callbacks::deliverDue();
        Http::assertSent(function (Request $sent): bool {
            Signer::verify($sent->header(Signer::HEADER)[0] ?? null, $sent->body(), ['test-schluessel-rueckmeldung-0123456789']);

            return $sent['type'] === 'sign.process.completed' && ! str_contains($sent->body(), '@');
        });
        $this->assertSame('delivered', SignatureCallback::query()->sole()->status->value);
    }

    public function test_modules_see_only_their_own_processes_and_need_the_scope(): void
    {
        Mail::fake();
        $token = $this->token('time', ['sign:signature_processes.read', 'sign:signature_processes.write']);
        $id = $this->withToken($token)->postJson(self::PATH, $this->body($this->person()), ['Idempotency-Key' => 'a-1'])->assertCreated()->json('data.id');
        $this->withToken($this->token('planner', ['sign:signature_processes.read']))->getJson(self::PATH.'/'.$id)->assertNotFound();
        $this->withToken($this->token('pacts', ['sign:seals.write']))->getJson(self::PATH.'/'.$id)->assertForbidden();
        $this->withToken('falsch')->getJson(self::PATH.'/'.$id)->assertUnauthorized();
        $this->withToken($this->token('fremd', ['sign:signature_processes.read'], self::OTHER_ORGANIZATION))->getJson(self::PATH.'/'.$id)->assertForbidden();
        $this->withToken($token)->postJson(self::PATH.'/'.$id.'/withdrawal')->assertOk()->assertJsonPath('data.status', 'withdrawn');
    }

    public function test_callback_only_to_allowed_hosts_and_nothing_is_left_after_errors(): void
    {
        $token = $this->token('time', ['sign:signature_processes.write']);
        $body = $this->body($this->person());
        foreach (['https://169.254.169.254/', 'https://time.eduksx.example.boese.example/', 'http://time.eduksx.example/'] as $url) {
            $this->withToken($token)->postJson(self::PATH, ['callback_url' => $url] + $body, ['Idempotency-Key' => md5($url)])->assertStatus(422);
        }
        $this->withToken($token)->postJson(self::PATH, ['participants' => [['email' => 'unbekannt@aussen.example', 'participant_role' => 'signer']]] + $body, ['Idempotency-Key' => 'x'])->assertStatus(422);
        $this->assertSame(0, SignatureProcess::query()->count());
    }

    public function test_module_seal_needs_the_switch(): void
    {
        $token = $this->token('time', ['sign:seals.write']);
        $file = fn (): array => ['file' => UploadedFile::fake()->createWithContent('a.pdf', $this->pdf())];
        $this->withToken($token)->post('/api/v1/org/seals/module-requests', $file(), ['Accept' => 'application/json'])->assertForbidden();
        config(['sign.seal.modules_allowed' => true]);
        $this->withToken($token)->post('/api/v1/org/seals/module-requests', $file(), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(0, Document::query()->count());
    }

    public function test_provider_webhook_needs_the_signature(): void
    {
        $body = '{"documentId":"1"}';
        $this->call('POST', '/webhooks/deepsign/abc', content: $body)->assertUnauthorized();
        $this->call('POST', '/webhooks/deepsign/abc', server: ['HTTP_X_DEEPSIGN_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'nur-fuer-tests-webhook-geheimnis')], content: $body)->assertOk();
    }
}
