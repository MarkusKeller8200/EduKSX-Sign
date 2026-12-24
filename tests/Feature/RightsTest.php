<?php

namespace Tests\Feature;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Rechte-Matrix (SGN-G-07): jede Adresse mit jedem Recht, positiv und negativ je Rolle. */
final class RightsTest extends TestCase
{
    use RefreshDatabase;

    /** Von Hand festgehalten: eine Änderung an config/eduksx.php muss hier bewusst nachgezogen werden. */
    private const MATRIX = [
        'documents.read' => ['staff', 'seal_officer', 'admin'],
        'documents.write' => ['staff', 'seal_officer', 'admin'],
        'processes.read' => ['staff', 'seal_officer', 'admin'],
        'processes.write' => ['staff', 'seal_officer', 'admin'],
        'requests.write' => ['staff', 'seal_officer', 'admin'],
        'sync.write' => ['staff', 'seal_officer', 'admin'],
        'seals.verify' => ['staff', 'seal_officer', 'admin'],
        'seals.write' => ['seal_officer', 'admin'],
        'administration.access' => ['admin'],
        'users.manage' => ['admin'],
        'settings.manage' => ['admin'],
        'service_accounts.manage' => ['admin'],
        'storage.inspect' => ['admin'],
    ];

    public function test_every_protected_address_follows_the_matrix(): void
    {
        $seen = [];
        foreach (Role::cases() as $role) {
            $user = $this->person($role);
            foreach (Route::getRoutes()->getRoutes() as $route) {
                foreach ($this->abilities($route) as $ability) {
                    $this->assertArrayHasKey($ability, self::MATRIX, 'Recht ohne Eintrag in der Matrix.');
                    $seen[$ability] = ($seen[$ability] ?? 0) + 1;
                }
                if ($this->abilities($route) === []) {
                    continue;
                }
                $allowed = array_all($this->abilities($route), fn (string $a): bool => in_array($role->value, self::MATRIX[$a], true));
                $method = $route->methods()[0];
                $path = '/'.preg_replace(['/\{version\}/', '/\{[^}]+\}/'], ['1', '01937a00-0000-7000-8000-00000000000a'], $route->uri());
                $status = $this->signedIn($user)->json($method, $path)->status();
                // erlaubt heisst hier: nicht am Recht gescheitert (unbekannte ID oder leere Angaben sind in Ordnung)
                $this->assertSame($allowed, $status !== 403, "{$role->value} {$method} {$path}: {$status}");
                $this->assertLessThan(500, $status === 503 ? 0 : $status, "{$role->value} {$method} {$path}: {$status}");
            }
        }
        ksort($seen);
        $expected = array_keys(self::MATRIX);
        sort($expected);
        $this->assertSame($expected, array_keys($seen), 'Jedes Recht schützt mindestens eine Adresse.');
    }

    public function test_every_address_behind_sign_in_names_a_right(): void
    {
        // Eigenes Konto und Abmelden stehen jeder angemeldeten Person offen
        $own = '#^(konto(/.*)?|abmelden|anmelden/.*|bestaetigen.*|eduksx/.*)$#';
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (in_array('second-factor', $route->gatherMiddleware(), true) && preg_match($own, $route->uri()) !== 1) {
                $this->assertNotSame([], $this->abilities($route), $route->uri());
            }
        }
    }

    /** @return list<string> */
    private function abilities(LaravelRoute $route): array
    {
        $abilities = [];
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                $abilities[] = substr($middleware, 4);
            }
        }

        return $abilities;
    }
}
