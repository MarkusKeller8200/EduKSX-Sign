<?php

namespace App\Pdf;

use TCPDF;

/** Zeichnet Marken auf durchsichtige Seiten und schreibt das Signaturprotokoll; qpdf legt sie über das Dokument. */
final class Overlay
{
    private const FONT = 'dejavusans';

    /**
     * @param  list<array{width: float, height: float}>  $pages
     * @param  list<Mark>  $marks
     */
    public function marks(array $pages, array $marks): string
    {
        $pdf = self::document('Anmerkungen');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        foreach ($pages as $index => $page) {
            $pdf->AddPage($page['width'] > $page['height'] ? 'L' : 'P', [$page['width'], $page['height']]);
            foreach ($marks as $mark) {
                if ($mark->page === $index) {
                    $this->draw($pdf, $mark, $page['width'], $page['height']);
                }
            }
        }

        return (string) $pdf->Output('', 'S');
    }

    private function draw(TCPDF $pdf, Mark $mark, float $pageWidth, float $pageHeight): void
    {
        $x = $mark->x / 100 * $pageWidth;
        $y = $mark->y / 100 * $pageHeight;
        $width = max(4.0, min($mark->width / 100 * $pageWidth, $pageWidth - $x));
        $height = max(4.0, min($mark->height / 100 * $pageHeight, $pageHeight - $y));
        switch ($mark->kind) {
            case Mark::COVER:
                $pdf->SetFillColor(255, 255, 255);
                $pdf->Rect($x, $y, $width, $height, 'F');
                break;
            case Mark::CHECK:
                [$x, $y, $size] = self::square($x, $y, $width, $height);
                $this->tick($pdf, $x, $y, $size);
                break;
            case Mark::BOX:
                [$x, $y, $size] = self::square($x, $y, $width, $height);
                $line = $size * 0.08;
                $pdf->SetDrawColor(20, 20, 20);
                $pdf->SetLineWidth($line);
                $pdf->Rect($x + $line / 2, $y + $line / 2, $size - $line, $size - $line);
                if ($mark->text !== '') {
                    $this->tick($pdf, $x + $size * 0.1, $y + $size * 0.1, $size * 0.8);
                }
                break;
            case Mark::SIGNATURE:
                $this->signature($pdf, $mark->text, $x, $y, $width, $height);
                break;
            case Mark::COMMENT:
                $pdf->SetFillColor(255, 247, 214);
                $pdf->SetDrawColor(150, 120, 30);
                $pdf->SetLineWidth(0.6);
                $pdf->Rect($x, $y, $width, $height, 'DF');
                $this->fit($pdf, $mark->text, $x + 3, $y + 2, $width - 6, $height - 4, 9.0);
                break;
            case Mark::STAMP:
                $pdf->SetFillColor(255, 255, 255);
                $pdf->SetDrawColor(60, 60, 60);
                $pdf->SetLineWidth(0.7);
                $pdf->Rect($x, $y, $width, $height, 'DF');
                $title = $height * 0.4;
                $this->fit($pdf, $mark->text, $x + 4, $y + 1.5, $width - 8, $title - 1.5, 13.0, 'B');
                $this->fit($pdf, implode("\n", $mark->lines), $x + 4, $y + $title, $width - 8, $height - $title - 1.5, 7.5);
                break;
            default:
                $this->fit($pdf, $mark->text, $x, $y, $width, $height, 11.0);
        }
    }

    /**
     * Grösstes Quadrat in der Mitte der Fläche, gleich wie in der Oberfläche (`marks.tsx`).
     *
     * @return array{float, float, float}
     */
    private static function square(float $x, float $y, float $width, float $height): array
    {
        $size = min($width, $height);

        return [$x + ($width - $size) / 2, $y + ($height - $size) / 2, $size];
    }

    private function tick(TCPDF $pdf, float $x, float $y, float $size): void
    {
        $pdf->SetDrawColor(20, 20, 20);
        $pdf->SetLineWidth($size / 9);
        $pdf->Line($x + $size * 0.15, $y + $size * 0.55, $x + $size * 0.4, $y + $size * 0.8);
        $pdf->Line($x + $size * 0.4, $y + $size * 0.8, $x + $size * 0.85, $y + $size * 0.2);
    }

    /** Unterschrift eingepasst und in der Mitte: Linien als Vektoren, ein Name schräg gestellt. */
    private function signature(TCPDF $pdf, string $content, float $x, float $y, float $width, float $height): void
    {
        $drawing = Handwriting::parse($content);
        if ($drawing === null) {
            $pdf->StartTransform();
            $pdf->SkewX(12, $x, $y + $height);
            $this->fit($pdf, $content, $x, $y, $width, $height, Handwriting::NAME_SIZE);
            $pdf->StopTransform();

            return;
        }
        $scale = min($width / $drawing['width'], $height / $drawing['height']);
        $x += ($width - $drawing['width'] * $scale) / 2;
        $y += ($height - $drawing['height'] * $scale) / 2;
        $pdf->SetLineStyle(['width' => Handwriting::LINE * $scale, 'cap' => 'round', 'join' => 'round', 'dash' => 0, 'color' => [20, 20, 20]]);
        foreach ($drawing['strokes'] as $stroke) {
            $points = [];
            foreach ($stroke as [$px, $py]) {
                array_push($points, $x + $px * $scale, $y + $py * $scale);
            }
            $pdf->PolyLine($points);
        }
        $pdf->SetLineStyle(['width' => 1.0, 'cap' => 'butt', 'join' => 'miter', 'dash' => 0]);
    }

    /** Text in die Fläche einpassen: Schrift verkleinern, zuletzt mit «…» kürzen. */
    private function fit(TCPDF $pdf, string $text, float $x, float $y, float $width, float $height, float $size, string $style = ''): void
    {
        $text = trim($text);
        if ($text === '' || $width < 2 || $height < 2) {
            return;
        }
        $pdf->SetTextColor(20, 20, 20);
        do {
            $pdf->SetFont(self::FONT, $style, $size);
            $needed = $pdf->getStringHeight($width, $text);
            if ($needed <= $height + 0.5) {
                break;
            }
            $size -= 0.5;
        } while ($size >= 4.0);
        while ($needed > $height + 0.5 && mb_strlen($text) > 4) {
            $text = mb_substr($text, 0, (int) floor(mb_strlen($text) * 0.85)).'…';
            $needed = $pdf->getStringHeight($width, $text);
        }
        $pdf->MultiCell($width, $needed, $text, 0, 'L', false, 1, $x, $y);
    }

    /**
     * Seite(n) mit dem Signaturprotokoll.
     *
     * @param  list<array{label: string, value: string}>  $facts
     * @param  list<array{time: string, text: string}>  $events
     * @param  list<string>  $notes
     */
    public function protocol(string $title, array $facts, array $events, array $notes): string
    {
        $pdf = self::document($title);
        $pdf->SetMargins(56, 56, 56);
        $pdf->SetAutoPageBreak(true, 56);
        $pdf->AddPage('P', 'A4');
        $pdf->SetTextColor(20, 20, 20);
        $pdf->SetFont(self::FONT, 'B', 17);
        $pdf->MultiCell(0, 22, $title, 0, 'L');
        $pdf->Ln(8);
        foreach ($notes as $note) {
            $pdf->SetFont(self::FONT, 'B', 9.5);
            $pdf->MultiCell(0, 13, $note, 0, 'L');
            $pdf->Ln(6);
        }
        foreach ($facts as $fact) {
            $this->row($pdf, $fact['label'], $fact['value'], 140);
        }
        $pdf->Ln(12);
        $pdf->SetFont(self::FONT, 'B', 12);
        $pdf->MultiCell(0, 16, 'Ablauf', 0, 'L');
        $pdf->Ln(4);
        foreach ($events as $event) {
            $this->row($pdf, $event['time'], $event['text'], 140);
        }

        return (string) $pdf->Output('', 'S');
    }

    private function row(TCPDF $pdf, string $label, string $value, float $labelWidth): void
    {
        $pdf->SetFont(self::FONT, '', 9);
        $width = 595.28 - 112 - $labelWidth;
        $height = max($pdf->getStringHeight($labelWidth, $label), $pdf->getStringHeight($width, $value)) + 3;
        if ($pdf->GetY() + $height > 841.89 - 56) {
            $pdf->AddPage('P', 'A4');
        }
        $y = $pdf->GetY();
        $pdf->SetFont(self::FONT, 'B', 9);
        $pdf->MultiCell($labelWidth, $height, $label, 0, 'L', false, 0, 56, $y);
        $pdf->SetFont(self::FONT, '', 9);
        $pdf->MultiCell($width, $height, $value, 0, 'L', false, 1, 56 + $labelWidth, $y);
        $pdf->SetY($y + $height);
    }

    /** Ein Bild als PDF-Seite in A4, eingepasst mit Rand. */
    public function image(string $path, int $width, int $height): string
    {
        $pdf = self::document('Bild');
        $pdf->SetAutoPageBreak(false);
        $landscape = $width > $height;
        [$pageWidth, $pageHeight] = $landscape ? [841.89, 595.28] : [595.28, 841.89];
        $pdf->AddPage($landscape ? 'L' : 'P', 'A4');
        // Pixel bei 96 dpi, höchstens die Seite mit 28 Punkt Rand
        $scale = min(0.75, ($pageWidth - 56) / $width, ($pageHeight - 56) / $height);
        $pdf->Image($path, ($pageWidth - $width * $scale) / 2, 28, $width * $scale, $height * $scale);

        return (string) $pdf->Output('', 'S');
    }

    private static function document(string $title): TCPDF
    {
        $pdf = new TCPDF('P', 'pt', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->SetCreator('EduKSX-Sign');
        $pdf->SetAuthor('');
        $pdf->SetTitle($title);

        return $pdf;
    }
}
