<?php

namespace Tests\Feature;

use App\Accounts\DepartedAccounts;
use App\Accounts\PersonExport;
use App\Enums\ProcessStatus;
use App\Enums\Role;
use App\Mail\AccountDeletionAnnounced;
use App\Models\Document;
use App\Models\SavedSignature;
use App\Models\Seal;
use App\Models\SignatureProcess;
use App\Models\User;
use App\Processes\Maintenance;
use App\Processes\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Löschfristen (Issue 16) und freiwillig gespeicherte Unterschrift (SG8, Issue 13). */
final class RetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_departed_accounts_are_announced_and_deleted_after_ninety_days(): void
    {
        Mail::fake();
        [$admin, $gone, $active] = [$this->person(Role::Admin), $this->person(), $this->person()];
        $this->upload($gone, $this->pdf());
        $this->signedIn($admin)->put("/admin/konten/{$gone->id}/status", ['active' => false])->assertSessionHasNoErrors();
        $this->travel(75)->days();
        $this->prune();
        Mail::assertNothingQueued();
        $this->travel(2)->days();
        $this->prune();
        $this->prune();
        Mail::assertQueued(AccountDeletionAnnounced::class, 1);
        Mail::assertQueued(AccountDeletionAnnounced::class, fn (AccountDeletionAnnounced $mail): bool => $mail->hasTo($admin->email) && ! str_contains($mail->render(), $gone->name));
        $this->flushSession();
        $this->signedIn($admin)->get('/admin/konten')->assertInertia(fn (AssertableInertia $page) => $page->where('users', fn ($users): bool => collect($users)->whereNotNull('deletion_at')->pluck('id')->all() === [$gone->id]));
        $this->assertNotNull(User::query()->find($gone->id));
        $this->travel(15)->days();
        $this->prune();
        $this->assertNull(User::query()->find($gone->id));
        $this->assertNotNull(User::query()->find($active->id));
        $this->assertSame([], Storage::disk(config('sign.files.disk'))->allFiles());
        $this->assertSame(1, DB::table('security_events')->where('action', 'account.deleted')->count());
    }

    public function test_long_disabled_accounts_are_never_deleted_without_notice(): void
    {
        Mail::fake();
        $gone = $this->person(state: ['disabled_at' => now()->subYear()]);
        $this->prune();
        $this->assertNotNull(User::query()->find($gone->id));
        $this->travel(13)->days();
        $this->prune();
        $this->assertNotNull(User::query()->find($gone->id));
        $this->travel(2)->days();
        $this->prune();
        $this->assertNull(User::query()->find($gone->id));
    }

    public function test_unlocking_stops_the_deletion_and_zero_turns_it_off(): void
    {
        Mail::fake();
        $admin = $this->person(Role::Admin);
        $back = $this->person(state: ['disabled_at' => now()->subYear()]);
        $this->prune();
        $this->signedIn($admin)->put("/admin/konten/{$back->id}/status", ['active' => true]);
        $this->put("/admin/konten/{$back->id}/status", ['active' => false]);
        $this->assertNull($back->refresh()->deletion_announced_at);
        config(['sign.retention.departed_account_days' => 0]);
        $this->travel(2)->years();
        $this->prune();
        $this->assertNotNull(User::query()->find($back->id));
        $this->assertNull(DepartedAccounts::dueAt($back));
    }

    public function test_evidence_goes_after_ten_years_and_documents_stay(): void
    {
        $owner = $this->person(Role::SealOfficer);
        $document = $this->upload($owner, $this->pdf())['data'];
        $this->api($owner, 'POST', '/org/seals', ['document_id' => $document['id']])->assertCreated();
        foreach (['done', 'draft'] as $title) {
            $id = $this->api($owner, 'POST', '/org/signature-processes', ['document_id' => $document['id']])->assertCreated()->json('data.id');
            SignatureProcess::query()->findOrFail($id)->forceFill(['title' => $title])->save();
        }
        app(ProcessService::class)->close(SignatureProcess::query()->where('title', 'done')->sole(), ProcessStatus::Withdrawn);
        $documents = Document::query()->count();
        $this->travelTo(now()->addYears(10)->subDay());
        $this->prune();
        $this->assertSame([2, 1], [SignatureProcess::query()->count(), Seal::query()->count()]);
        $this->travel(2)->days();
        $this->prune();
        $this->assertSame(['draft'], SignatureProcess::query()->pluck('title')->all());
        $this->assertSame(0, Seal::query()->count());
        $this->assertSame($documents, Document::query()->count());
    }

    public function test_saved_signature_is_voluntary_encrypted_and_private(): void
    {
        [$user, $other] = [$this->person(), $this->person(Role::Admin)];
        $content = 'strokes:100x50;1,1 20,30|40,10';
        $this->api($user, 'GET', '/me/saved-signature')->assertOk()->assertJsonPath('data.content', null);
        $this->api($user, 'PUT', '/me/saved-signature', ['content' => 'strokes:10x10;99,1'])->assertUnprocessable();
        $this->api($user, 'PUT', '/me/saved-signature', ['content' => 'Alt'])->assertOk();
        $this->api($user, 'PUT', '/me/saved-signature', ['content' => $content])->assertOk()->assertJsonPath('data.content', $content);
        $this->assertStringNotContainsString('strokes', (string) DB::table('saved_signatures')->sole()->content);
        $this->assertStringNotContainsString('strokes', (string) DB::table('data_changes')->get()->toJson());
        $this->api($other, 'GET', '/me/saved-signature')->assertJsonPath('data.content', null);
        $this->assertNull(app(PersonExport::class)->data($user)['saved_signature'], 'Einsicht durch die Administration');
        $this->signedIn($user);
        $this->assertSame($content, app(PersonExport::class)->data($user)['saved_signature']);
        $this->api($other, 'DELETE', '/me/saved-signature')->assertNoContent();
        $this->assertSame(1, SavedSignature::query()->count());
        $this->api($user, 'DELETE', '/me/saved-signature')->assertNoContent();
        $this->assertSame(0, SavedSignature::query()->count());
    }

    private function prune(): void
    {
        app(Maintenance::class)->prune();
    }
}
