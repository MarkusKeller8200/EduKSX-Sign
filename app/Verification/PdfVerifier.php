<?php

namespace App\Verification;

use App\Documents\WorkFiles;
use App\Models\DocumentVersion;
use App\Models\Seal;
use App\Models\SignatureProcess;
use App\Models\User;
use App\Support\Refused;
use OpenSSLCertificate;

/**
 * Prüfbericht zu einem PDF (SGN-F-17). Geprüft wird: Wurde der unterschriebene Teil verändert, wer hat unterschrieben,
 * deckt die Signatur das ganze Dokument ab? Ob das Zertifikat von einem anerkannten Anbieter stammt und gültig war,
 * prüft das Modul nicht; der Bericht sagt das und verweist auf den Validator des Bundes.
 */
final class PdfVerifier
{
    /** @return array<string, mixed> */
    public function verify(string $path, string $organizationId, User $viewer): array
    {
        if (file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            throw new Refused('not_a_pdf', 'Prüfen geht nur mit PDF-Dateien.', 422);
        }
        $sha256 = (string) hash_file('sha256', $path);
        $signatures = WorkFiles::run(fn (WorkFiles $work): array => $this->signatures($path, $work));

        return [
            'sha256' => $sha256,
            'signatures' => $signatures,
            'known_result' => $this->known($sha256, $organizationId, $viewer),
            'verdict' => match (true) {
                $signatures === [] => 'none',
                array_filter($signatures, fn (array $s): bool => ! $s['intact']) !== [] => 'changed',
                array_filter($signatures, fn (array $s): bool => $s['covers_whole_document']) === [] => 'extended',
                default => 'intact',
            },
            'trust_checked' => false,
        ];
    }

    /** @return list<array{index: int, intact: bool, covers_whole_document: bool, signer: string|null, issuer: string|null, certificate_valid_from: string|null, certificate_valid_to: string|null, claimed_at: string|null, format: string|null}> */
    private function signatures(string $path, WorkFiles $work): array
    {
        $size = (int) filesize($path);
        $bytes = (string) file_get_contents($path);
        preg_match_all('/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/', $bytes, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $found = [];
        foreach ($matches as $index => $match) {
            [$start, $length, $second, $rest] = array_map(fn (int $i): int => (int) $match[$i][0], [1, 2, 3, 4]);
            $valid = $start === 0 && $length > 0 && $second > $length && $second + $rest <= $size;
            $contents = $valid ? trim(substr($bytes, $length, $second - $length)) : '';
            // Zwischen den beiden Teilen darf nur die Signatur selbst stehen, sonst liesse sich dort Inhalt verstecken
            $hex = preg_match('/^<([0-9a-fA-F\s]*)>$/', $contents, $m) === 1 ? (string) preg_replace('/\s/', '', $m[1]) : '';
            $cms = $hex !== '' && strlen($hex) % 2 === 0 ? self::der((string) hex2bin($hex)) : null;
            $result = $cms !== null ? $this->check(substr($bytes, 0, $length).substr($bytes, $second, $rest), $cms, $work, $index) : ['intact' => false, 'certificate' => null];
            $certificate = $result['certificate'] !== null ? (openssl_x509_parse($result['certificate']) ?: []) : [];
            $dictionary = substr($bytes, max(0, $match[0][1] - 2000), 2000).substr($bytes, $second, 2000);
            $found[] = [
                'index' => $index + 1, 'intact' => $result['intact'], 'covers_whole_document' => $valid && $second + $rest === $size,
                'signer' => self::commonName($certificate['subject'] ?? null), 'issuer' => self::commonName($certificate['issuer'] ?? null),
                'certificate_valid_from' => isset($certificate['validFrom_time_t']) ? gmdate('Y-m-d\TH:i:s\Z', (int) $certificate['validFrom_time_t']) : null,
                'certificate_valid_to' => isset($certificate['validTo_time_t']) ? gmdate('Y-m-d\TH:i:s\Z', (int) $certificate['validTo_time_t']) : null,
                // Zeitangabe der unterschreibenden Software, kein geprüfter Zeitstempel
                'claimed_at' => preg_match('/\/M\s*\(D:(\d{14})/', $dictionary, $t) === 1 ? self::pdfTime($t[1]) : null,
                'format' => preg_match('/\/SubFilter\s*\/([A-Za-z0-9.]+)/', $dictionary, $f) === 1 ? $f[1] : null,
            ];
        }

        return $found;
    }

    /** @return array{intact: bool, certificate: OpenSSLCertificate|null} */
    private function check(string $signed, string $cms, WorkFiles $work, int $index): array
    {
        $content = $work->write("inhalt-{$index}", $signed);
        $signature = $work->write("signatur-{$index}", $cms);
        $certificates = $work->path("zertifikat-{$index}.pem");
        while (openssl_error_string() !== false);
        // NOVERIFY: ohne Prüfung der Zertifikatskette (steht so im Bericht); Inhalt und Unterschrift werden geprüft
        $ok = openssl_cms_verify($content, OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_DETACHED, $certificates, [], null, null, null, $signature, OPENSSL_ENCODING_DER);
        $certificate = is_file($certificates) ? openssl_x509_read((string) file_get_contents($certificates)) : false;

        return ['intact' => $ok === true, 'certificate' => $certificate === false ? null : $certificate];
    }

    /** Füllbytes nach der Signatur entfernen: Länge steht im Kopf der DER-Struktur. */
    private static function der(string $bytes): ?string
    {
        if (strlen($bytes) < 4 || ord($bytes[0]) !== 0x30) {
            return null;
        }
        $first = ord($bytes[1]);
        if ($first < 0x80) {
            return substr($bytes, 0, 2 + $first);
        }
        $count = $first & 0x7F;
        if ($count === 0 || $count > 4) {
            return $count === 0 ? $bytes : null;
        }
        $length = 0;
        for ($i = 0; $i < $count; $i++) {
            $length = $length * 256 + ord($bytes[2 + $i] ?? "\0");
        }

        return strlen($bytes) >= 2 + $count + $length ? substr($bytes, 0, 2 + $count + $length) : null;
    }

    private static function commonName(mixed $name): ?string
    {
        $value = is_array($name) ? ($name['CN'] ?? $name['O'] ?? null) : null;

        return is_array($value) ? implode(', ', $value) : ($value === null ? null : (string) $value);
    }

    private static function pdfTime(string $digits): string
    {
        return substr($digits, 0, 4).'-'.substr($digits, 4, 2).'-'.substr($digits, 6, 2).'T'.substr($digits, 8, 2).':'.substr($digits, 10, 2).':'.substr($digits, 12, 2);
    }

    /**
     * Ist die Datei bitgenau ein Ergebnis dieser Installation? Nummer und Zeit nur für Beteiligte.
     *
     * @return array{kind: string, number: string|null, at: string|null, is_test: bool}|null
     */
    private function known(string $sha256, string $organizationId, User $viewer): ?array
    {
        $process = SignatureProcess::query()->where('organization_id', $organizationId)->where('result_sha256', $sha256)->first();
        if ($process !== null) {
            $involved = $process->initiator_id === $viewer->id || $process->participants()->where('user_id', $viewer->id)->exists();

            return ['kind' => 'signed', 'number' => $involved ? $process->number : null, 'at' => $involved ? $process->completed_at?->utc()->format('Y-m-d\TH:i:s\Z') : null, 'is_test' => $process->provider === 'fake'];
        }
        $seal = Seal::query()->where('organization_id', $organizationId)->where('result_sha256', $sha256)->first();
        if ($seal !== null) {
            return ['kind' => 'sealed', 'number' => null, 'at' => $seal->sealed_at->utc()->format('Y-m-d\TH:i:s\Z'), 'is_test' => $seal->is_test];
        }

        return DocumentVersion::query()->where('user_id', $viewer->id)->where('sha256', $sha256)->exists() ? ['kind' => 'own_document', 'number' => null, 'at' => null, 'is_test' => false] : null;
    }
}
