<?php

namespace Tests\Feature;

use App\Auth\FederatedAccounts;
use App\Enums\Role;
use App\Mail\LoginLinkChanged;
use App\Mail\LoginNotice;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Federation\IdentityLinks;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

/** Anmeldung mit dem Schulkonto (SGN-G-05) gegen einen nachgebauten Mandanten; kein Aufruf verlässt den Test. */
final class SchoolLoginTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT = '11111111-2222-4333-8444-555555555555';

    private const CLIENT = '99999999-2222-4333-8444-555555555555';

    private const ENV = ['EDUKSX_ENTRA_TENANT' => self::TENANT, 'EDUKSX_ENTRA_CLIENT' => self::CLIENT, 'EDUKSX_ENTRA_SECOND_FACTOR' => 'true', 'EDUKSX_FEDERATION_SCHULE_SECRET' => 'nur-ein-testwert'];

    /** @var array<string, mixed> weitere Angaben im ID-Token */
    private array $claims = ['amr' => ['pwd', 'mfa']];

    private string $subject = 'person-1';

    private ?string $nonce = null;

    private OpenSSLAsymmetricKey $key;

    protected function setUp(): void
    {
        foreach (self::ENV as $name => $value) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        parent::setUp();
        Mail::fake();
        $this->provider();
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::ENV) as $name) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }
        parent::tearDown();
    }

    public function test_first_sign_in_links_the_account_with_the_password_and_never_creates_one(): void
    {
        $user = $this->person();
        $this->get('/anmelden')->assertInertia(fn (AssertableInertia $page) => $page->where('school.label', 'Schulkonto (Microsoft)'));
        $this->signInAtSchool()->assertRedirect('/anmelden/extern/verknuepfen');
        $this->assertGuest();
        $this->get('/anmelden/extern/verknuepfen')->assertOk()->assertSee('name="password"', false);
        $this->post('/anmelden/extern/verknuepfen', ['login' => $user->email, 'password' => 'falsch'])->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->post('/anmelden/extern/verknuepfen', ['login' => $user->email, 'password' => 'geheim-geheim-geheim'])->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->assertSame(0, DB::table('identity_links')->count(), 'Passwort allein darf kein fremdes Schulkonto anhängen');
        $this->post('/anmelden/extern/verknuepfen', ['login' => $user->email, 'password' => 'geheim-geheim-geheim', 'code' => Totp::code('JBSWY3DPEHPK3PXP')])->assertRedirect('/ablage');
        Mail::assertQueued(LoginLinkChanged::class, 1);
        $this->assertAuthenticatedAs($user);
        $this->get('/ablage')->assertOk();
        $this->assertSame(1, User::query()->count());
        // weder Name noch Adresse des Schulkontos werden angefordert oder gespeichert
        $this->assertSame(1, DB::table('identity_links')->count());
        $this->post('/abmelden')->assertRedirectContains('login.microsoftonline.com');
        $this->assertGuest();
        $this->signInAtSchool()->assertRedirect('/ablage');
        $this->assertAuthenticatedAs($user);
    }

    public function test_without_proof_of_a_second_factor_the_own_code_is_needed(): void
    {
        $user = $this->linked($this->person());
        $this->claims = ['amr' => ['pwd']];
        $this->signInAtSchool()->assertRedirect('/anmelden/code');
        $this->assertGuest();
        $this->post('/anmelden/code', ['code' => Totp::code('JBSWY3DPEHPK3PXP')])->assertRedirect('/ablage');
        $this->assertAuthenticatedAs($user);
    }

    public function test_disabled_accounts_and_foreign_tenants_are_refused(): void
    {
        $user = $this->linked($this->person());
        $user->forceFill(['disabled_at' => now()])->save();
        $this->signInAtSchool()->assertRedirect('/anmelden');
        $this->assertGuest();
        $user->forceFill(['disabled_at' => null])->save();
        $this->claims['tid'] = '22222222-2222-4333-8444-555555555555';
        $this->signInAtSchool()->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertNotNull(session('eduksx_federation_error'));
    }

    public function test_link_and_unlink_from_the_own_account(): void
    {
        $user = $this->person();
        $location = $this->signedIn($user)->withHeaders(['X-Inertia' => 'true'])->post('/konto/schulkonto')->assertStatus(409)->headers->get('X-Inertia-Location');
        $this->flushHeaders();
        $this->comeBack((string) $location)->assertRedirect('/anmelden/extern/verknuepfen');
        $this->post('/anmelden/extern/verknuepfen', ['login' => $user->email, 'password' => 'geheim-geheim-geheim', 'code' => Totp::code('JBSWY3DPEHPK3PXP')]);
        $this->assertTrue(IdentityLinks::isLinked($user->id));
        $this->signedIn($user)->get('/konto')->assertInertia(fn (AssertableInertia $page) => $page->where('school.linked', true)->where('school.removable', true));
        $this->signedIn($user)->delete('/konto/schulkonto')->assertRedirect('/anmelden');
        $this->assertFalse(IdentityLinks::isLinked($user->id));
    }

    public function test_switching_needs_probe_and_two_emergency_accounts_which_stay_the_only_password_accounts(): void
    {
        $admin = $this->linked($this->person(Role::Admin));
        $staff = $this->person();
        $this->signedIn($admin)->put('/admin/anmeldung', ['mode' => 'federated'])->assertSessionHasErrors('mode');
        foreach (['notfall1@schule.example', 'notfall2@schule.example'] as $email) {
            $this->assertSame(0, Artisan::call('sign:notfallkonto', ['email' => $email]));
        }
        $this->assertSame(0, FederatedAccounts::readyEmergencyAccounts());
        User::query()->where('is_emergency', true)->get()->each(fn (User $u): bool => $u->forceFill(['password' => 'notfall-notfall-notfall', 'password_changed_at' => now(), 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save());
        $emergency = User::query()->where('email', 'notfall1@schule.example')->sole();
        $this->signedIn($admin)->put('/admin/anmeldung', ['mode' => 'federated'])->assertSessionHasErrors('mode');

        $this->flushSession();
        app('auth')->forgetGuards();
        $this->signInAtSchool()->assertRedirect('/ablage');
        DB::table('sessions')->insert(['id' => 'fremd', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $this->withSession(['eduksx.step_up_at' => now()->getTimestamp()])->put('/admin/anmeldung', ['mode' => 'federated'])->assertSessionHasNoErrors();
        $this->assertSame('federated', AuthMode::current());
        $this->assertSame(0, DB::table('sessions')->where('id', 'fremd')->count());

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->post('/anmelden', ['email' => $staff->email, 'password' => 'geheim-geheim-geheim'])->assertSessionHasErrors('email');
        $this->post('/anmelden', ['email' => $emergency->email, 'password' => 'notfall-notfall-notfall'])->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code', ['code' => Totp::code('JBSWY3DPEHPK3PXP')])->assertRedirect('/ablage');
        Mail::assertQueued(LoginNotice::class, fn (LoginNotice $mail): bool => $mail->hasTo($admin->email));
        $this->signedIn($admin)->delete('/admin/konten/'.$emergency->id)->assertSessionHasErrors('action');
        $this->post('/admin/konten/'.$emergency->id.'/zuruecksetzen')->assertSessionHasErrors('action');
    }

    public function test_resetting_access_also_removes_the_link(): void
    {
        $user = $this->linked($this->person());
        $this->signedIn($this->person(Role::Admin))->post('/admin/konten/'.$user->id.'/zuruecksetzen')->assertSessionHasNoErrors();
        $this->assertFalse(IdentityLinks::isLinked($user->id));
    }

    public function test_deleting_an_account_forgets_the_link(): void
    {
        $user = $this->linked($this->person());
        $user->forceFill(['disabled_at' => now()])->save();
        $this->signedIn($this->person(Role::Admin))->delete('/admin/konten/'.$user->id)->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('identity_links')->count());
    }

    private function linked(User $user): User
    {
        $this->signInAtSchool();
        $this->post('/anmelden/extern/verknuepfen', ['login' => $user->email, 'password' => 'geheim-geheim-geheim', 'code' => Totp::code('JBSWY3DPEHPK3PXP')])->assertRedirect('/ablage');
        $this->flushSession();
        app('auth')->forgetGuards();
        $user->refresh()->forceFill(['two_factor_last_step' => null])->save();

        return $user;
    }

    private function signInAtSchool(): TestResponse
    {
        return $this->comeBack((string) $this->get('/anmelden/extern/schule')->headers->get('Location'));
    }

    private function comeBack(string $location): TestResponse
    {
        $this->assertStringStartsWith('https://login.microsoftonline.com/'.self::TENANT.'/', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('openid', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->nonce = (string) $query['nonce'];

        return $this->get('/anmelden/extern/schule/rueck?'.http_build_query(['code' => 'test-code', 'state' => $query['state']]));
    }

    private function provider(): void
    {
        $base = 'https://login.microsoftonline.com/'.self::TENANT;
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]) ?: throw new \LogicException('Kein Schlüssel.');
        $rsa = openssl_pkey_get_details($this->key)['rsa'];
        Http::fake([
            $base.'/v2.0/.well-known/openid-configuration' => Http::response([
                'issuer' => $base.'/v2.0', 'authorization_endpoint' => $base.'/oauth2/v2.0/authorize', 'token_endpoint' => $base.'/oauth2/v2.0/token', 'jwks_uri' => $base.'/discovery/v2.0/keys',
                'end_session_endpoint' => $base.'/oauth2/v2.0/logout', 'id_token_signing_alg_values_supported' => ['RS256'],
            ]),
            $base.'/discovery/v2.0/keys' => Http::response(['keys' => [['kty' => 'RSA', 'kid' => 'test', 'use' => 'sig', 'alg' => 'RS256', 'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e'])]]]),
            $base.'/oauth2/v2.0/token' => function () use ($base) {
                $now = now()->getTimestamp();

                return Http::response(['token_type' => 'Bearer', 'expires_in' => 3600, 'access_token' => 'unbenutzt', 'id_token' => JWT::encode($this->claims + [
                    'iss' => $base.'/v2.0', 'aud' => self::CLIENT, 'sub' => $this->subject, 'tid' => self::TENANT, 'oid' => '33333333-2222-4333-8444-555555555555',
                    'iat' => $now, 'nbf' => $now, 'exp' => $now + 300, 'auth_time' => $now, 'nonce' => $this->nonce,
                ], $this->key, 'RS256', 'test')]);
            },
        ]);
    }
}
