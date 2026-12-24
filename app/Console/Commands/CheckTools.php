<?php

namespace App\Console\Commands;

use App\Documents\WorkFiles;
use App\Enums\DocumentType;
use App\Pdf\ConversionFailed;
use App\Pdf\PdfConverter;
use App\Pdf\PdfInspector;
use Illuminate\Console\Command;

/** Nach dem Einrichten: Sind LibreOffice, qpdf, Ghostscript und Poppler da und arbeiten sie zusammen? */
final class CheckTools extends Command
{
    protected $signature = 'sign:werkzeuge';

    protected $description = 'Umwandlung in PDF/A mit einem Beispieltext prüfen';

    public function handle(PdfConverter $converter, PdfInspector $inspector): int
    {
        try {
            $level = WorkFiles::run(function (WorkFiles $work) use ($converter, $inspector): ?string {
                $pdf = $converter->toPdf($work->write('probe.txt', "Umlaute: äöü, «Guillemets»\n"), DocumentType::Text, 'txt', $work);

                return $inspector->inspect($converter->toPdfA($pdf, [], $work), $work)->pdfaLevel;
            });
        } catch (ConversionFailed $e) {
            $this->error('Die Umwandlung geht nicht: '.$e->getMessage().' Einzelheiten stehen im Protokoll.');

            return self::FAILURE;
        }
        if (strtoupper((string) $level) !== 'PDF/A-2B') {
            $this->error('Das Ergebnis ist kein PDF/A-2b.');

            return self::FAILURE;
        }
        $this->info('Umwandlung in PDF/A geht.');

        return self::SUCCESS;
    }
}
