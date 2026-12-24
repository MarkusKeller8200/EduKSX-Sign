<?php

namespace Tests\Feature;

use App\Accounts\AccountService;
use App\Models\Document;
use App\Models\User;
use App\Support\Erasures;
use EduKSX\Core\Erasure\ErasureRegister;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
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
