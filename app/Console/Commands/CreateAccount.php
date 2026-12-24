<?php

namespace App\Console\Commands;

use App\Accounts\AccountService;
use App\Enums\Role;
use App\Support\Refused;
use EduKSX\Core\OrganizationContext;
use Illuminate\Console\Command;

/** Erstes Konto nach der Installation; weitere legt die Administration in der Oberfläche an. */
class CreateAccount extends Command
{
    protected $signature = 'sign:konto-anlegen {email} {name} {--rolle=staff : staff, seal_officer oder admin}';

    protected $description = 'Konto anlegen; zeigt das Startpasswort einmal an';

    public function handle(AccountService $accounts): int
    {
        $role = Role::tryFrom((string) $this->option('rolle'));
        $email = (string) $this->argument('email');
        if ($role === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Rolle (staff, seal_officer, admin) und E-Mail-Adresse prüfen.');

            return self::INVALID;
        }
        OrganizationContext::set((string) config('sign.organization_id'));
        try {
            ['user' => $user, 'password' => $password] = $accounts->create((string) config('sign.organization_id'), (string) $this->argument('name'), $email, $role);
        } catch (Refused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Konto {$user->email} ({$role->label()}) angelegt.");
        $this->line("Startpasswort: {$password}");
        $this->line('Bei der ersten Anmeldung: eigenes Passwort wählen und die Authenticator-App einrichten.');

        return self::SUCCESS;
    }
}
