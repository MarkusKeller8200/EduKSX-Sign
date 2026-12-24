<?php

namespace Tests\Feature;

use App\Documents\WorkFiles;
use App\Enums\Role;
use App\Pdf\PdfConverter;
use App\Pdf\PdfInspector;
use App\Pdf\Tools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use TCPDF;
use Tests\TestCase;

/** Prüfbericht, Siegel und gedrehte Seiten mit echten PDF-Dateien. */
final class PdfTest extends TestCase
{
    use RefreshDatabase;

    private function signedPdf(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => 'Kim Muster (Test)', 'organizationName' => 'Schule Beispiel'], $key);
        $certificate = openssl_csr_sign($request, null, $key, 30);
        openssl_x509_export($certificate, $pem);
        openssl_pkey_export($key, $private);
        $pdf = new TCPDF;
        $pdf->setPrintHeader(false);
        $pdf->setSignature($pem, $private, '', '', 2, []);
        $pdf->SetFont('dejavusans', '', 12);
        $pdf->AddPage();
        $pdf->Write(0, 'Betrag: 100 Franken');

        return $pdf->Output('', 'S');
    }

    private function verify(string $content): TestResponse
    {
        return $this->signedIn($this->person())->post('/api/v1/org/seals/verification', ['file' => UploadedFile::fake()->createWithContent('pruefen.pdf', $content)], ['Accept' => 'application/json']);
    }

    public function test_verification_finds_every_change(): void
    {
        $pdf = $this->signedPdf();
        $this->verify($pdf)->assertOk()->assertJsonPath('data.verdict', 'intact')->assertJsonPath('data.signatures.0.signer', 'Kim Muster (Test)')->assertJsonPath('data.trust_checked', false);

        $position = strpos($pdf, '/Creator') ?: strpos($pdf, '/Producer');
        $this->assertIsInt($position);
        $changed = substr_replace($pdf, '/Creat0r', $position, 8);
        $this->verify($changed)->assertOk()->assertJsonPath('data.verdict', 'changed');
        $this->verify($pdf."\n% später angehängt\n")->assertOk()->assertJsonPath('data.verdict', 'extended');
        $this->verify($this->pdf())->assertOk()->assertJsonPath('data.verdict', 'none');
        $this->verify('kein PDF')->assertStatus(422);
    }

    public function test_signed_uploads_are_never_rewritten(): void
    {
        $officer = $this->person(Role::SealOfficer);
        $document = $this->upload($officer, $this->signedPdf())['data'];
        $this->api($officer, 'POST', '/org/seals', ['document_id' => $document['id']])->assertStatus(422);
    }

    public function test_seal_creates_a_new_marked_document(): void
    {
        $officer = $this->person(Role::SealOfficer);
        $document = $this->upload($officer, $this->pdf())['data'];
        $sealed = $this->api($officer, 'POST', '/org/seals', ['document_id' => $document['id']])->assertCreated()->json('data');
        $this->assertNotSame($document['id'], $sealed['id']);
        $content = $this->signedIn($officer)->get('/api/v1/me/documents/'.$sealed['id'].'/content')->streamedContent();
        $this->assertStringContainsString('TEST', $this->text($content));
        $this->verify($content)->assertJsonPath('data.known_result.kind', 'sealed')->assertJsonPath('data.known_result.is_test', true);
    }

    private function text(string $pdf): string
    {
        return WorkFiles::run(function (WorkFiles $work) use ($pdf): string {
            app(Tools::class)->run('pdftotext', [$work->write('ein.pdf', $pdf), $work->path('aus.txt')], $work);

            return (string) file_get_contents($work->path('aus.txt'));
        });
    }

    /** Lage in Prozent der angezeigten Seite: bei jeder Drehung steht das Siegel an derselben sichtbaren Stelle. */
    public function test_marks_land_in_the_right_place_on_rotated_pages(): void
    {
        $user = $this->person();
        foreach (['+0', '+90', '+180', '+270'] as $rotation) {
            WorkFiles::run(function (WorkFiles $work) use ($user, $rotation): void {
                app(Tools::class)->run('qpdf', ['--rotate='.$rotation, $work->write('ein.pdf', $this->pdf(1)), $work->path('aus.pdf')], $work);
                $document = $this->upload($user, (string) file_get_contents($work->path('aus.pdf')))['data'];
                $this->putJson("/api/v1/me/documents/{$document['id']}/annotations", ['annotations' => [
                    ['annotation_type' => 'text', 'page_index' => 0, 'x_percent' => 60, 'y_percent' => 70, 'width_percent' => 20, 'height_percent' => 5, 'content' => '#sign#9#'],
                ]], ['If-Match' => '"'.$document['id'].'.'.$document['lock_version'].'"'])->assertOk();
                $process = $this->api($user, 'POST', '/org/signature-processes', ['document_id' => $document['id']])->assertCreated()->json('data');
                $content = $this->signedIn($user)->get("/api/v1/org/signature-processes/{$process['id']}/work")->assertOk()->streamedContent();
                $mark = collect(app(PdfInspector::class)->placeholders($work->write('fertig.pdf', $content), $work))->firstWhere('number', 9);
                $this->assertNotNull($mark, $rotation);
                $this->assertEqualsWithDelta(60, $mark['x_percent'], 1.5, $rotation);
                $this->assertEqualsWithDelta(70, $mark['y_percent'], 1.5, $rotation);
            });
        }
    }

    /** @return array<string, mixed> */
    private function entry(string $type, ?string $content, float $x = 10, float $y = 50, float $width = 30, float $height = 5): array
    {
        return ['annotation_type' => $type, 'page_index' => 0, 'x_percent' => $x, 'y_percent' => $y, 'width_percent' => $width, 'height_percent' => $height, 'content' => $content];
    }

    /** Dunkle Bildpunkte in einem Ausschnitt der ersten Seite, Angaben in Prozent. */
    private function ink(string $pdf, float $x, float $y, float $width, float $height): int
    {
        return WorkFiles::run(function (WorkFiles $work) use ($pdf, $x, $y, $width, $height): int {
            exec('pdftoppm -r 100 -png -singlefile '.escapeshellarg($work->write('ein.pdf', $pdf)).' '.escapeshellarg($work->path('seite')));
            $image = imagecreatefrompng($work->path('seite.png'));
            $this->assertNotFalse($image);
            [$w, $h, $dark] = [imagesx($image), imagesy($image), 0];
            for ($px = (int) ($x / 100 * $w); $px < (int) (($x + $width) / 100 * $w); $px++) {
                for ($py = (int) ($y / 100 * $h); $py < (int) (($y + $height) / 100 * $h); $py++) {
                    $dark += (imagecolorat($image, $px, $py) & 0xFF) < 128 ? 1 : 0;
                }
            }

            return $dark;
        });
    }

    public function test_entries_are_in_the_downloaded_pdf_and_the_original_stays(): void
    {
        $user = $this->person();
        $source = $this->pdf();
        $document = $this->upload($user, $source)['data'];
        $base = "/api/v1/me/documents/{$document['id']}";
        $this->putJson($base.'/annotations', ['annotations' => [
            $this->entry('text', 'Klasse 4b', y: 40),
            $this->entry('date', '24.12.2026', y: 45),
            $this->entry('signature', 'Kim Muster', y: 50),
            $this->entry('checkbox', null, 10, 60, 5, 3.5),
            $this->entry('checkbox', 'x', 30, 60, 5, 3.5),
            $this->entry('signature', 'strokes:200x100;0,0 200,100|0,100 200,0|100,50', 50, 60, 20, 7),
        ]], ['If-Match' => '"'.$document['id'].'.'.$document['lock_version'].'"'])->assertOk()->assertJsonPath('data.4.content', 'x');

        $response = $this->get($base.'/content?format=filled')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $filled = (string) $response->getContent();
        foreach (['Klasse 4b', '24.12.2026', 'Kim Muster'] as $text) {
            $this->assertStringContainsString($text, $this->text($filled));
        }
        $empty = $this->ink($filled, 10, 60, 5, 3.5);
        $this->assertGreaterThan(50, $empty);
        $this->assertGreaterThan($empty, $this->ink($filled, 30, 60, 5, 3.5));
        $this->assertGreaterThan(100, $this->ink($filled, 50, 60, 20, 7));
        $this->assertSame(0, $this->ink($filled, 75, 60, 20, 7));

        $this->assertSame($source, $this->get($base.'/content')->assertOk()->streamedContent());
        $this->getJson($base)->assertJsonPath('data.current_version', 1);
        $this->getJson($base.'/content?format=filled&version_number=1')->assertStatus(422);
        $this->signedIn($this->person())->getJson($base.'/content?format=filled')->assertNotFound();
        $text = $this->upload($user, 'Notiz', 'Notiz.txt')['data'];
        $this->getJson("/api/v1/me/documents/{$text['id']}/content?format=filled")->assertStatus(422);
    }

    public function test_only_readable_signatures_and_boxes_are_saved(): void
    {
        $document = $this->upload($this->person(), $this->pdf())['data'];
        $save = fn (array $entry): TestResponse => $this->putJson("/api/v1/me/documents/{$document['id']}/annotations", ['annotations' => [$entry]], ['If-Match' => '"'.$document['id'].'.'.$document['lock_version'].'"']);
        foreach ([null, ' ', str_repeat('a', 101), "Kim\nMuster", 'strokes:', 'strokes:0x10;0,0', 'strokes:10x10;11,0', 'strokes:10x10;1,1||2,2', 'strokes:10x10;<svg>', 'strokes:10x10;'.str_repeat('1,1 ', 6000).'1,1'] as $content) {
            $save($this->entry('signature', $content))->assertStatus(422);
        }
        $save($this->entry('checkbox', 'ja'))->assertStatus(422);
        $save($this->entry('text', str_repeat('a', 2001)))->assertStatus(422);
        $save($this->entry('signature', 'strokes:10x10;5,5'))->assertOk();
    }

    public function test_tools_work_together(): void
    {
        $this->artisan('sign:werkzeuge')->assertSuccessful();
        config(['sign.tools.soffice' => 'gibt-es-nicht']);
        $this->artisan('sign:werkzeuge')->assertFailed();
    }

    public function test_qpdf_only_gets_files_named_pdf(): void
    {
        WorkFiles::run(function (WorkFiles $work): void {
            $strict = $work->write('qpdf-streng', "#!/bin/sh\nfor a in \"\$@\"; do [ ! -f \"\$a\" ] || case \"\$a\" in *.pdf) ;; *) exit 2;; esac; done\nexec qpdf \"\$@\"\n");
            chmod($strict, 0700);
            config(['sign.tools.qpdf' => $strict]);
            $result = app(PdfConverter::class)->toPdfA($work->write('original', $this->pdf(1)), [], $work);
            $this->assertStringStartsWith('%PDF', (string) file_get_contents($result));
        });
    }
}
