<?php

namespace Tests\Feature;

use App\Accounts\AccountService;
use App\Enums\DocumentStatus;
use App\Enums\ProcessStatus;
use App\Enums\Role;
use App\Mail\SignatureRequested;
use App\Mail\SigningCode;
use App\Models\Document;
use App\Models\SignatureProcess;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Processes\Maintenance;
use App\Support\Refused;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class SignatureProcessTest extends TestCase
{
    use RefreshDatabase;

    private function etag(array $object): array
    {
        return ['If-Match' => '"'.$object['id'].'.'.$object['lock_version'].'"'];
    }

    /** @param  list<array<string, mixed>>  $people */
    private function draft(User $owner, array $people, array $values = [], ?string $pdf = null): array
    {
        $document = $this->upload($owner, $pdf ?? $this->pdf(2))['data'];
        $process = $this->api($owner, 'POST', '/org/signature-processes', ['document_id' => $document['id']])->assertCreated()->json('data');

        return $this->patchJson('/api/v1/org/signature-processes/'.$process['id'], ['participants' => $people] + $values, $this->etag($process))->assertOk()->json('data');
    }

    private function send(User $owner, array $process): array
    {
        $this->signedIn($owner);
        $process = $this->postJson("/api/v1/org/signature-processes/{$process['id']}/placeholders")->assertOk()->json('data');

        return $this->postJson("/api/v1/org/signature-processes/{$process['id']}/sending", [], $this->etag($process))->assertOk()->json('data');
    }

    private function sign(User $person): void
    {
        $request = SignatureRequest::query()->where('user_id', $person->id)->where('status', 'open')->sole();
        $code = '';
        $this->api($person, 'POST', "/me/signature-requests/{$request->id}/verification-code")->assertStatus(202);
        Mail::assertSent(SigningCode::class, function (SigningCode $mail) use (&$code): bool {
            preg_match('/Code: (\d{6})/', html_entity_decode($mail->render()), $m);
            $code = $m[1] ?? '';

            return true;
        });
        $this->api($person, 'POST', "/me/signature-requests/{$request->id}/signing", ['verification_code' => $code])->assertOk()->assertJsonPath('data.status', 'signed');
    }

    private function signer(User $user): array
    {
        return ['user_id' => $user->id, 'participant_role' => 'signer'];
    }

    public function test_two_people_sign_one_after_the_other(): void
    {
        Mail::fake();
        [$owner, $first, $second] = [$this->person(), $this->person(), $this->person()];
        $process = $this->send($owner, $this->draft($owner, [$this->signer($first), $this->signer($second)], ['signing_order' => 'sequential']));
        $this->assertSame('running', $process['status']);
        $this->assertTrue(Document::query()->findOrFail($process['document_id'])->isLocked());
        Mail::assertQueued(SignatureRequested::class, 1);
        $this->assertSame([$first->id], SignatureRequest::query()->pluck('user_id')->all(), 'Die zweite Person kommt erst nach der ersten.');

        $this->sign($first);
        $this->sign($second);

        $done = SignatureProcess::query()->sole();
        $this->assertSame(ProcessStatus::Completed, $done->status);
        $result = Document::query()->findOrFail($done->result_document_id);
        $this->assertSame('Vertrag_sign.pdf', $result->name);
        $this->assertSame(DocumentStatus::Signed, $result->status);
        $this->assertSame($done->result_sha256, $result->currentVersion()->sha256);
        $this->assertSame(Document::query()->findOrFail($done->document_id)->folder_id, $result->folder_id, 'Ergebnis im Ordner des Originals');
        foreach ([$first, $second] as $person) {
            $this->assertSame('Unterzeichnet erhalten', Document::query()->where('user_id', $person->id)->sole()->folder?->name);
        }

        $file = (string) tempnam(sys_get_temp_dir(), 'sign');
        file_put_contents($file, $this->signedIn($owner)->get("/api/v1/me/documents/{$result->id}/content")->streamedContent());
        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' -');
        $this->assertStringContainsString($first->name, $text);
        $this->assertStringContainsString('ohne Rechtswirkung', $text);
        unlink($file);
        $this->get("/api/v1/org/signature-processes/{$done->id}/protocol")->assertOk();
    }

    public function test_leaving_people_keep_running_processes_and_the_evidence_of_others(): void
    {
        Mail::fake();
        [$owner, $first, $second] = [$this->person(), $this->person(), $this->person()];
        $process = $this->send($owner, $this->draft($owner, [$this->signer($first), $this->signer($second)]));
        $accounts = app(AccountService::class);
        $second->forceFill(['disabled_at' => now()])->save();
        $reason = null;
        try {
            $accounts->delete($second);
        } catch (Refused $e) {
            $reason = $e->reason;
        }
        $this->assertSame('account_in_use', $reason);
        $second->forceFill(['disabled_at' => null])->save();
        $this->sign($first);
        $this->sign($second);
        $row = SignatureProcess::query()->findOrFail($process['id']);
        $this->assertSame(ProcessStatus::Completed, $row->status);
        $this->travel(91)->days();
        app(Maintenance::class)->prune();
        $this->assertNull($row->refresh()->work_storage_key);

        $owner->forceFill(['disabled_at' => now()])->save();
        $accounts->delete($owner);
        $this->assertSame($owner->name, $row->refresh()->senderLabel());
    }

    public function test_decline_unlocks_the_original_and_tells_nobody_else(): void
    {
        Mail::fake();
        [$owner, $person] = [$this->person(), $this->person()];
        $this->send($owner, $this->draft($owner, [$this->signer($person), $this->signer($this->person())], ['signing_order' => 'parallel']));
        $request = SignatureRequest::query()->where('user_id', $person->id)->sole();
        $this->api($person, 'POST', "/me/signature-requests/{$request->id}/signing", ['is_declined' => true])->assertStatus(422);
        $this->api($person, 'POST', "/me/signature-requests/{$request->id}/signing", ['is_declined' => true, 'decline_reason' => 'Pensum stimmt nicht'])->assertOk();
        $process = SignatureProcess::query()->sole();
        $this->assertSame(ProcessStatus::Declined, $process->status);
        $this->assertFalse(Document::query()->sole()->isLocked());
        $this->assertSame(0, SignatureRequest::query()->where('status', 'open')->count());
        // Dokument ist nach dem Abbruch auch für Beteiligte nicht mehr lesbar
        foreach (SignatureRequest::query()->get() as $closed) {
            $this->api(User::query()->findOrFail($closed->user_id), 'GET', "/me/signature-requests/{$closed->id}")->assertOk()->assertJsonPath('data.is_readable', false);
            $this->api(User::query()->findOrFail($closed->user_id), 'GET', "/me/signature-requests/{$closed->id}/content")->assertNotFound();
        }
    }

    public function test_withdraw_and_wrong_codes(): void
    {
        Mail::fake();
        [$owner, $person] = [$this->person(), $this->person()];
        $process = $this->send($owner, $this->draft($owner, [$this->signer($person)], [], $this->pdf(1)));
        $request = SignatureRequest::query()->sole();
        $path = "/me/signature-requests/{$request->id}";
        $this->api($person, 'POST', $path.'/signing')->assertStatus(422);
        $this->api($person, 'POST', $path.'/verification-code')->assertStatus(202);
        for ($i = 0; $i < 5; $i++) {
            $this->api($person, 'POST', $path.'/signing', ['verification_code' => 'abcdef'])->assertStatus(422);
        }
        $this->assertSame('open', $request->refresh()->status->value);
        $this->api($this->person(), 'GET', $path)->assertNotFound();

        $this->signedIn($owner);
        $now = $this->getJson('/api/v1/org/signature-processes/'.$process['id'])->json('data');
        $this->postJson("/api/v1/org/signature-processes/{$process['id']}/withdrawal", [], $this->etag($now))->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->api($person, 'POST', $path.'/signing', ['verification_code' => '123456'])->assertStatus(409);
    }

    public function test_approver_before_signer_without_code_and_field(): void
    {
        Mail::fake();
        [$owner, $boss, $person] = [$this->person(), $this->person(), $this->person()];
        $this->send($owner, $this->draft($owner, [['user_id' => $boss->id, 'participant_role' => 'approver'], $this->signer($person)], [], $this->pdf(1)));
        $request = SignatureRequest::query()->where('user_id', $boss->id)->sole();
        $this->api($boss, 'POST', "/me/signature-requests/{$request->id}/signing")->assertOk()->assertJsonPath('data.status_label', $request->refresh()->status->label());
        $this->sign($person);
        $this->assertSame(ProcessStatus::Completed, SignatureProcess::query()->sole()->status);
    }

    public function test_incomplete_or_foreign_processes_are_refused(): void
    {
        Mail::fake();
        $owner = $this->person();
        $document = $this->upload($owner, $this->pdf())['data'];
        $process = $this->api($owner, 'POST', '/org/signature-processes', ['document_id' => $document['id']])->assertCreated()->json('data');
        $this->postJson("/api/v1/org/signature-processes/{$process['id']}/sending", [], $this->etag($process))->assertStatus(422);
        $this->patchJson('/api/v1/org/signature-processes/'.$process['id'], ['participants' => [['email' => 'fremd@aussen.example', 'display_name' => 'Fremd', 'participant_role' => 'signer']]], $this->etag($process))->assertStatus(422);
        $other = $this->person();
        $this->api($other, 'GET', '/org/signature-processes/'.$process['id'])->assertNotFound();
        $this->api($other, 'POST', '/org/signature-processes', ['document_id' => $document['id']])->assertNotFound();
        $this->signedIn($owner)->deleteJson('/api/v1/org/signature-processes/'.$process['id'], [], $this->etag($process))->assertNoContent();
    }

    public function test_nothing_is_sent_without_a_signature_service(): void
    {
        config(['sign.signature.driver' => 'off']);
        $owner = $this->person();
        $document = $this->upload($owner, $this->pdf())['data'];
        $process = $this->api($owner, 'POST', '/org/signature-processes', ['document_id' => $document['id']])->assertCreated()->json('data');
        $process = $this->patchJson('/api/v1/org/signature-processes/'.$process['id'], ['participants' => [$this->signer($owner)], 'fields' => [['participant' => 1, 'page_index' => 0, 'x_percent' => 10, 'y_percent' => 50, 'width_percent' => 30, 'height_percent' => 6]]], $this->etag($process))->assertOk()->json('data');
        $this->postJson("/api/v1/org/signature-processes/{$process['id']}/sending", [], $this->etag($process))->assertStatus(503);
    }

    public function test_reminders_and_expiry(): void
    {
        Mail::fake();
        [$owner, $person] = [$this->person(), $this->person()];
        $this->send($owner, $this->draft($owner, [$this->signer($person)], ['due_on' => now()->addDays(10)->toDateString(), 'reminder_days' => 3], $this->pdf(1)));
        $maintenance = app(Maintenance::class);
        $this->assertSame(0, $maintenance->remind());
        $this->travel(3)->days();
        $this->assertSame(1, $maintenance->remind());
        $this->assertSame(0, $maintenance->remind());
        $this->travel(38)->days();
        $maintenance->prune();
        $this->assertSame(ProcessStatus::Expired, SignatureProcess::query()->sole()->status);
        $this->assertFalse(Document::query()->sole()->isLocked());
    }

    public function test_seal_after_signature(): void
    {
        Mail::fake();
        $owner = $this->person(Role::SealOfficer);
        $this->send($owner, $this->draft($owner, [$this->signer($owner)], ['seal_after' => true], $this->pdf(1)));
        $this->sign($owner);
        $this->assertSame(['Vertrag.pdf', 'Vertrag_sign.pdf', 'Vertrag_sign_seal.pdf'], Document::query()->where('user_id', $owner->id)->orderBy('name')->pluck('name')->all());
        $staff = $this->person();
        $process = $this->draft($staff, [$this->signer($staff)]);
        $this->patchJson('/api/v1/org/signature-processes/'.$process['id'], ['seal_after' => true], $this->etag($process))->assertForbidden();
    }
}
