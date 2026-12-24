<?php

namespace App\Documents;

/** Ohne Virenprüfung: nur für Entwicklung und Tests; in Produktion wird jeder Upload abgewiesen. */
final class NoVirusScanner implements VirusScanner
{
    public function check(string $path): void
    {
        if (app()->isProduction()) {
            throw new UploadRejected('scan_unavailable', 'Hochladen ist gesperrt: Die Virenprüfung ist nicht eingerichtet.');
        }
    }

    public function active(): bool
    {
        return false;
    }
}
