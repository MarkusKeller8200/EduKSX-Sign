<?php

namespace App\Documents;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Verschlüsselter Objektspeicher (SGN-NF-02). Jede Datei hat einen zufälligen Namen ohne Bezug zu Person oder Dateiname
 * und ist mit XChaCha20-Poly1305 (sodium secretstream) in Blöcken verschlüsselt: grosse Dateien brauchen wenig Speicher,
 * jede Veränderung fällt beim Lesen auf.
 *
 * Aufbau: Kennung «EKSV1», Kurzkennung des Schlüssels (8 Bytes), Kopf des Streams (24 Bytes), Blöcke. Mit
 * `sign.files.previous_keys` bleiben ältere Dateien nach einem Schlüsselwechsel lesbar.
 */
final class FileVault
{
    private const MAGIC = 'EKSV1';

    private const CHUNK = 65536;

    private const OVERHEAD = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;

    /** Umgewandelte Anzeige neben ihrer Datei, damit sie beim Löschen nie übrig bleibt. */
    public static function previewKey(string $key): string
    {
        return $key.'-vorschau';
    }

    /** Datei verschlüsselt ablegen; gibt den Speicherort zurück. */
    public function put(string $path, ?string $key = null): string
    {
        $key ??= 'v1/'.date('Y').'/'.Str::lower(Str::random(40));
        $source = fopen($path, 'rb');
        $target = tmpfile();
        if ($source === false || $target === false) {
            throw new RuntimeException('Datei nicht lesbar.');
        }
        try {
            $secret = self::currentKey();
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($secret);
            fwrite($target, self::MAGIC.self::keyId($secret).$header);
            do {
                $chunk = (string) stream_get_contents($source, self::CHUNK);
                $last = feof($source) || strlen($chunk) < self::CHUNK;
                fwrite($target, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $last
                    ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
            } while (! $last);
            rewind($target);
            if (self::disk()->writeStream($key, $target) === false) {
                throw new RuntimeException('Objektspeicher nicht beschreibbar.');
            }
        } finally {
            fclose($source);
            if (is_resource($target)) {
                fclose($target);
            }
        }

        return $key;
    }

    /** @param  callable(string): mixed  $write  erhält die entschlüsselten Blöcke der Reihe nach; `false` beendet das Lesen */
    public function read(string $key, callable $write): void
    {
        $source = self::disk()->readStream($key);
        if (! is_resource($source)) {
            throw new RuntimeException('Datei fehlt im Objektspeicher.');
        }
        try {
            $head = (string) stream_get_contents($source, 5 + 8 + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if (! str_starts_with($head, self::MAGIC)) {
                throw new RuntimeException('Datei im Objektspeicher hat ein unbekanntes Format.');
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($head, 13), self::keyFor(substr($head, 5, 8)));
            do {
                $chunk = (string) stream_get_contents($source, self::CHUNK + self::OVERHEAD);
                $result = $chunk === '' ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);
                if ($result === false) {
                    throw new RuntimeException('Datei im Objektspeicher ist beschädigt oder verändert.');
                }
                [$plain, $tag] = $result;
                if ($write($plain) === false) {
                    return;
                }
            } while ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        } finally {
            fclose($source);
        }
    }

    /** Entschlüsselt in eine Arbeitsdatei schreiben. */
    public function copyTo(string $key, string $path): void
    {
        $target = fopen($path, 'wb');
        if ($target === false) {
            throw new RuntimeException('Arbeitsdatei nicht beschreibbar.');
        }
        try {
            $this->read($key, function (string $chunk) use ($target): void {
                fwrite($target, $chunk);
            });
        } finally {
            fclose($target);
        }
    }

    public function delete(?string $key): void
    {
        if ($key !== null) {
            self::disk()->delete($key);
        }
    }

    public function exists(string $key): bool
    {
        return self::disk()->exists($key);
    }

    /** Grösse der verschlüsselten Datei; der Zuschlag gegenüber dem Inhalt liegt unter einem Promille. */
    public function size(string $key): int
    {
        return self::disk()->size($key);
    }

    /** Grösse des Inhalts, ohne ihn zu entschlüsseln. */
    public function plainSize(string $key): int
    {
        $body = $this->size($key) - 5 - 8 - SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;

        return max(0, $body - (int) ceil($body / (self::CHUNK + self::OVERHEAD)) * self::OVERHEAD);
    }

    /** Ausschnitt lesen: Bytes $from bis und mit $to. Der Strom wird von vorn entschlüsselt, aber nur bis zum Ende des Ausschnitts. */
    public function readRange(string $key, int $from, int $to, callable $write): void
    {
        $position = 0;
        $this->read($key, function (string $chunk) use (&$position, $from, $to, $write): bool {
            $start = max(0, $from - $position);
            $part = $start < strlen($chunk) ? substr($chunk, $start, $to - $position - $start + 1) : '';
            if ($part !== '') {
                $write($part);
            }
            $position += strlen($chunk);

            return $position <= $to;
        });
    }

    private static function disk(): Filesystem
    {
        return Storage::disk((string) config('sign.files.disk'));
    }

    private static function currentKey(): string
    {
        $configured = (string) config('sign.files.key');
        if ($configured !== '') {
            return self::parse($configured);
        }
        if (app()->isProduction()) {
            throw new RuntimeException('SIGN_FILES_KEY fehlt: In Produktion braucht die Ablage einen eigenen Schlüssel.');
        }

        return self::derived((string) config('app.key'));
    }

    private static function keyFor(string $id): string
    {
        $keys = [self::currentKey(), ...array_map(self::parse(...), (array) config('sign.files.previous_keys')), self::derived((string) config('app.key'))];
        foreach ($keys as $key) {
            if (hash_equals(self::keyId($key), $id)) {
                return $key;
            }
        }
        throw new RuntimeException('Der Schlüssel zu dieser Datei fehlt (SIGN_FILES_PREVIOUS_KEYS).');
    }

    private static function keyId(string $key): string
    {
        return substr(hash('sha256', 'eduksx-sign-key-id'.$key, true), 0, 8);
    }

    private static function parse(string $key): string
    {
        $bytes = base64_decode(str_starts_with($key, 'base64:') ? substr($key, 7) : $key, true);
        if ($bytes === false || strlen($bytes) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('Schlüssel der Ablage ist ungültig (base64, 32 Bytes).');
        }

        return $bytes;
    }

    private static function derived(string $appKey): string
    {
        return hash_hkdf('sha256', $appKey, 32, 'eduksx-sign-files');
    }
}
