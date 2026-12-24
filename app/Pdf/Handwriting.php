<?php

namespace App\Pdf;

/**
 * Sichtbare Unterschrift auf einem PDF: gezeichnete Linien oder ein geschriebener Name. Linien als Text
 * «strokes:BREITExHÖHE;x,y x,y|x,y x,y» statt als Bilddatei: scharf in jeder Grösse und ohne fremde Bilddaten.
 */
final class Handwriting
{
    public const MAX_LENGTH = 20000;

    /** Strichstärke in den Einheiten der Zeichnung (`signature-dialog.tsx`) */
    public const LINE = 6.0;

    /** Schriftgrösse eines geschriebenen Namens in Punkt */
    public const NAME_SIZE = 18.0;

    private const PREFIX = 'strokes:';

    private const MAX_NAME = 100;

    public static function isValid(string $content): bool
    {
        if (str_starts_with($content, self::PREFIX)) {
            return self::parse($content) !== null;
        }

        return trim($content) !== '' && mb_strlen($content) <= self::MAX_NAME && preg_match('/[\x00-\x1f]/', $content) === 0;
    }

    /** @return array{width: int, height: int, strokes: list<list<array{int, int}>>}|null null: keine Zeichnung */
    public static function parse(string $content): ?array
    {
        if (strlen($content) > self::MAX_LENGTH || preg_match('/^strokes:(\d{1,4})x(\d{1,4});([\d, |]+)$/D', $content, $m) !== 1) {
            return null;
        }
        [$width, $height] = [(int) $m[1], (int) $m[2]];
        if ($width < 1 || $height < 1) {
            return null;
        }
        $strokes = [];
        foreach (explode('|', $m[3]) as $line) {
            $stroke = [];
            foreach (explode(' ', $line) as $point) {
                if (preg_match('/^(\d{1,4}),(\d{1,4})$/D', $point, $p) !== 1 || (int) $p[1] > $width || (int) $p[2] > $height) {
                    return null;
                }
                $stroke[] = [(int) $p[1], (int) $p[2]];
            }
            // ein Punkt braucht zwei Enden, damit er gezeichnet wird
            $strokes[] = count($stroke) === 1 ? [$stroke[0], $stroke[0]] : $stroke;
        }

        return ['width' => $width, 'height' => $height, 'strokes' => $strokes];
    }
}
