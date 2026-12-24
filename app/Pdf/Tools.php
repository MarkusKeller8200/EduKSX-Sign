<?php

namespace App\Pdf;

use App\Documents\WorkFiles;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Programme auf dem Server für PDF und Bürodateien: LibreOffice, Ghostscript, qpdf und Poppler. Aufruf immer als Liste
 * (keine Shell), mit Zeitgrenze, in einem eigenen Arbeitsordner und ohne die Umgebung der Anwendung (keine Schlüssel).
 */
final class Tools
{
    /**
     * @param  list<string>  $arguments
     * @param  list<int>  $accepted  Rückgabewerte, die als Erfolg gelten
     */
    public function run(string $tool, array $arguments, WorkFiles $work, array $accepted = [0]): string
    {
        $binary = (string) config('sign.tools.'.$tool);
        // LibreOffice lädt sonst verknüpfte Bilder aus dem Netz: Proxy auf eine geschlossene Adresse
        $environment = array_fill_keys(array_keys(getenv()), false);
        $environment = ['PATH' => (string) getenv('PATH'), 'HOME' => $work->path('.'), 'TMPDIR' => $work->path('.'), 'LANG' => 'C.UTF-8',
            'http_proxy' => 'http://127.0.0.1:9', 'https_proxy' => 'http://127.0.0.1:9', 'no_proxy' => ''] + $environment;
        $process = new Process([$binary, ...$arguments], $work->path('.'), $environment, null, (float) config('sign.tools.timeout'));
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            Log::warning('sign.tools: Zeitgrenze erreicht', ['tool' => $tool]);
            throw new ConversionFailed('timeout', 'Die Umwandlung dauert zu lange. Bitte ein kleineres Dokument verwenden.');
        }
        if (! in_array($process->getExitCode(), $accepted, true)) {
            Log::warning('sign.tools: Aufruf fehlgeschlagen', ['tool' => $tool, 'exit' => $process->getExitCode()]);
            throw new ConversionFailed('failed', 'Das Dokument lässt sich nicht verarbeiten. Ist die Datei beschädigt oder mit einem Passwort geschützt?');
        }

        return $process->getOutput();
    }
}
