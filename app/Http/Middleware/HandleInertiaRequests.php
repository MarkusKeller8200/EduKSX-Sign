<?php

namespace App\Http\Middleware;

use App\Enums\RequestStatus;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Support\AppVersion;
use Closure;
use EduKSX\Core\Access\Abilities;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** Seiten mit Anmeldung nie zwischenspeichern: «Zurück» nach dem Abmelden zeigt keine Dokumente mehr. */
    public function handle(Request $request, Closure $next): Response
    {
        $signedIn = $request->user() !== null;
        $response = parent::handle($request, $next);
        if ($signedIn && ($response->headers->has('X-Inertia') || str_starts_with((string) $response->headers->get('Content-Type'), 'text/html'))) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => $user instanceof User ? [
                'user' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->label()],
                'can' => array_fill_keys(Abilities::forRoles($user->roleNames()), true),
            ] : null,
            // Zahl der offenen Anfragen im Menü
            'openRequests' => fn (): int => $user instanceof User
                ? SignatureRequest::query()->where('user_id', $user->id)->where('status', RequestStatus::Open->value)->count() : 0,
            'flash' => ['status' => $request->hasSession() ? $request->session()->get('status') : null],
            // Hinweis auf Testdienste: Unterschriften ohne Rechtswirkung müssen überall erkennbar sein
            'testServices' => $user instanceof User ? array_keys(array_filter([
                'signature' => config('sign.signature.driver') === 'fake',
                'seal' => config('sign.seal.driver') === 'fake',
                'sync' => config('sign.sync.driver') === 'fake',
            ])) : [],
            'footer' => fn (): array => AppVersion::footer(),
        ];
    }
}
