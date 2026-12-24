<?php

namespace App\Pdf;

use App\Documents\WorkFiles;

/** Liest Seiten, Verschlüsselung, vorhandene Signaturen und Platzhalter aus einem PDF. */
final class PdfInspector
{
    /** Seitenzahl, bis zu der Signaturprozesse und Anmerkungen möglich sind. */
    public const MAX_PAGES = 500;

    public function __construct(private readonly Tools $tools) {}

    public function inspect(string $path, WorkFiles $work): PdfFile
    {
        $output = $this->tools->run('pdfinfo', ['-f', '1', '-l', (string) self::MAX_PAGES, $path], $work);
        $sizes = [];
        $rotations = [];
        foreach (explode("\n", $output) as $line) {
            if (preg_match('/^Page\s+(\d+)\s+size:\s+([\d.]+) x ([\d.]+)/', $line, $m) === 1) {
                $sizes[(int) $m[1]] = [(float) $m[2], (float) $m[3]];
            } elseif (preg_match('/^Page\s+(\d+)\s+rot:\s+(\d+)/', $line, $m) === 1) {
                $rotations[(int) $m[1]] = (int) $m[2];
            }
        }
        $pages = [];
        foreach ($sizes as $number => [$width, $height]) {
            $turned = in_array(($rotations[$number] ?? 0) % 360, [90, 270], true);
            $pages[] = ['width' => $turned ? $height : $width, 'height' => $turned ? $width : $height];
        }
        if ($pages === []) {
            throw new ConversionFailed('invalid_pdf', 'Das PDF enthält keine lesbaren Seiten.');
        }
        if (preg_match('/^Pages:\s+(\d+)/m', $output, $m) === 1 && (int) $m[1] > count($pages)) {
            throw new ConversionFailed('too_many_pages', 'Das Dokument hat mehr als '.self::MAX_PAGES.' Seiten.');
        }

        return new PdfFile(
            $pages,
            preg_match('/^Encrypted:\s+yes/m', $output) === 1,
            self::hasSignatures($path),
            $this->pdfaLevel($path, $work),
        );
    }

    /** PDF/A-Angabe aus den XMP-Metadaten («PDF/A-2b»): die Selbstauskunft der Datei, keine Prüfung. */
    private function pdfaLevel(string $path, WorkFiles $work): ?string
    {
        $xmp = $this->tools->run('pdfinfo', ['-meta', $path], $work);
        $value = fn (string $name): ?string => preg_match('/pdfaid:'.$name.'\s*(?:=\s*["\']|>)\s*([0-9A-Za-z]{1,2})/', $xmp, $m) === 1 ? strtolower($m[1]) : null;
        $part = $value('part');

        return $part === null ? null : 'PDF/A-'.$part.($value('conformance') ?? '');
    }

    /** Enthält das PDF Signaturen? Sucht blockweise, damit grosse Dateien wenig Speicher brauchen. */
    public static function hasSignatures(string $path): bool
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            return false;
        }
        $tail = '';
        try {
            while (! feof($file)) {
                $block = $tail.fread($file, 1 << 20);
                if (preg_match('/\/ByteRange\s*\[\s*\d+\s+\d+\s+\d+\s+\d+\s*\]/', $block) === 1) {
                    return true;
                }
                $tail = substr($block, -200);
            }
        } finally {
            fclose($file);
        }

        return false;
    }

    /**
     * Platzhalter «#sign#n#» (SGN-F-08): n = Nummer der unterschreibenden Person ab 1. Lage in Prozent der Seite.
     *
     * @return list<array{number: int, text: string, page_index: int, x_percent: float, y_percent: float, width_percent: float, height_percent: float}>
     */
    public function placeholders(string $path, WorkFiles $work): array
    {
        $target = $work->path('text.html');
        $this->tools->run('pdftotext', ['-bbox', $path, $target], $work);
        $found = [];
        $page = -1;
        $width = $height = 1.0;
        foreach (file($target) ?: [] as $line) {
            if (preg_match('/<page width="([\d.]+)" height="([\d.]+)"/', $line, $m) === 1) {
                $page++;
                [$width, $height] = [max(1.0, (float) $m[1]), max(1.0, (float) $m[2])];
            } elseif (preg_match('/<word xMin="(-?[\d.]+)" yMin="(-?[\d.]+)" xMax="(-?[\d.]+)" yMax="(-?[\d.]+)">([^<]*)<\/word>/', $line, $m) === 1
                && preg_match('/#sign#(\d{1,2})#/', $m[5], $n) === 1 && (int) $n[1] >= 1) {
                $found[] = [
                    'number' => (int) $n[1], 'text' => $n[0], 'page_index' => $page,
                    'x_percent' => round(max(0.0, (float) $m[1] / $width * 100), 3),
                    'y_percent' => round(max(0.0, (float) $m[2] / $height * 100), 3),
                    'width_percent' => round(((float) $m[3] - (float) $m[1]) / $width * 100, 3),
                    'height_percent' => round(((float) $m[4] - (float) $m[2]) / $height * 100, 3),
                ];
            }
        }

        return $found;
    }
}
