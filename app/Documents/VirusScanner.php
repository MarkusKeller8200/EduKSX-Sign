<?php

namespace App\Documents;

/** Virenprüfung beim Hochladen (SGN-NF-02). */
interface VirusScanner
{
    /** @throws UploadRejected wenn die Datei befallen ist oder die Prüfung nicht möglich war */
    public function check(string $path): void;

    /** Ist eine echte Prüfung eingerichtet? Sonst zeigt die Oberfläche einen Hinweis. */
    public function active(): bool;
}
