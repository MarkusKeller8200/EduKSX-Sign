<?php

namespace App\Documents;

use App\Support\Refused;
use Illuminate\Support\Str;
use Normalizer;

/** Regeln für Namen von Dateien und Ordnern; gleich wie in OneDrive, damit der Abgleich sie übernehmen kann. */
final class FileName
{
    public static function clean(string $name): string
    {
        if (class_exists(Normalizer::class)) {
            $name = Normalizer::normalize($name) ?: $name;   // é aus macOS und é aus Windows sind derselbe Name
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($name === '' || $name === '.' || $name === '..' || mb_strlen($name) > 150 || str_ends_with($name, '.')) {
            throw new Refused('invalid_name', 'Der Name muss 1 bis 150 Zeichen haben und darf nicht mit einem Punkt enden.', 422);
        }
        if (preg_match('/[\x00-\x1F\x7F"*:<>?\/\\\\|]/u', $name) === 1) {
            throw new Refused('invalid_name', 'Diese Zeichen sind im Namen nicht erlaubt: " * : < > ? / \\ |', 422);
        }

        return $name;
    }

    /** @return array{0: string, 1: string} Name ohne Endung, Endung mit Punkt */
    public static function split(string $name): array
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        return $extension === '' || str_starts_with($name, '.') ? [$name, ''] : [substr($name, 0, -strlen($extension) - 1), '.'.$extension];
    }

    /** Endung in Kleinbuchstaben ohne Punkt. */
    public static function extension(string $name): string
    {
        return ltrim(strtolower(self::split($name)[1]), '.');
    }

    /** «Vertrag.docx» und «_sign» → «Vertrag_sign.pdf». */
    public static function result(string $name, string $suffix): string
    {
        return Str::limit(self::split($name)[0], 140, '').$suffix.'.pdf';
    }

    public static function numbered(string $name, int $number): string
    {
        [$base, $extension] = self::split($name);

        return $base.' ('.$number.')'.$extension;
    }
}
