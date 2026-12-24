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

    public static function vault(FileVault $vault, string $key, string $name, string $mime, bool $inline): StreamedResponse
    {
        return new StreamedResponse(function () use ($vault, $key): void {
            $vault->read($key, function (string $chunk): void {
                echo $chunk;
            });
        }, 200, self::headers($name, $mime, $inline));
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
