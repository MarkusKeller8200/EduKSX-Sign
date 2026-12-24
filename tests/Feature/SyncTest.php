<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Abgleich mit der Cloud gegen den Testtreiber (Ordner auf der Platte). */
final class SyncTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $cloud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->person();
        $this->cloud = config('sign.sync.fake_path').'/'.$this->user->id.'/Sign';
        $this->configure();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->cloud));
        parent::tearDown();
    }

    private function configure(array $values = []): void
    {
        $this->api($this->user, 'PUT', '/me/sync', $values + ['is_active' => true, 'target_path' => 'Sign', 'direction' => 'both', 'interval_minutes' => 60, 'conflict_rule' => 'keep_both'])->assertOk();
    }

    /** @return array<string, int> */
    private function sync(): array
    {
        return $this->api($this->user, 'POST', '/me/sync/run')->assertOk()->json('data');
    }

    private function change(array $document, string $text): void
    {
        $current = $this->api($this->user, 'GET', '/me/documents/'.$document['id'])->json('data');
        $this->call('POST', '/api/v1/me/documents/'.$document['id'].'/content', [], [], ['file' => UploadedFile::fake()->createWithContent($document['name'], $text)], $this->transformHeadersToServerVars(['Accept' => 'application/json', 'If-Match' => '"'.$document['id'].'.'.$current['lock_version'].'"']))->assertOk();
    }

    public function test_both_directions_and_nothing_twice(): void
    {
        $folder = $this->api($this->user, 'POST', '/me/folders', ['name' => 'Verträge'])->assertCreated()->json('data');
        $this->upload($this->user, 'Inhalt A', 'a.txt', $folder['id']);
        File::ensureDirectoryExists($this->cloud.'/Formulare');
        File::put($this->cloud.'/Formulare/b.txt', 'Inhalt B');

        $this->assertSame(['uploaded' => 1, 'downloaded' => 1, 'deleted' => 0, 'conflicts' => 0], $this->sync());
        $this->assertStringEqualsFile($this->cloud.'/Verträge/a.txt', 'Inhalt A');
        $this->assertSame('Formulare', Folder::query()->findOrFail(Document::query()->where('name', 'b.txt')->sole()->folder_id)->name);
        $this->assertSame(['uploaded' => 0, 'downloaded' => 0, 'deleted' => 0, 'conflicts' => 0], $this->sync());

        rename($this->cloud.'/Formulare/b.txt', $this->cloud.'/Verträge/c.txt');
        $this->sync();
        $this->assertSame($folder['id'], Document::query()->where('name', 'c.txt')->sole()->folder_id);
    }

    public function test_deletions_follow_but_an_empty_cloud_deletes_nothing(): void
    {
        $this->upload($this->user, 'eins', 'eins.txt');
        $two = $this->upload($this->user, 'zwei', 'zwei.txt')['data'];
        $this->sync();
        unlink($this->cloud.'/eins.txt');
        $this->assertSame(1, $this->sync()['deleted']);
        $this->assertSame(['zwei.txt'], Document::query()->pluck('name')->all());

        unlink($this->cloud.'/zwei.txt');
        $this->assertSame(1, $this->sync()['uploaded']);
        $this->assertFileExists($this->cloud.'/zwei.txt');

        $this->upload($this->user, 'drei', 'drei.txt');
        $this->sync();
        $this->signedIn($this->user)->deleteJson('/api/v1/me/documents/'.$two['id'], [], ['If-Match' => '"'.$two['id'].'.'.Document::query()->findOrFail($two['id'])->lock_version.'"'])->assertNoContent();
        $this->assertSame(1, $this->sync()['deleted']);
        $this->assertFileDoesNotExist($this->cloud.'/zwei.txt');
    }

    public function test_conflict_keeps_both_until_decided(): void
    {
        $document = $this->upload($this->user, 'alt', 'notiz.txt')['data'];
        $this->sync();
        $this->change($document, 'neu hier');
        File::put($this->cloud.'/notiz.txt', 'neu in der Cloud');
        $this->assertSame(1, $this->sync()['conflicts']);
        $this->assertStringEqualsFile($this->cloud.'/notiz.txt', 'neu in der Cloud');

        $this->api($this->user, 'POST', "/me/sync/conflicts/{$document['id']}/resolution", ['keep' => 'both'])->assertOk();
        $this->sync();
        $contents = Document::query()->pluck('id')->map(fn (string $id): string => $this->signedIn($this->user)->get("/api/v1/me/documents/{$id}/content")->assertOk()->streamedContent())->sort()->values()->all();
        $this->assertSame(['neu hier', 'neu in der Cloud'], $contents);
        $this->assertSame(0, $this->sync()['conflicts']);
        $this->assertCount(2, File::files($this->cloud));
    }

    public function test_locked_documents_are_never_overwritten_from_the_cloud(): void
    {
        $this->configure(['conflict_rule' => 'cloud']);
        $document = $this->upload($this->user, 'unterschrieben', 'vertrag.txt')['data'];
        $this->sync();
        Document::query()->findOrFail($document['id'])->forceFill(['status' => 'signed'])->save();
        File::put($this->cloud.'/vertrag.txt', 'gefälscht');
        $this->assertSame(1, $this->sync()['conflicts']);
        $this->api($this->user, 'POST', "/me/sync/conflicts/{$document['id']}/resolution", ['keep' => 'cloud'])->assertStatus(409);
        $this->assertSame('unterschrieben', $this->signedIn($this->user)->get("/api/v1/me/documents/{$document['id']}/content")->streamedContent());
        unlink($this->cloud.'/vertrag.txt');
        File::put($this->cloud.'/anderes.txt', 'x');
        $this->sync();
        $this->assertTrue(Document::query()->whereKey($document['id'])->exists());
    }

    public function test_target_stays_inside_the_own_folder(): void
    {
        foreach (['../andere', 'a/../../b', 'a:b'] as $path) {
            $this->api($this->user, 'PUT', '/me/sync', ['is_active' => true, 'target_path' => $path, 'direction' => 'both', 'interval_minutes' => 60, 'conflict_rule' => 'newer'])->assertStatus(422);
        }
        config(['sign.sync.driver' => 'off']);
        $this->api($this->user, 'POST', '/me/sync/run')->assertStatus(503);
    }
}
