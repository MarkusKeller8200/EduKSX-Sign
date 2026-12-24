<?php

namespace App\Console\Commands;

use App\Documents\FileVault;
use App\Models\DocumentVersion;
use App\Models\SignatureProcess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Datenbank und Objektspeicher vergleichen, vor allem nach dem Zurückspielen einer Sicherung (docs/BETRIEB.md). */
class CheckFiles extends Command
{
    /** Jüngere Dateien bleiben: Ein Vorgang legt sie kurz vor dem Eintrag in der Datenbank ab. */
    private const MIN_AGE_HOURS = 24;

    protected $signature = 'sign:dateien-pruefen {--aufraeumen : Dateien ohne Eintrag in der Datenbank löschen, die älter als ein Tag sind}';

    protected $description = 'Fehlende und überzählige Dateien im Objektspeicher suchen';

    public function handle(): int
    {
        $disk = Storage::disk((string) config('sign.files.disk'));
        $known = array_fill_keys([
            ...DocumentVersion::query()->withoutGlobalScopes()->pluck('storage_key')->all(),
            ...SignatureProcess::query()->withoutGlobalScopes()->whereNotNull('work_storage_key')->pluck('work_storage_key')->all(),
            ...SignatureProcess::query()->withoutGlobalScopes()->whereNotNull('result_storage_key')->pluck('result_storage_key')->all(),
        ], true);
        $files = array_fill_keys($disk->allFiles('v1'), true);
        $missing = array_diff_key($known, $files);
        $limit = now()->subHours(self::MIN_AGE_HOURS)->getTimestamp();
        $spare = array_filter(array_keys(array_diff_key($files, $known, array_fill_keys(array_map(FileVault::previewKey(...), array_keys($known)), true))), fn (string $key): bool => $disk->lastModified($key) < $limit);

        $this->line('Einträge: '.count($known).', Dateien: '.count($files).', fehlend: '.count($missing).', ohne Eintrag: '.count($spare));
        foreach (array_keys($missing) as $key) {
            $this->error('Fehlt: '.$key);
        }
        if ($spare !== [] && $this->option('aufraeumen')) {
            if ($known === [] && ! $this->confirm('Die Datenbank kennt keine einzige Datei. Wirklich alle Dateien löschen?')) {
                return self::FAILURE;
            }
            $disk->delete($spare);
            $this->info(count($spare).' Dateien ohne Eintrag gelöscht.');
        }

        return $missing === [] ? self::SUCCESS : self::FAILURE;
    }
}
