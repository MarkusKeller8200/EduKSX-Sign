<?php

namespace App\Providers;

use App\Accounts\RestoredAccounts;
use App\Auth\FederatedAccounts;
use App\Auth\TwoFactor;
use App\Data\Catalog;
use App\Data\SignPurposes;
use App\Documents\ClamAvScanner;
use App\Documents\NoVirusScanner;
use App\Documents\VirusScanner;
use App\Enums\Role;
use App\Mail\LoginNotice;
use App\Models\User;
use App\Seals\ConnectorsSeal;
use App\Signature\ConnectorsSignatureService;
use App\Signature\SignatureService;
use App\Support\Erasures;
use App\Support\LocalTime;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Backup\BackupRestore;
use EduKSX\Core\Federation\Events\BreakGlassLogin;
use EduKSX\Core\Federation\Events\FederationGraceEnding;
use EduKSX\Core\Federation\Events\IdentityLinkChanged;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Http\SearchIndex;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Schriften für TCPDF aus dem Repository; gelesen werden darf nur aus Arbeitsordnern und von dort
        if (! defined('K_PATH_FONTS')) {
            define('K_PATH_FONTS', resource_path('fonts/pdf').DIRECTORY_SEPARATOR);
        }
        if (! defined('K_ALLOWED_PATHS')) {
            define('K_ALLOWED_PATHS', [resource_path('fonts/pdf'), sys_get_temp_dir()]);
        }

        // TCPDF lädt beim Start seine Hauptschrift; die eingebauten (helvetica) sind für PDF/A nicht erlaubt und fehlen
        if (! defined('K_TCPDF_EXTERNAL_CONFIG')) {
            define('K_TCPDF_EXTERNAL_CONFIG', true);
            define('PDF_FONT_NAME_MAIN', 'dejavusans');
        }

        $this->app->singleton(VirusScanner::class, fn (): VirusScanner => match ((string) config('sign.virus_scan.driver')) {
            'clamav' => new ClamAvScanner((string) config('sign.virus_scan.host'), (int) config('sign.virus_scan.port'), (int) config('sign.virus_scan.timeout')),
            'none' => new NoVirusScanner,
            default => throw new InvalidArgumentException('SIGN_VIRUS_SCAN: clamav oder none.'),
        });
        $this->app->bind(SignatureService::class, fn (): SignatureService => new ConnectorsSignatureService(
            (string) config('sign.signature.connector_url'), (string) config('sign.signature.connector_api_key'),
            (bool) config('sign.signature.dry_run'), (int) config('sign.signature.timeout_seconds'),
        ));
        $this->app->bind(ConnectorsSeal::class, fn (): ConnectorsSeal => new ConnectorsSeal(
            (string) config('sign.signature.connector_url'), (string) config('sign.signature.connector_api_key'), (string) config('sign.seal.id'),
            (bool) config('sign.signature.dry_run'), (int) config('sign.signature.timeout_seconds'),
        ));

        // Datenkatalog vor den Migrationen: StrictSchema::comment liest die Beschreibungen
        Catalog::register();
        SignPurposes::register();
    }

    public function boot(): void
    {
        // Hinter einem Reverse Proxy: HTTPS und Client-IP aus den Kopfzeilen, aber nur von vertrauten Adressen
        TrustProxies::at((array) config('sign.trusted_proxies'));
        Abilities::registerGates(fn (mixed $user): array => $user instanceof User ? $user->roleNames() : []);

        // Persönliche Dokumente: nie in Suchmaschinen, auch nicht in der Produktion
        SearchIndex::when(fn (): bool => false);

        StepUp::verifyUsing(fn (mixed $user, string $code): bool => $user instanceof User && app(TwoFactor::class)->check($user, $code));
        StepUp::ownFactorUsing(fn (mixed $user): bool => $user instanceof User && $user->hasTotp());

        Erasures::register();
        Federation::accountsUsing(app(FederatedAccounts::class));
        Event::listen(IdentityLinkChanged::class, fn (IdentityLinkChanged $event) => FederatedAccounts::tell(User::query()->find($event->accountId)));
        BackupRestore::after('sign-accounts', RestoredAccounts::apply(...));
        Event::listen(BreakGlassLogin::class, fn () => self::tellAdmins('Anmeldung mit einem Notfallkonto', ['Eben hat sich jemand mit einem Notfallkonto angemeldet. War das nicht abgesprochen, handeln Sie sofort: Konto auf dem Server zurücksetzen und das Sicherheitsprotokoll prüfen.']));
        Event::listen(FederationGraceEnding::class, fn (FederationGraceEnding $event) => self::tellAdmins('Frist zum Verknüpfen läuft bald ab', ['Am '.$event->endsAt->setTimezone(LocalTime::ZONE)->format('d.m.Y').' endet die Frist. '.count($event->accountIds).' Konten sind noch nicht mit dem Schulkonto verknüpft.']));

        RateLimiter::for('sign-login', fn (Request $request): Limit => Limit::perMinute(20)->by('login:'.$request->ip()));
        RateLimiter::for('sign-api', fn (Request $request): Limit => Limit::perMinute(600)->by('api:'.($request->user()->id ?? $request->ip())));
        RateLimiter::for('sign-code', fn (Request $request): Limit => Limit::perMinute(10)->by('code:'.($request->user()->id ?? $request->ip())));
        RateLimiter::for('sign-modules', fn (Request $request): Limit => Limit::perMinute(300)->by('modules:'.$request->ip()));
    }

    /** @param  list<string>  $lines */
    private static function tellAdmins(string $title, array $lines): void
    {
        foreach (User::query()->where('role', Role::Admin->value)->where('is_emergency', false)->whereNull('disabled_at')->pluck('email') as $email) {
            Mail::to($email)->queue(new LoginNotice($title, $lines));
        }
    }
}
