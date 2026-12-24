<?php

namespace Tests\Feature;

use App\Accounts\AccountService;
use App\Accounts\PersonExport;
use App\Auth\TwoFactor;
use App\Enums\Role;
use App\Http\Controllers\InfoController;
use App\Models\Document;
use App\Models\Folder;
use App\Models\StorageAccessGrant;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AccessTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{Role, string, string, bool}> */
    public static function matrix(): iterable
    {
        $rules = [
            ['GET', '/admin', [Role::Admin]], ['GET', '/admin/konten', [Role::Admin]], ['GET', '/admin/module', [Role::Admin]], ['GET', '/admin/ablage-zugriff', [Role::Admin]],
            ['GET', '/ablage', Role::cases()], ['GET', '/eingang', Role::cases()], ['GET', '/prozesse', Role::cases()], ['GET', '/abgleich', Role::cases()], ['GET', '/pruefen', Role::cases()], ['GET', '/konto', Role::cases()],
        ];
        foreach ($rules as [$method, $path, $roles]) {
            foreach (Role::cases() as $role) {
                yield $role->value.' '.$path => [$role, $method, $path, in_array($role, $roles, true)];
            }
        }
    }

    #[DataProvider('matrix')]
    public function test_role_matrix(Role $role, string $method, string $path, bool $allowed): void
    {
        $this->signedIn($this->person($role))->json($method, $path)->assertStatus($allowed ? 200 : 403);
    }

    public function test_only_seal_officers_may_seal(): void
    {
        foreach (Role::cases() as $role) {
            $user = $this->person($role);
            $document = $this->upload($user, $this->pdf())['data'];
            $this->api($user, 'POST', '/org/seals', ['document_id' => $document['id']])->assertStatus($role === Role::Staff ? 403 : 201);
        }
        $this->assertSame(2, Document::query()->where('name', 'Vertrag_seal.pdf')->count());
    }

    public function test_every_page_needs_sign_in_and_the_second_factor(): void
    {
        $public = ['/', '/up', '/health', '/anmelden', '/anmelden/code', '/anmelden/einrichten', '/sitemap', '/sitemap.xml', '/robots.txt', '/openapi/sign-v1.json', '/bestaetigen', ...array_map(fn (string $p): string => '/'.$p, array_keys(InfoController::PAGES))];
        $checked = 0;
        foreach (Route::getRoutes()->get('GET') as $route) {
            $path = '/'.ltrim($route->uri(), '/');
            if (in_array($path, $public, true) || str_starts_with($path, '/.well-known') || str_starts_with($path, '/_') || str_contains($path, 'module-requests') || str_starts_with($path, '/api/health') || str_starts_with($path, '/storage/')) {
                continue;
            }
            $path = preg_replace('/\{[^}]+\}/', '01937a00-0000-7000-8000-00000000000a', $path);
            $this->assertContains($this->getJson((string) $path)->status(), in_array($path, ['/metrics'], true) ? [404] : [401, 403], $path);
            $checked++;
        }
        $this->assertGreaterThan(30, $checked);
        $this->actingAs($this->person())->getJson('/api/v1/me/documents')->assertUnauthorized();
        $this->actingAs($this->person())->get('/ablage')->assertRedirect('/anmelden');
    }

    public function test_sign_in_with_password_and_code(): void
    {
        $secret = Totp::secret();
        $user = $this->person(Role::Staff, ['two_factor_secret' => $secret]);
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'falsch'])->assertSessionHasErrors();
        $this->assertGuest();
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'geheim-geheim-geheim'])->assertRedirect('/anmelden/code');
        $this->assertGuest();
        $this->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors();
        $this->post('/anmelden/code', ['code' => Totp::code($secret)])->assertRedirect('/ablage');
        $this->assertAuthenticatedAs($user);
        $this->get('/ablage')->assertOk();
    }

    public function test_a_session_ends_after_twelve_hours_even_when_used(): void
    {
        $user = $this->person();
        $this->signedIn($user)->withSession(['auth.two_factor_confirmed_at' => now()->subHours(11)->getTimestamp()])->get('/ablage')->assertOk();
        $this->signedIn($user)->withSession(['auth.two_factor_confirmed_at' => now()->subHours(12)->getTimestamp()])->get('/ablage')->assertRedirect('/anmelden');
    }

    public function test_disabled_accounts_and_start_passwords(): void
    {
        $user = $this->person(Role::Staff, ['password_changed_at' => null]);
        $this->signedIn($user)->get('/ablage')->assertRedirect('/konto/passwort');
        $this->put('/konto/passwort', ['current_password' => 'geheim-geheim-geheim', 'password' => 'mein ganz eigenes Passwort 7', 'password_confirmation' => 'mein ganz eigenes Passwort 7'])->assertRedirect('/ablage');
        $this->get('/ablage')->assertOk();
        $user->forceFill(['disabled_at' => now()])->save();
        $this->get('/ablage')->assertRedirect('/anmelden');
        app('auth')->forgetGuards();
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'mein ganz eigenes Passwort 7'])->assertSessionHasErrors();
    }

    public function test_other_organization_sees_nothing(): void
    {
        $document = $this->upload($this->person(), $this->pdf())['data'];
        OrganizationContext::set(self::OTHER_ORGANIZATION);
        $stranger = $this->person(Role::Admin, ['organization_id' => self::OTHER_ORGANIZATION]);
        OrganizationContext::set((string) config('sign.organization_id'));
        $response = $this->api($stranger, 'GET', '/me/documents/'.$document['id']);
        $this->assertContains($response->status(), [401, 403, 404]);
        $this->assertStringNotContainsString('Vertrag', $response->getContent());
        // Eine Administration sieht nur Konten der eigenen Organisation
        $this->signedIn($stranger)->get('/admin/konten')->assertInertia(fn (AssertableInertia $page) => $page->has('users', 1)->where('users.0.id', $stranger->id));
        $this->signedIn($stranger)->put('/admin/konten/'.Document::query()->withoutGlobalScopes()->sole()->user_id.'/status', ['active' => false])->assertNotFound();
    }

    public function test_access_to_a_foreign_storage_needs_reason_ends_and_is_visible(): void
    {
        $owner = $this->person();
        $document = $this->upload($owner, $this->pdf())['data'];
        $admin = $this->person(Role::Admin);
        $this->signedIn($admin)->post('/admin/ablage-zugriff', ['owner_id' => $owner->id, 'reason' => 'kurz'])->assertSessionHasErrors('reason');
        $this->post('/admin/ablage-zugriff', ['owner_id' => $owner->id, 'reason' => 'Übergabe nach Austritt, Auftrag Schulleitung'])->assertRedirect();
        $grant = StorageAccessGrant::query()->sole();
        $path = '/admin/ablage-zugriff/'.$grant->id;
        $this->get($path)->assertOk();
        $this->get("{$path}/dokumente/{$document['id']}")->assertOk();
        $this->assertGreaterThanOrEqual(2, DB::table('security_events')->where('action', 'like', 'storage.%')->count());
        $this->signedIn($this->person(Role::Admin))->get($path)->assertNotFound();
        $this->signedIn($owner)->get('/konto')->assertInertia(fn (AssertableInertia $page) => $page->where('grants.0.grantee_name', $admin->name));
        $grant->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->signedIn($admin)->get("{$path}/dokumente/{$document['id']}")->assertForbidden();
    }

    public function test_person_export_covers_every_table_and_deletion_leaves_nothing(): void
    {
        $user = $this->person();
        $this->upload($user, $this->pdf());
        $data = app(PersonExport::class)->data($user);
        foreach (['account', 'folders', 'documents', 'signature_processes', 'signature_requests', 'sync', 'sync_events'] as $part) {
            $this->assertArrayHasKey($part, $data);
        }
        $this->assertSame($user->email, $data['account']['email']);
        $zip = $this->signedIn($user)->get('/konto/export')->assertOk()->streamedContent();
        $this->assertStringStartsWith('PK', $zip);

        $accounts = app(AccountService::class);
        $user->forceFill(['disabled_at' => now()])->save();
        $accounts->delete($user);
        $this->assertSame(0, User::query()->count() + Document::query()->count() + Folder::query()->count());
        $this->assertSame([], Storage::disk(config('sign.files.disk'))->allFiles());
    }

    public function test_the_last_admin_stays(): void
    {
        $admin = $this->person(Role::Admin);
        $this->signedIn($admin)->put("/admin/konten/{$admin->id}/status", ['active' => false])->assertSessionHasErrors('action');
        $this->put("/admin/konten/{$admin->id}", ['name' => $admin->name, 'role' => 'staff'])->assertSessionHasErrors('role');
        $this->withSession(['eduksx.step_up_at' => now()->subDay()->getTimestamp()])->post('/admin/konten', ['name' => 'Neu', 'email' => 'neu@schule.example', 'role' => 'staff'])->assertRedirect();
        $this->assertSame(1, User::query()->count(), 'Ohne frische Bestätigung keine Änderung an Konten.');
        $this->assertTrue(TwoFactor::required());
    }

    public function test_operator_details_come_from_the_administration(): void
    {
        $this->get('/impressum')->assertInertia(fn ($page) => $page->where('operator.name', ''));
        $this->signedIn($this->person())->put('/admin/angaben', ['name' => 'Fremd'])->assertForbidden();
        $admin = $this->person(Role::Admin);
        $values = ['name' => 'Schule Beispiel', 'address' => 'Musterweg 1, 8000 Musterhausen', 'contact' => 'info@schule.example', 'privacy_contact' => 'datenschutz@schule.example'];
        $this->signedIn($admin)->get('/admin/angaben')->assertOk();
        $this->put('/admin/angaben', [...$values, 'name' => str_repeat('x', 121)])->assertSessionHasErrors('name');
        $this->put('/admin/angaben', $values)->assertSessionHasNoErrors();
        $this->get('/impressum')->assertInertia(fn ($page) => $page->where('operator', $values));
        $this->get('/datenschutz')->assertInertia(fn ($page) => $page->where('operator.privacy_contact', 'datenschutz@schule.example'));
        $this->assertDatabaseHas('data_changes', ['subject_type' => 'settings', 'subject_id' => 'operator.name']);
    }

    public function test_demo_accounts_get_new_start_passwords_on_request(): void
    {
        $this->artisan('sign:testdaten')->assertSuccessful();
        $hash = User::query()->where('email', 'admin@schule.example')->value('password');
        $this->artisan('sign:testdaten')->expectsOutputToContain('(besteht schon)')->assertSuccessful();
        $this->assertSame($hash, User::query()->where('email', 'admin@schule.example')->value('password'));
        $this->artisan('sign:testdaten --neue-passwoerter')->doesntExpectOutputToContain('(besteht schon)')->assertSuccessful();
        $this->assertNotSame($hash, User::query()->where('email', 'admin@schule.example')->value('password'));
        $this->assertSame(3, User::query()->count());
    }
}
