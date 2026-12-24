<?php

namespace App\Documents;

use Illuminate\Support\Facades\Log;

/** Virenprüfung mit ClamAV: Datei über TCP an clamd (INSTREAM). Ohne Antwort wird der Upload abgewiesen. */
final class ClamAvScanner implements VirusScanner
{
    public function __construct(private readonly string $host, private readonly int $port, private readonly int $timeout) {}

    public function check(string $path): void
    {
        $socket = @stream_socket_client("tcp://{$this->host}:{$this->port}", $code, $message, 5);
        $file = fopen($path, 'rb');
        if ($socket === false || $file === false) {
            Log::error('sign.virus_scan: clamd nicht erreichbar');
            throw self::unavailable();
        }
        stream_set_timeout($socket, $this->timeout);
        try {
            fwrite($socket, "zINSTREAM\0");
            while (! feof($file)) {
                $chunk = (string) fread($file, 65536);
                if ($chunk !== '' && @fwrite($socket, pack('N', strlen($chunk)).$chunk) === false) {
                    throw self::unavailable();
                }
            }
            fwrite($socket, pack('N', 0));
            $answer = trim((string) stream_get_contents($socket), "\0\r\n ");
        } finally {
            fclose($file);
            fclose($socket);
        }
        if (str_ends_with($answer, 'FOUND')) {
            Log::warning('sign.virus_scan: Datei abgewiesen');
            throw new UploadRejected('infected', 'Die Virenprüfung hat in dieser Datei Schadsoftware gefunden. Sie wurde nicht gespeichert.');
        }
        if (! str_ends_with($answer, 'OK')) {
            Log::error('sign.virus_scan: unerwartete Antwort von clamd');
            throw self::unavailable();
        }
    }

    public function active(): bool
    {
        return true;
    }

    private static function unavailable(): UploadRejected
    {
        return new UploadRejected('scan_unavailable', 'Die Virenprüfung antwortet nicht. Bitte später nochmals hochladen.');
    }
}
