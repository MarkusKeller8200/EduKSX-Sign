<?php

namespace Tests\Feature;

use App\Http\Controllers\InfoController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Sitemap nach EduKSX-Architektur KONZEPT-MODULVORLAGE §4.5 (S1 bis S7). */
class SitemapTest extends TestCase
{
    use RefreshDatabase;

    /** GET-Routen, die keine Seiten sind, mit Grund */
    private const EXCEPTIONS = [
        '/up' => 'Betriebsprüfung', '/health' => 'Betriebsprüfung', '/metrics' => 'Betriebsprüfung',
        '/robots.txt' => 'für Suchmaschinen', '/sitemap.xml' => 'für Suchmaschinen',
        '/openapi/sign-v1.json' => 'JSON, verlinkt unter «API»',
        '/bestaetigen' => 'Zwischenschritt von eduksx/core vor geschützten Seiten',
        '/konto/export' => 'Download unter «Mein Konto»',
        '/admin/ablage-zugriff/{id}/export' => 'Download', '/admin/ablage-zugriff/{id}/dokumente/{document}' => 'Datei',
    ];

    /** Anfänge von Adressen, hinter denen nie Seiten liegen */
    private const PREFIXES = ['/api/v1/' => 'JSON', '/api/health' => 'Betriebsprüfung', '/.well-known/' => 'JSON', '/storage/' => 'Dateien', '/_' => 'Werkzeuge der Entwicklung'];

    public function test_every_page_is_in_the_sitemap(): void
    {
        $listed = [...$this->paths('nav.tsx', 'href'), ...$this->paths('sitemap-pages.ts', 'path')];
        $this->assertSame([], array_diff_assoc($listed, array_unique($listed)), 'Doppelte Einträge');
        $pages = [];
        foreach (Route::getRoutes()->get('GET') as $route) {
            $path = '/'.ltrim($route->uri(), '/');
            $prefixes = array_filter(array_keys(self::PREFIXES), fn (string $p): bool => str_starts_with($path, $p));
            if (! isset(self::EXCEPTIONS[$path]) && $prefixes === []) {
                $pages[] = $path;
            }
        }
        $this->assertGreaterThan(25, count($pages));
        $this->assertSame([], array_values(array_diff($pages, $listed)), 'Neue Seite in resources/js/lib/nav.tsx oder sitemap-pages.ts eintragen, sonst hier mit Grund ausnehmen');
        $this->assertSame([], array_values(array_diff($listed, $pages)), 'Eintrag ohne Seite');
    }

    public function test_info_pages_and_sitemap_open_without_sign_in(): void
    {
        foreach (['sitemap', ...array_keys(InfoController::PAGES)] as $page) {
            $this->get('/'.$page)->assertOk();
        }
        $this->signedIn($this->person())->get('/sitemap')->assertOk();
    }

    public function test_search_engines_stay_out(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
        $this->get('/sitemap.xml')->assertNotFound();
        $this->get('/hilfe')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->app['env'] = 'production';
        $this->get('/hilfe')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/sitemap.xml')->assertNotFound();
    }

    /** @return list<string> */
    private function paths(string $file, string $key): array
    {
        preg_match_all("/\\b{$key}: '(\\/[^']*)'/", (string) file_get_contents(resource_path('js/lib/'.$file)), $found);

        return $found[1];
    }
}
