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
