<?php

namespace Tests\Feature;

use App\Accounts\AccountService;
use App\Accounts\RestoredAccounts;
use App\Documents\DocumentService;
use App\Enums\Role;
use App\Models\Document;
use App\Models\User;
use App\Support\Erasures;
use EduKSX\Core\Erasure\ErasureRegister;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Sicherung und Löschregister (SGN-G-14). Das Zurückspielen selbst prüft eduksx/core; Probe: docs/BETRIEB.md. */
final class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->register = sys_get_temp_dir().'/sign-erasure-'.bin2hex(random_bytes(6));
        config(['eduksx.erasure.key' => ErasureRegister::generateKey(), 'eduksx.erasure.path' => $this->register]);
        ErasureRegister::initialize();
        Erasures::register();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->register);
        parent::tearDown();
    }

    public function test_deleted_accounts_and_documents_stay_deleted_after_a_restore(): void
    {
        [$gone, $stays] = [$this->person(), $this->person()];
        $this->upload($gone, $this->pdf());
        $gone->forceFill(['disabled_at' => now()])->save();
        $kept = $this->upload($stays, $this->pdf())['data']['id'];
        $removed = $this->upload($stays, $this->pdf())['data']['id'];
        $userRow = (array) DB::table('users')->where('id', $gone->id)->first();
        $documentRow = (array) DB::table('documents')->where('id', $removed)->first();

        app(AccountService::class)->delete($gone);
        Document::query()->withoutGlobalScopes()->findOrFail($removed)->delete();
        // So sieht es nach dem Zurückspielen einer älteren Sicherung aus
        DB::table('users')->insert($userRow);
        DB::table('documents')->insert($documentRow);
        ErasureRegister::apply();

        $this->assertNull(User::query()->find($gone->id));
        $this->assertSame([$kept], DB::table('documents')->pluck('id')->all());
        foreach (File::allFiles($this->register) as $file) {
            $this->assertStringNotContainsString($gone->email, $file->getContents());
        }
    }

    public function test_locks_roles_and_resets_after_the_backup_stay_in_force(): void
    {
        $accounts = app(AccountService::class);
        [$locked, $reset, $promoted] = [$this->person(), $this->person(), $this->person(Role::Admin)];
        $this->person(Role::Admin);
        $before = User::query()->get()->map(fn (User $u): array => $u->getRawOriginal())->all();
        $backup = now()->toImmutable();
        $accounts->setActive($locked, false);
        $accounts->resetAccess($reset);
        $accounts->update($promoted, $promoted->name, Role::Staff);
        foreach ($before as $row) {
            DB::table('users')->where('id', $row['id'])->update($row);
        }
        RestoredAccounts::apply($backup);

        $this->assertFalse($locked->refresh()->isActive());
        $this->assertFalse(Hash::check('geheim-geheim-geheim', (string) $reset->refresh()->password));
        $this->assertFalse($reset->hasTotp());
        $this->assertSame(Role::Staff, $promoted->refresh()->role);
    }

    public function test_an_undone_deletion_leaves_no_entry(): void
    {
        $user = $this->person();
        $id = $this->upload($user, $this->pdf())['data']['id'];
        rescue(fn () => DB::transaction(function () use ($id): void {
            Document::query()->findOrFail($id)->delete();
            throw new RuntimeException('abgebrochen');
        }), null, false);
        ErasureRegister::apply();
        $this->assertSame(1, DB::table('documents')->where('id', $id)->count());
    }

    public function test_the_converted_view_is_deleted_with_the_document(): void
    {
        $user = $this->person();
        $id = $this->upload($user, 'Beispiel', 'notiz.txt')['data']['id'];
        $this->api($user, 'GET', "/me/documents/{$id}/content?format=pdf")->assertOk();
        $disk = Storage::disk(config('sign.files.disk'));
        $this->assertCount(2, $disk->allFiles());
        $this->travel(2)->days();
        $this->artisan('sign:dateien-pruefen --aufraeumen')->assertSuccessful();
        $this->assertCount(2, $disk->allFiles());
        app(DocumentService::class)->delete(Document::query()->findOrFail($id));
        $this->assertSame([], $disk->allFiles());
    }

    public function test_missing_and_spare_files_are_reported(): void
    {
        $this->upload($this->person(), $this->pdf());
        $disk = Storage::disk(config('sign.files.disk'));
        $key = $disk->allFiles()[0];
        $this->artisan('sign:dateien-pruefen')->assertSuccessful();

        $disk->put('v1/verwaist', 'x');
        $this->artisan('sign:dateien-pruefen --aufraeumen')->assertSuccessful();
        $disk->assertExists('v1/verwaist');
        $this->travel(2)->days();
        $this->artisan('sign:dateien-pruefen --aufraeumen')->assertSuccessful();
        $disk->assertMissing('v1/verwaist');
        $disk->assertExists($key);

        $disk->delete($key);
        $this->artisan('sign:dateien-pruefen')->expectsOutputToContain('Fehlt: '.$key)->assertFailed();
    }
}
