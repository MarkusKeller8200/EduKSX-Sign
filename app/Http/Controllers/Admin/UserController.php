<?php

namespace App\Http\Controllers\Admin;

use App\Accounts\AccountService;
use App\Accounts\DepartedAccounts;
use App\Enums\Role;
use App\Http\Controllers\PageController;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Refused;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Konten. */
final class UserController
{
    public function __construct(private readonly AccountService $accounts) {}

    public function index(Request $request): Response
    {
        return Inertia::render('admin/users', [
            'users' => User::query()->orderBy('name')->get()->map(fn (User $u): array => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role->value, 'role_label' => $u->role->label(), 'is_active' => $u->isActive(), 'is_emergency' => $u->is_emergency, 'has_second_factor' => $u->hasTotp(), 'created_at' => LocalTime::iso($u->created_at), 'deletion_at' => LocalTime::iso(DepartedAccounts::dueAt($u)),
            ]),
            'roles' => Role::options(),
            // Startpasswort genau einmal, direkt nach dem Anlegen oder Zurücksetzen
            'startAccess' => $request->session()->get('start_access'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:254'], 'role' => ['required', Rule::in(Role::values())]]);

        return $this->attempt(function () use ($request, $data): RedirectResponse {
            ['user' => $user, 'password' => $password] = $this->accounts->create(PageController::user($request)->organization_id, $data['name'], $data['email'], Role::from($data['role']));

            return back()->with('start_access', ['email' => $user->email, 'password' => $password]);
        }, 'email');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'role' => ['required', Rule::in(Role::values())]]);

        return $this->attempt(function () use ($id, $data): RedirectResponse {
            $this->accounts->update(self::account($id), $data['name'], Role::from($data['role']));

            return back()->with('status', 'Gespeichert.');
        }, 'role');
    }

    public function status(Request $request, string $id): RedirectResponse
    {
        $active = $request->boolean('active');

        return $this->attempt(function () use ($id, $active): RedirectResponse {
            $this->accounts->setActive(self::account($id), $active);

            return back()->with('status', $active ? 'Das Konto ist wieder aktiv.' : 'Das Konto ist gesperrt.');
        });
    }

    public function reset(string $id): RedirectResponse
    {
        return $this->attempt(function () use ($id): RedirectResponse {
            $user = self::account($id);

            return back()->with('start_access', ['email' => $user->email, 'password' => $this->accounts->resetAccess($user)]);
        });
    }

    public function destroy(string $id): RedirectResponse
    {
        return $this->attempt(function () use ($id): RedirectResponse {
            $this->accounts->delete(self::account($id));

            return back()->with('status', 'Das Konto und seine Ablage sind gelöscht.');
        });
    }

    private static function account(string $id): User
    {
        $user = User::query()->findOrFail($id);
        if ($user->is_emergency) {
            throw new Refused('emergency_account', 'Notfallkonten lassen sich nur auf dem Server ändern.');
        }

        return $user;
    }

    /** @param  Closure(): RedirectResponse  $action */
    private function attempt(Closure $action, string $field = 'action'): RedirectResponse
    {
        try {
            return $action();
        } catch (Refused $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
