<?php

namespace App\Http;

use App\Documents\FileVault;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Dateien aus der Ablage ausliefern: entschlüsselt im Strom, nie zwischengespeichert, nie als aktiver Inhalt. */
final class FileResponse
{
    private const INLINE = ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'text/plain'];

    /** Mit Ausschnitten (Range): Die Anzeige grosser PDF beginnt, bevor alles übertragen ist (SGN-NF-05). */
    public static function vault(FileVault $vault, string $key, string $name, string $mime, bool $inline): StreamedResponse
    {
        $size = $vault->plainSize($key);
        $headers = self::headers($name, $mime, $inline) + ['Accept-Ranges' => 'bytes'];
        $write = function (string $chunk): void {
            echo $chunk;
        };
        $range = self::range((string) request()->headers->get('Range'), $size);
        if ($range !== null) {
            [$from, $to] = $range;

            return new StreamedResponse(fn () => $vault->readRange($key, $from, $to, $write), 206, $headers + ['Content-Range' => "bytes {$from}-{$to}/{$size}", 'Content-Length' => (string) ($to - $from + 1)]);
        }

        return new StreamedResponse(fn () => $vault->read($key, $write), 200, $headers + ['Content-Length' => (string) $size]);
    }

    /** @return array{int, int}|null null = ganze Datei; mehrere oder ungültige Ausschnitte darf der Server übergehen (RFC 9110 § 14.2) */
    private static function range(string $header, int $size): ?array
    {
        if (preg_match('/^bytes=(\d{1,15})-(\d{0,15})$/D', $header, $m) !== 1 || (int) $m[1] >= $size) {
            return null;
        }
        $to = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);

        return $to < (int) $m[1] ? null : [(int) $m[1], $to];
    }

    public static function bytes(string $bytes, string $name, string $mime): Response
    {
        return new Response($bytes, 200, self::headers($name, $mime, false));
    }

    /** @return array<string, string> */
    private static function headers(string $name, string $mime, bool $inline): array
    {
        $inline = $inline && in_array($mime, self::INLINE, true);
        $fallback = (string) preg_replace('/[^\x20-\x7e]|[%\/\\\\"]/', '_', $name);

        return [
            'Content-Type' => $mime === 'text/plain' ? 'text/plain; charset=utf-8' : ($inline ? $mime : (in_array($mime, self::INLINE, true) ? $mime : 'application/octet-stream')),
            'Content-Disposition' => HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, $fallback),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            // öffnet jemand die Datei direkt im Browser: nichts ausführen, nichts nachladen
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ];
    }
}
