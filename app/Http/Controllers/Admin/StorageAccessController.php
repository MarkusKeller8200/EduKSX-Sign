<?php

namespace App\Http\Controllers\Admin;

use App\Accounts\PersonExport;
use App\Documents\DocumentService;
use App\Documents\FileVault;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\PageController;
use App\Http\Present;
use App\Models\Document;
use App\Models\Folder;
use App\Models\StorageAccessGrant;
use App\Models\User;
use App\Support\LocalTime;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Zugriff auf die Ablage einer anderen Person (SGN-NF-03, SGN-P-06), z. B. nach einem Austritt: nur mit Begründung,
 * befristet und nur lesend. Jede geöffnete Datei steht im Sicherheitsprotokoll; die Person sieht den Zugriff im Konto.
 */
final class StorageAccessController
{
    public function index(Request $request): Response
    {
        $user = PageController::user($request);

        return Inertia::render('admin/storage-access', [
            'people' => User::query()->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name', 'email', 'disabled_at'])->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'is_active' => $u->isActive()]),
            'grants' => StorageAccessGrant::query()->with('owner')->orderByDesc('created_at')->limit(100)->get()->map(fn (StorageAccessGrant $g): array => [
                'id' => $g->id, 'owner_name' => $g->owner->name, 'grantee_name' => $g->grantee_name, 'reason' => $g->reason, 'created_at' => LocalTime::iso($g->created_at), 'ends_at' => LocalTime::iso($g->ended_at ?? $g->expires_at),
                'is_open' => $g->grantee_id === $user->id && self::isOpen($g),
            ]),
            'hours' => (int) config('sign.access.grant_hours'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = PageController::user($request);
        $data = $request->validate(['owner_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'min:10', 'max:500']]);
        $owner = User::query()->whereKey($data['owner_id'])->first();
        if ($owner === null || $owner->id === $user->id) {
            throw ValidationException::withMessages(['owner_id' => 'Bitte eine andere Person wählen.']);
        }
        $grant = new StorageAccessGrant([
            'organization_id' => $user->organization_id, 'owner_id' => $owner->id, 'grantee_id' => $user->id, 'grantee_name' => $user->name,
            'reason' => $data['reason'], 'expires_at' => now()->addHours((int) config('sign.access.grant_hours')),
        ]);
        $grant->save();
        $this->log('storage.access_opened', $grant, [], $data['reason']);

        return redirect('/admin/ablage-zugriff/'.$grant->id);
    }

    public function show(Request $request, string $id): Response
    {
        $grant = $this->open($request, $id);
        $this->log('storage.listed', $grant);

        return Inertia::render('admin/foreign-storage', [
            'grant' => ['id' => $grant->id, 'owner_name' => $grant->owner->name, 'reason' => $grant->reason, 'expires_at' => LocalTime::iso($grant->expires_at)],
            'folders' => Folder::query()->where('user_id', $grant->owner_id)->orderBy('name')->get()->map(Present::folder(...)),
            'documents' => Document::query()->where('user_id', $grant->owner_id)->orderBy('name')->get()->map(Present::document(...)),
        ]);
    }

    public function content(Request $request, string $id, string $document, DocumentService $documents, FileVault $vault): SymfonyResponse
    {
        $grant = $this->open($request, $id);
        $entry = Document::query()->where('user_id', $grant->owner_id)->findOrFail($document);
        $this->log('storage.file_opened', $grant, ['document' => $entry->id]);

        return DocumentController::deliver($documents, $vault, $entry, $entry->currentVersion(), false, false);
    }

    public function export(Request $request, string $id, PersonExport $export): SymfonyResponse
    {
        $grant = $this->open($request, $id);
        $this->log('storage.exported', $grant);

        return AccountController::exportResponse($grant->owner, $export);
    }

    public function end(Request $request, string $id): RedirectResponse
    {
        $grant = $this->open($request, $id);
        $grant->ended_at = now()->toImmutable();
        $grant->save();
        $this->log('storage.access_ended', $grant);

        return redirect('/admin/ablage-zugriff')->with('status', 'Der Zugriff ist beendet.');
    }

    private function open(Request $request, string $id): StorageAccessGrant
    {
        $grant = StorageAccessGrant::query()->with('owner')->where('grantee_id', PageController::user($request)->id)->findOrFail($id);
        abort_unless(self::isOpen($grant), 403);

        return $grant;
    }

    private static function isOpen(StorageAccessGrant $grant): bool
    {
        return $grant->ended_at === null && $grant->expires_at->isFuture();
    }

    /** @param  array<string, mixed>  $details */
    private function log(string $action, StorageAccessGrant $grant, array $details = [], ?string $reason = null): void
    {
        SecurityLog::record($action, $grant->organization_id, ['grant' => $grant->id, 'owner' => $grant->owner_id] + $details, $reason, new Actor('user', $grant->grantee_id));
    }
}
