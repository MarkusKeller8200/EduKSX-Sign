<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\Role;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Folder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class StorageTest extends TestCase
{
    use RefreshDatabase;

    private function etag(array $object): array
    {
        return ['If-Match' => '"'.$object['id'].'.'.$object['lock_version'].'"'];
    }

    public function test_upload_read_rename_and_delete(): void
    {
        $user = $this->person();
        $pdf = $this->pdf();
        $document = $this->upload($user, $pdf)['data'];
        $this->assertSame('pdf', $document['document_type']);
        $this->assertSame(hash('sha256', $pdf), DocumentVersion::query()->sole()->sha256);

        $key = DocumentVersion::query()->sole()->storage_key;
        $stored = (string) Storage::disk(config('sign.files.disk'))->get($key);
        $this->assertStringNotContainsString('%PDF', $stored, 'Dateien liegen verschlüsselt.');
        $this->assertSame($pdf, $this->get("/api/v1/me/documents/{$document['id']}/content")->assertOk()->streamedContent());

        $this->patchJson("/api/v1/me/documents/{$document['id']}", ['name' => 'Neu.pdf'])->assertStatus(428);
        $this->patchJson("/api/v1/me/documents/{$document['id']}", ['name' => 'Neu.pdf'], ['If-Match' => '"'.$document['id'].'.99"'])->assertStatus(412);
        $changed = $this->patchJson("/api/v1/me/documents/{$document['id']}", ['name' => 'Neu.pdf'], $this->etag($document))->assertOk()->json('data');
        $this->assertSame('Neu.pdf', $changed['name']);

        $this->deleteJson("/api/v1/me/documents/{$document['id']}", [], $this->etag($changed))->assertNoContent();
        $this->assertFalse(Storage::disk(config('sign.files.disk'))->exists($key), 'Mit dem Dokument verschwindet auch die Datei.');
    }

    public function test_same_name_gets_a_number_and_unsafe_names_are_cleaned(): void
    {
        $user = $this->person();
        $this->upload($user, $this->pdf());
        $this->assertSame('Vertrag (2).pdf', $this->upload($user, $this->pdf())['data']['name']);
        $this->assertStringNotContainsString('/', $this->upload($user, $this->pdf(), '../../etc/pass.pdf')['data']['name']);
    }

    public function test_programs_are_refused_and_unknown_files_never_run_in_the_browser(): void
    {
        $user = $this->person();
        $this->signedIn($user)->post('/api/v1/me/documents/upload', ['file' => UploadedFile::fake()->createWithContent('Programm.exe', 'MZ')], ['Accept' => 'application/json'])->assertStatus(422);
        foreach (['Vertrag.pdf' => '<?php echo 1;', 'Seite.html' => '<html><script>alert(1)</script></html>', 'Bild.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>'] as $name => $content) {
            $document = $this->upload($user, $content, $name)['data'];
            $this->assertSame('other', $document['document_type'], 'Die Art kommt vom Inhalt, nicht vom Namen.');
            $response = $this->get("/api/v1/me/documents/{$document['id']}/content")->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
        }
    }

    public function test_parts_of_a_file_match_the_whole(): void
    {
        $user = $this->person();
        // über, auf und unter der Grenze der verschlüsselten Blöcke
        foreach ([200000, 131072, 65536, 10] as $size) {
            $content = random_bytes($size);
            $path = '/api/v1/me/documents/'.$this->upload($user, $content, "Daten{$size}.bin")['data']['id'].'/content';
            $whole = $this->get($path)->assertOk()->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Length', (string) $size);
            $this->assertSame($content, $whole->streamedContent());
            foreach ([[0, 0], [0, 9], [65530, 65540], [65536, 131071], [131071, 131072], [$size - 1, $size + 50]] as [$from, $to]) {
                if ($from < $size) {
                    $last = min($to, $size - 1);
                    $part = $this->get($path, ['Range' => "bytes={$from}-{$to}"])->assertStatus(206)->assertHeader('Content-Range', "bytes {$from}-{$last}/{$size}");
                    $this->assertSame(substr($content, $from, $to - $from + 1), $part->streamedContent());
                }
            }
            foreach (['bytes=5-2', 'bytes=0-1,4-5', "bytes={$size}-"] as $range) {
                $this->get($path, ['Range' => $range])->assertOk()->assertHeader('Content-Length', (string) $size);
            }
        }
    }

    public function test_storage_of_others_is_invisible(): void
    {
        $document = $this->upload($this->person(), $this->pdf())['data'];
        $folder = Folder::query()->create(['organization_id' => config('sign.organization_id'), 'user_id' => Document::query()->sole()->user_id, 'name' => 'Privat']);
        $other = $this->person(Role::Admin);
        foreach (['', '/content', '/versions', '/annotations'] as $suffix) {
            $this->api($other, 'GET', "/me/documents/{$document['id']}{$suffix}")->assertNotFound();
        }
        $this->api($other, 'GET', "/me/folders/{$folder->id}")->assertNotFound();
        $this->assertSame([], $this->api($other, 'GET', '/me/documents')->json('data'));
        $this->api($other, 'POST', '/me/folders', ['name' => 'x', 'parent_id' => $folder->id])->assertNotFound();
        $this->signedIn($other)->get("/ablage/dokument/{$document['id']}")->assertNotFound();
    }

    public function test_locked_document_cannot_be_changed_on_any_path(): void
    {
        $user = $this->person(Role::SealOfficer);
        $document = $this->upload($user, $this->pdf())['data'];
        Document::query()->whereKey($document['id'])->update(['status' => DocumentStatus::Signed->value]);
        $etag = $this->etag($document);
        $base = "/api/v1/me/documents/{$document['id']}";
        $this->signedIn($user);
        $annotation = ['annotation_type' => 'comment', 'page_index' => 0, 'x_percent' => 1, 'y_percent' => 1, 'width_percent' => 5, 'height_percent' => 5, 'content' => 'x'];
        $this->post($base.'/content', ['file' => UploadedFile::fake()->createWithContent('a.pdf', $this->pdf())], $etag + ['Accept' => 'application/json'])->assertStatus(409);
        $this->putJson($base.'/annotations', ['annotations' => [$annotation]], $etag)->assertStatus(409);
        $this->postJson($base.'/versions/1/restoration', [], $etag)->assertStatus(409);
        $this->assertSame(1, DocumentVersion::query()->count());
    }

    public function test_versions_annotations_and_restore(): void
    {
        $user = $this->person();
        $document = $this->upload($user, $this->pdf(text: 'Erste Fassung'))['data'];
        $base = "/api/v1/me/documents/{$document['id']}";
        $annotation = ['annotation_type' => 'comment', 'page_index' => 0, 'x_percent' => 10, 'y_percent' => 10, 'width_percent' => 30, 'height_percent' => 5, 'content' => 'Bitte prüfen'];
        $this->putJson($base.'/annotations', ['annotations' => [$annotation]], $this->etag($document))->assertOk()->assertJsonPath('data.0.content', 'Bitte prüfen');
        $this->putJson($base.'/annotations', ['annotations' => [['page_index' => 7] + $annotation]], $this->etag($this->getJson($base)->json('data')))->assertStatus(422);

        $now = $this->getJson($base)->json('data');
        $now = $this->post($base.'/content', ['file' => UploadedFile::fake()->createWithContent('a.pdf', $this->pdf(text: 'Zweite Fassung'))], $this->etag($now) + ['Accept' => 'application/json'])->assertOk()->json('data');
        $this->assertSame(2, $now['current_version']);
        $now = $this->postJson($base.'/versions/1/restoration', [], $this->etag($now))->assertOk()->json('data');
        $this->assertSame(3, $now['current_version']);
        $versions = DocumentVersion::query()->orderBy('version_number')->pluck('sha256');
        $this->assertSame($versions[0], $versions[2]);
    }

    public function test_word_is_edited_and_converted_to_pdfa(): void
    {
        $user = $this->person();
        $document = $this->upload($user, self::docx(['Vereinbarung', 'Alter Text']), 'Brief.docx')['data'];
        $base = "/api/v1/me/documents/{$document['id']}";
        $content = $this->getJson($base.'/word-content')->assertOk()->json('data');
        $this->assertSame('Alter Text', $content['paragraphs'][1]['runs'][0]['text']);
        $content['paragraphs'][1]['runs'][0]['text'] = 'Neuer Text mit Ümlaut & Zeichen <b>';
        $saved = $this->putJson($base.'/word-content', ['paragraphs' => $content['paragraphs']], $this->etag($document))->assertOk()->json('data');
        $this->assertSame('Neuer Text mit Ümlaut & Zeichen <b>', $this->getJson($base.'/word-content')->json('data.paragraphs.1.runs.0.text'));

        $pdfa = $this->postJson($base.'/pdfa-conversion', [], $this->etag($saved))->assertCreated()->json('data');
        $this->assertSame('pdf', $pdfa['document_type']);
        $this->assertSame('Brief_pdfa.pdf', $pdfa['name']);
        $this->assertSame('PDF/A-2B', strtoupper((string) DocumentVersion::query()->where('document_id', $pdfa['id'])->sole()->pdfa_level));
        $file = tempnam(sys_get_temp_dir(), 'pdfa');
        file_put_contents($file, $this->get("/api/v1/me/documents/{$pdfa['id']}/content")->streamedContent());
        $this->assertStringContainsString('Neuer Text mit Ümlaut & Zeichen <b>', (string) shell_exec('pdftotext '.escapeshellarg($file).' -'));
        unlink($file);
    }

    public function test_folders_move_delete_and_never_into_themselves(): void
    {
        $user = $this->person();
        $a = $this->api($user, 'POST', '/me/folders', ['name' => 'A'])->assertCreated()->json('data');
        $b = $this->api($user, 'POST', '/me/folders', ['name' => 'B', 'parent_id' => $a['id']])->assertCreated()->json('data');
        $this->patchJson('/api/v1/me/folders/'.$a['id'], ['parent_id' => $b['id']], $this->etag($a))->assertStatus(422);
        $this->api($user, 'POST', '/me/folders', ['name' => 'A'])->assertStatus(409);
        $this->upload($user, $this->pdf(), 'Tief.pdf', $b['id']);
        $this->assertSame(1, $this->getJson('/api/v1/me/folders/'.$a['id'])->json('data.contents.documents'));
        $this->deleteJson('/api/v1/me/folders/'.$a['id'], [], $this->etag($a))->assertNoContent();
        $this->assertSame(0, Document::query()->count() + Folder::query()->whereIn('name', ['A', 'B'])->count());
        $this->assertSame([], Storage::disk(config('sign.files.disk'))->allFiles());
    }

    public function test_quota_is_enforced(): void
    {
        config(['sign.files.quota_bytes' => 100]);
        $this->signedIn($this->person())->post('/api/v1/me/documents/upload', ['file' => UploadedFile::fake()->createWithContent('a.pdf', $this->pdf())], ['Accept' => 'application/json'])->assertStatus(422);
    }

    /** @param  list<string>  $paragraphs */
    public static function docx(array $paragraphs): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $body = implode('', array_map(fn (string $p): string => '<w:p><w:r><w:t xml:space="preserve">'.htmlspecialchars($p, ENT_XML1).'</w:t></w:r></w:p>', $paragraphs));
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
