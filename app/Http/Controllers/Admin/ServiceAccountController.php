<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\PageController;
use App\Support\LocalTime;
use Closure;
use EduKSX\Core\Service\ServiceAccount;
use EduKSX\Core\Service\ServiceAccountDenied;
use EduKSX\Core\Service\ServiceAccounts;
use EduKSX\Core\Service\ServiceAccountToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Module: Zugänge für andere Module (Dienst-Tokens). Der Name ist der Modulschlüssel, z. B. «time». */
final class ServiceAccountController
{
    public function __construct(private readonly ServiceAccounts $accounts) {}

    public function index(Request $request): Response
    {
        $list = $this->accounts->visibleFor(PageController::user($request))->with('tokens')->orderBy('name')->get();

        return Inertia::render('admin/modules', [
            'accounts' => $list->map(fn (ServiceAccount $a): array => [
                'id' => $a->id, 'name' => $a->name, 'purpose' => $a->purpose, 'is_active' => $a->isActive(), 'scopes' => $a->scopes,
                'tokens' => $a->tokens->whereNull('revoked_at')->map(fn (ServiceAccountToken $t): array => ['id' => $t->id, 'name' => $t->name, 'prefix' => $t->prefix, 'expires_at' => LocalTime::iso($t->expires_at), 'last_used_at' => LocalTime::iso($t->last_used_at)])->values(),
            ]),
            'scopes' => ServiceAccounts::scopes(), 'plainToken' => $request->session()->get('plain_token'), 'sealsAllowed' => (bool) config('sign.seal.modules_allowed'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/'], 'purpose' => ['required', 'string', 'max:300'], 'scopes' => ['required', 'array', 'min:1'], 'scopes.*' => [Rule::in(array_keys(ServiceAccounts::scopes()))]], ['name.regex' => 'Der Name ist der Modulschlüssel: Kleinbuchstaben, Ziffern und Bindestrich, z. B. «time».']);
        // Der Name bestimmt, welche Prozesse das Modul sieht: jeden Namen nur einmal vergeben, auch nicht nach einer Sperre
        if (ServiceAccount::query()->get(['name'])->contains(fn (ServiceAccount $a): bool => Str::slug($a->name) === $data['name'])) {
            throw ValidationException::withMessages(['name' => 'Diesen Namen gibt es schon.']);
        }

        return $this->attempt(function () use ($request, $data): RedirectResponse {
            $user = PageController::user($request);
            $this->accounts->create($user, $data['name'], $data['purpose'], array_values($data['scopes']), $user->organization_id);

            return back()->with('status', 'Der Zugang ist angelegt. Jetzt ein Token ausstellen.');
        });
    }

    public function token(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', 'between:1,'.ServiceAccounts::MAX_DAYS]]);

        return $this->attempt(fn (): RedirectResponse => back()->with('plain_token', $this->accounts->createToken(PageController::user($request), $this->account($request, $id), 'Token vom '.now()->format('d.m.Y'), (int) $data['days'])['plain']));
    }

    public function revoke(Request $request, string $id, string $token): RedirectResponse
    {
        return $this->attempt(function () use ($request, $id, $token): RedirectResponse {
            $this->accounts->revokeToken(PageController::user($request), $this->account($request, $id)->tokens()->findOrFail($token));

            return back()->with('status', 'Das Token ist widerrufen.');
        });
    }

    public function status(Request $request, string $id): RedirectResponse
    {
        return $this->attempt(function () use ($request, $id): RedirectResponse {
            $this->accounts->setStatus(PageController::user($request), $this->account($request, $id), $request->boolean('active'));

            return back()->with('status', 'Gespeichert.');
        });
    }

    private function account(Request $request, string $id): ServiceAccount
    {
        return $this->accounts->visibleFor(PageController::user($request))->findOrFail($id);
    }

    /** @param  Closure(): RedirectResponse  $action */
    private function attempt(Closure $action): RedirectResponse
    {
        try {
            return $action();
        } catch (ServiceAccountDenied $e) {
            throw ValidationException::withMessages(['action' => $e->getMessage()]);
        }
    }
}
