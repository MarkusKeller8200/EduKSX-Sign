<?php

namespace App\Console\Commands;

use App\Accounts\AccountService;
use App\Auth\FederatedAccounts;
use App\Enums\Role;
use App\Models\User;
use App\Support\Refused;
use EduKSX\Core\OrganizationContext;
use Illuminate\Console\Command;

/** Notfallkonten für den Ausfall des Schulkontos (KONZEPT-ANMELDUNG §2): nur auf dem Server, nie in der Oberfläche. */
class EmergencyAccount extends Command
{
    protected $signature = 'sign:notfallkonto {email : Anmeldename des Notfallkontos} {--name=Notfallkonto : Anzeigename ohne Personenbezug} {--zuruecksetzen : Bestehendes Notfallkonto mit neuem Startpasswort}';

    protected $description = 'Notfallkonto mit Administrationsrechten anlegen oder zurücksetzen; zeigt das Startpasswort einmal an';

    public function handle(AccountService $accounts): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Bitte eine E-Mail-Adresse angeben.');

            return self::INVALID;
        }
        $organization = (string) config('sign.organization_id');
        OrganizationContext::set($organization);
        if ($this->option('zuruecksetzen')) {
            $user = User::query()->where('email', $email)->where('is_emergency', true)->first();
            if ($user === null) {
                $this->error('Zu dieser Adresse gibt es kein Notfallkonto.');

                return self::FAILURE;
            }
            $password = $accounts->resetAccess($user);
        } else {
            try {
                ['password' => $password] = $accounts->create($organization, (string) $this->option('name'), $email, Role::Admin, emergency: true);
            } catch (Refused $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }
        $this->info("Startpasswort: {$password}");
        $this->line('Jetzt einmal anmelden, ein eigenes Passwort wählen und den zweiten Faktor einrichten. Zugangsdaten danach getrennt und verschlossen aufbewahren.');
        $this->line('Bereit: '.FederatedAccounts::readyEmergencyAccounts().' von '.FederatedAccounts::EMERGENCY_ACCOUNTS.' Notfallkonten.');

        return self::SUCCESS;
    }
}
