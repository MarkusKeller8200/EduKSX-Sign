<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AppVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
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
        'versionen' => ['Versionen', 'Was sich in EduKSX-Sign geändert hat.'],
        'ki-hinweise' => ['Hinweise zu KI', 'Wie künstliche Intelligenz an der Entwicklung beteiligt ist.'],
        'entwickler' => ['Für Entwicklerinnen und Entwickler', 'Quellcode, Schnittstelle und Einbindung in andere Module.'],
        'api/docs' => ['API', 'Endpunkte von EduKSX-Sign.'],
    ];

    /** Seiten der angemeldeten Person für die Sitemap: Adresse → Titel, Recht */
    public const APP_PAGES = [
        'ablage' => ['Meine Ablage', 'documents.read'], 'eingang' => ['Zu unterschreiben', 'requests.write'], 'prozesse' => ['Signaturprozesse', 'processes.read'],
        'pruefen' => ['PDF prüfen', 'seals.verify'], 'abgleich' => ['Abgleich mit OneDrive', 'sync.write'], 'konto' => ['Mein Konto', null],
        'admin' => ['Administration', 'administration.access'], 'admin/konten' => ['Konten', 'users.manage'], 'admin/module' => ['Zugänge für Module', 'service_accounts.manage'], 'admin/ablage-zugriff' => ['Zugriff auf eine Ablage', 'storage.inspect'],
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
        if ($page === 'api/docs') {
            $props['operations'] = self::operations();
        }

        return Inertia::render('info/'.str_replace('/', '-', $page), $props);
    }

    public function sitemap(): Response
    {
        $public = [['href' => '/', 'title' => 'Startseite']];
        foreach (self::PAGES as $path => [$title]) {
            $public[] = ['href' => '/'.$path, 'title' => $title];
        }
        $app = [];
        foreach (self::APP_PAGES as $path => [$title, $ability]) {
            if (auth()->check() && ($ability === null || Gate::allows($ability))) {
                $app[] = ['href' => '/'.$path, 'title' => $title];
            }
        }

        return Inertia::render('info/sitemap', ['public' => $public, 'app' => $app]);
    }

    public function sitemapXml(): HttpResponse
    {
        $urls = implode('', array_map(fn (string $path): string => '<url><loc>'.e(url($path)).'</loc></url>', ['/', ...array_map(fn (string $p): string => '/'.$p, array_keys(self::PAGES))]));

        return new HttpResponse('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /** Interne Anwendung mit persönlichen Dokumenten: gar nicht in Suchmaschinen (eduksx.search_index bleibt aus). */
    public function robots(): HttpResponse
    {
        return new HttpResponse("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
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
