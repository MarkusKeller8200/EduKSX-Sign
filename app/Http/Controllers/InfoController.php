<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AppVersion;
use App\Support\Operator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Öffentliche Seiten: Hilfe, Rechtliches, Versionen, Entwicklung und Sitemap. */
final class InfoController
{
    /** Adresse → Titel und Beschreibung */
    public const PAGES = [
        'hilfe' => ['Hilfe', 'So legen Sie Dokumente ab, holen Unterschriften ein und unterschreiben selbst.'],
        'datenschutz' => ['Datenschutz', 'Welche Daten EduKSX-Sign bearbeitet, wer sie sieht und wann sie gelöscht werden.'],
        'rechtliches' => ['Rechtliches', 'Lizenz, Haftung und Stufen der elektronischen Unterschrift.'],
        'impressum' => ['Impressum', 'Verantwortung und Kontakt.'],
        'versionen' => ['Das ist neu', 'Was sich in EduKSX-Sign geändert hat.'],
        'ki-hinweise' => ['Hinweise zu KI', 'Wie künstliche Intelligenz an der Entwicklung beteiligt ist.'],
        'entwickler' => ['Für die Entwicklung', 'Quellcode, Schnittstelle und Einbindung in andere Module.'],
        'api/docs' => ['API', 'Endpunkte von EduKSX-Sign.'],
    ];

    public function start(Request $request): Response|RedirectResponse
    {
        return $request->user() instanceof User ? redirect('/ablage') : Inertia::render('start');
    }

    public function show(string $page): Response
    {
        [$title, $description] = self::PAGES[$page];
        $props = ['title' => $title, 'description' => $description];
        if ($page === 'versionen') {
            $props['changelog'] = (string) @file_get_contents(base_path('CHANGELOG.md'));
            $props['version'] = AppVersion::release();
        }
        if ($page === 'impressum' || $page === 'datenschutz') {
            $props['operator'] = Operator::data();
        }
        if ($page === 'api/docs') {
            $props['operations'] = self::operations();
        }

        return Inertia::render('info/'.str_replace('/', '-', $page), $props);
    }

    /** Inhalt kommt aus den Menüdaten der Oberfläche (resources/js/lib/nav.tsx und sitemap-pages.ts). */
    public function sitemap(): Response
    {
        return Inertia::render('info/sitemap');
    }

    public function openapi(): BinaryFileResponse
    {
        return new BinaryFileResponse(base_path('openapi/sign-v1.json'), 200, ['Content-Type' => 'application/json']);
    }

    /** @return list<array{method: string, path: string, summary: string, tag: string}> */
    private static function operations(): array
    {
        $spec = json_decode((string) file_get_contents(base_path('openapi/sign-v1.json')), true);
        $list = [];
        foreach ($spec['paths'] ?? [] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if (in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    $list[] = ['method' => strtoupper($method), 'path' => (string) $path, 'summary' => (string) ($operation['summary'] ?? ''), 'tag' => (string) ($operation['tags'][0] ?? 'Allgemein')];
                }
            }
        }

        return $list;
    }
}
