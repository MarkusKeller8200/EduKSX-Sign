<?php

namespace App\Support;

/** Version, Stufe und Pflichtlinks der Fusszeile (GUIDELINE §4.1). */
final class AppVersion
{
    public static function release(): string
    {
        return trim((string) @file_get_contents(base_path('VERSION'))) ?: '0.0.0';
    }

    /** @return array<string, mixed> */
    public static function footer(): array
    {
        $repository = (string) config('sign.footer.repository');
        $build = strtolower(trim((string) config('sign.footer.build')));
        $stage = (string) config('sign.version.stage');
        $known = preg_match('/^[0-9a-f]{7,40}$/', $build) === 1;

        return [
            'version' => (string) (config('sign.version.dev') ?: self::release()),
            'stage' => $stage,
            'build' => $known && $stage !== 'stabil' ? substr($build, 0, 7) : null,
            'versionHref' => '/versionen',
            'helpHref' => '/hilfe',
            'privacyHref' => '/datenschutz',
            'legalHref' => '/rechtliches',
            // AGPL-3.0 §13: Quellcode der laufenden Version
            'sourceUrl' => $repository.($known ? '/tree/'.$build : ''),
            'issuesUrl' => config('sign.footer.issues') ?: null,
            'links' => array_values(array_filter([
                ['label' => 'Impressum', 'href' => '/impressum'],
                ['label' => 'API', 'href' => '/api/docs'],
                ['label' => 'Entwicklung', 'href' => '/entwickler'],
                ['label' => 'KI-Hinweise', 'href' => '/ki-hinweise'],
                // Kein Datensatz zur Weiternutzung (W10); Einzelheiten unter «Rechtliches»
                ['label' => 'Keine offenen Daten', 'href' => '/rechtliches#daten'],
                ['label' => 'Projektseite', 'href' => (string) config('sign.footer.pages'), 'external' => true],
                ['label' => 'Projekt unterstützen', 'href' => (string) config('sign.footer.donate'), 'external' => true],
            ], fn (array $link): bool => $link['href'] !== '')),
        ];
    }
}
