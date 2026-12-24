<?php

namespace App\Pdf;

use App\Documents\WorkFiles;
use App\Enums\DocumentType;
use GdImage;

/**
 * Umwandlung in PDF und PDF/A-2b (SGN-F-06). Bürodateien und Text: LibreOffice ohne Oberfläche, mit gesperrten Makros und
 * Verknüpfungen. Bilder: eine A4-Seite. PDF: Formulare und Anmerkungen fest einbrennen (qpdf), dann PDF/A (Ghostscript).
 */
final class PdfConverter
{
    /** grösste Bildfläche in Pixel (Schutz vor «Dekompressionsbomben») */
    private const MAX_PIXELS = 60_000_000;

    public function __construct(
        private readonly Tools $tools,
        private readonly PdfInspector $inspector,
        private readonly Overlay $overlay,
    ) {}

    public static function supports(DocumentType $type): bool
    {
        return $type !== DocumentType::Other;
    }

    /** Beliebiges unterstütztes Dokument als PDF (für die Anzeige); PDF bleibt unverändert. */
    public function toPdf(string $path, DocumentType $type, string $extension, WorkFiles $work): string
    {
        return match ($type) {
            DocumentType::Pdf => $path,
            DocumentType::Image => $this->fromImage($path, $work),
            DocumentType::Word, DocumentType::Excel, DocumentType::Text => $this->fromOffice($path, $type, $extension, $work),
            DocumentType::Other => throw new ConversionFailed('unsupported', 'Dieses Format lässt sich nicht in PDF umwandeln.'),
        };
    }

    /**
     * PDF/A-2b mit eingebrannten Marken.
     *
     * @param  list<Mark>  $marks
     * @param  string|null  $appendix  PDF, das hinten angefügt wird (Signaturprotokoll)
     * @param  bool  $hidePlaceholders  Platzhalter «#sign#n#» weiss abdecken
     */
    public function toPdfA(string $pdf, array $marks, WorkFiles $work, ?string $appendix = null, bool $hidePlaceholders = false): string
    {
        $info = $this->inspector->inspect($pdf, $work);
        if ($info->encrypted) {
            throw new ConversionFailed('encrypted', 'Das PDF ist mit einem Passwort oder Berechtigungen geschützt und kann nicht unterschrieben werden.');
        }
        if ($info->hasSignatures) {
            throw new ConversionFailed('already_signed', 'Das PDF enthält schon Signaturen. Eine Umwandlung würde sie ungültig machen; bitte eine Kopie ohne Signaturen anlegen.');
        }

        if ($hidePlaceholders) {
            $covers = array_map(
                fn (array $p): Mark => new Mark(Mark::COVER, $p['page_index'], $p['x_percent'], $p['y_percent'], $p['width_percent'], $p['height_percent']),
                $this->inspector->placeholders($pdf, $work),
            );
            $marks = [...$covers, ...$marks];
        }

        return $this->build($pdf, $info, $marks, $work, $appendix);
    }

    /** Bearbeitbare Kopie eines signierten PDF: Aussehen bleibt, kryptografische Signaturen fallen weg (SGN-F-16). */
    public function withoutSignatures(string $pdf, WorkFiles $work): string
    {
        return $this->build($pdf, $this->inspector->inspect($pdf, $work), [], $work, null);
    }

    /** @param  list<Mark>  $marks */
    private function build(string $pdf, PdfFile $info, array $marks, WorkFiles $work, ?string $appendix): string
    {
        // Ubuntu erlaubt qpdf über AppArmor nur Dateien mit der Endung .pdf
        if (! str_ends_with(strtolower($pdf), '.pdf')) {
            $named = $work->path('eingang-'.bin2hex(random_bytes(4)).'.pdf');
            if (! copy($pdf, $named)) {
                throw new ConversionFailed('failed', 'Das Dokument lässt sich nicht lesen.');
            }
            $pdf = $named;
        }
        $flat = $work->path('flach.pdf');
        // 3 = mit Warnungen erledigt (häufig bei PDF aus Büroprogrammen)
        $this->tools->run('qpdf', ['--generate-appearances', '--flatten-annotations=all', '--remove-restrictions', $pdf, $flat], $work, [0, 3]);
        if ($marks !== []) {
            $layer = $work->write('ebene.pdf', $this->overlay->marks($info->pages, $marks));
            $marked = $work->path('markiert.pdf');
            $this->tools->run('qpdf', [$flat, '--overlay', $layer, '--', $marked], $work, [0, 3]);
            $flat = $marked;
        }
        if ($appendix !== null) {
            $joined = $work->path('mit-protokoll.pdf');
            $this->tools->run('qpdf', ['--empty', '--pages', $flat, '1-z', $appendix, '1-z', '--', $joined], $work, [0, 3]);
            $flat = $joined;
        }

        return $this->pdfA($flat, $work);
    }

    private function pdfA(string $pdf, WorkFiles $work): string
    {
        $profile = self::iccProfile();
        $definition = $work->write('pdfa.ps', self::pdfaDefinition($profile));
        $target = $work->path('pdfa-'.bin2hex(random_bytes(4)).'.pdf');
        $this->tools->run('ghostscript', [
            '-dPDFA=2', '-dBATCH', '-dNOPAUSE', '-dSAFER', '-dQUIET', '-sDEVICE=pdfwrite', '-dPDFACompatibilityPolicy=1',
            '-sColorConversionStrategy=RGB', '-dAutoRotatePages=/None', '-dEmbedAllFonts=true', '-dSubsetFonts=true',
            // Bilder nicht verkleinern: Dokumente sollen aussehen wie das Original
            '-dDownsampleColorImages=false', '-dDownsampleGrayImages=false', '-dDownsampleMonoImages=false',
            '--permit-file-read='.$profile, '-sOutputFile='.$target, $definition, $pdf,
        ], $work);
        if (! is_file($target) || filesize($target) === 0) {
            throw new ConversionFailed('failed', 'Das Dokument lässt sich nicht in PDF/A umwandeln.');
        }

        return $target;
    }

    private function fromOffice(string $path, DocumentType $type, string $extension, WorkFiles $work): string
    {
        $source = $work->path('quelle.'.$extension);
        if (! copy($path, $source)) {
            throw new ConversionFailed('failed', 'Das Dokument lässt sich nicht lesen.');
        }
        $profile = $work->path('profil');
        mkdir($profile.'/user', 0700, true);
        copy(resource_path('libreoffice/registrymodifications.xcu'), $profile.'/user/registrymodifications.xcu');
        $filter = $type === DocumentType::Excel ? 'calc_pdf_Export' : 'writer_pdf_Export';
        $arguments = ['-env:UserInstallation=file://'.$profile, '--headless', '--norestore', '--nologo', '--nodefault', '--nolockcheck'];
        if ($type === DocumentType::Text) {
            $arguments[] = '--infilter=Text (encoded):UTF8,LF,,,';
        }
        $options = json_encode(['SelectPdfVersion' => ['type' => 'long', 'value' => '2'], 'ExportFormFields' => ['type' => 'boolean', 'value' => 'false']]);
        $this->tools->run('soffice', [...$arguments, '--convert-to', "pdf:{$filter}:{$options}", '--outdir', $work->path('.'), $source], $work);
        $target = $work->path('quelle.pdf');
        if (! is_file($target)) {
            throw new ConversionFailed('failed', 'Das Dokument lässt sich nicht in PDF umwandeln. Ist es beschädigt oder mit einem Passwort geschützt?');
        }

        return $target;
    }

    private function fromImage(string $path, WorkFiles $work): string
    {
        $size = @getimagesize($path);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw new ConversionFailed('invalid_image', 'Das Bild ist beschädigt oder zu gross.');
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image instanceof GdImage) {
            throw new ConversionFailed('invalid_image', 'Das Bild lässt sich nicht lesen.');
        }
        $image = self::upright($image, $path, $size[2]);
        [$width, $height] = [imagesx($image), imagesy($image)];
        // Transparenz auf Weiss: PDF/A soll auf jedem Gerät gleich aussehen
        $flat = imagecreatetruecolor($width, $height);
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, $width, $height);
        $jpeg = $work->path('bild.jpg');
        imagejpeg($flat, $jpeg, 92);

        return $work->write('bild.pdf', $this->overlay->image($jpeg, $width, $height));
    }

    /** Fotos vom Handy nach der Angabe im Bild (EXIF) aufrecht stellen. */
    private static function upright(GdImage $image, string $path, int $type): GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $angle = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3 => 180, 6 => 270, 8 => 90, default => 0,
        };
        $turned = $angle === 0 ? false : imagerotate($image, $angle, 0);

        return $turned instanceof GdImage ? $turned : $image;
    }

    private static function iccProfile(): string
    {
        foreach ((array) config('sign.tools.icc_profiles') as $path) {
            if (is_file((string) $path)) {
                return (string) $path;
            }
        }
        throw new ConversionFailed('not_configured', 'Auf dem Server fehlt das Farbprofil für PDF/A.');
    }

    /** Vorspann für Ghostscript: Farbprofil als OutputIntent; Titel ohne Personendaten. */
    private static function pdfaDefinition(string $profile): string
    {
        $path = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $profile);

        return <<<PS
            %!
            [ /Title (Dokument) /Creator (EduKSX-Sign) /DOCINFO pdfmark
            [/_objdef {icc_PDFA} /type /stream /OBJ pdfmark
            [{icc_PDFA} << /N 3 >> /PUT pdfmark
            [{icc_PDFA} ({$path}) (r) file /PUT pdfmark
            [/_objdef {OutputIntent_PDFA} /type /dict /OBJ pdfmark
            [{OutputIntent_PDFA} << /Type /OutputIntent /S /GTS_PDFA1 /DestOutputProfile {icc_PDFA} /OutputConditionIdentifier (sRGB) >> /PUT pdfmark
            [{Catalog} << /OutputIntents [ {OutputIntent_PDFA} ] >> /PUT pdfmark

            PS;
    }
}
