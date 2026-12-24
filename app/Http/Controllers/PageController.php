<?php

namespace App\Http\Controllers;

use App\Documents\DocumentService;
use App\Documents\VirusScanner;
use App\Enums;
use App\Http\Controllers\Api\PreferenceController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Present;
use App\Models\Document;
use App\Models\Folder;
use App\Models\SignatureProcess;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Support\Drivers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Seiten der angemeldeten Person. Änderungen laufen über die API (routes/api.php), damit es jede Regel nur einmal gibt. */
final class PageController
{
    public function storage(Request $request, DocumentService $documents, VirusScanner $scanner): Response|RedirectResponse
    {
        $user = self::user($request);
        $data = $request->validate(['ordner' => ['nullable', 'uuid'], 'suche' => ['nullable', 'string', 'max:100']]);
        $folderId = $data['ordner'] ?? null;
        $search = trim((string) ($data['suche'] ?? ''));
        if ($folderId !== null && ! Folder::query()->where('user_id', $user->id)->whereKey($folderId)->exists()) {
            return redirect('/ablage');
        }
        $query = Document::query()->where('user_id', $user->id)->orderBy('name');
        $search !== '' ? $query->whereRaw("lower(name) like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%']) : $query->where('folder_id', $folderId);

        return Inertia::render('storage/index', [
            'folders' => Folder::query()->where('user_id', $user->id)->orderBy('name')->get()->map(Present::folder(...)),
            'documents' => $query->limit(1000)->get()->map(Present::document(...)),
            'folderId' => $folderId, 'search' => $search,
            'usage' => ['used' => $documents->usedBytes($user), 'quota' => (int) config('sign.files.quota_bytes'), 'maxUpload' => (int) config('sign.files.max_bytes')],
            'virusScan' => $scanner->active(), 'signatureAvailable' => Drivers::signature() !== 'off', 'sealAvailable' => Drivers::seal() !== 'off',
        ]);
    }

    public function document(Request $request, string $id): Response
    {
        $user = self::user($request);
        $document = Document::query()->where('user_id', $user->id)->findOrFail($id);
        $process = SignatureProcess::query()->where('initiator_id', $user->id)->where(fn ($q) => $q->where('document_id', $id)->orWhere('result_document_id', $id))->orderByDesc('created_at')->first();

        return Inertia::render('storage/document', [
            'document' => Present::document($document), 'pageCount' => $document->currentVersion()->page_count,
            'annotations' => $document->annotations->map(Present::annotation(...))->values(),
            'folderName' => $document->folder?->name, 'process' => $process !== null ? ['id' => $process->id, 'number' => $process->number, 'status' => $process->status->value, 'status_label' => $process->status->label()] : null,
            'signatureAvailable' => Drivers::signature() !== 'off', 'sealAvailable' => Drivers::seal() !== 'off',
        ]);
    }

    public function processes(Request $request): Response
    {
        $list = SignatureProcess::query()->where('initiator_id', self::user($request)->id)->with(['participants', 'initiator'])->orderByDesc('created_at')->limit(500)->get();

        return Inertia::render('processes/index', ['processes' => $list->map(fn (SignatureProcess $p): array => Present::process($p))]);
    }

    public function process(Request $request, string $id): Response|RedirectResponse
    {
        $process = self::ownProcess($request, $id);

        return $process->status === Enums\ProcessStatus::Draft ? redirect("/prozesse/{$id}/bearbeiten") : Inertia::render('processes/show', ['process' => Present::process($process, true)]);
    }

    public function wizard(Request $request, string $id): Response|RedirectResponse
    {
        $process = self::ownProcess($request, $id);
        $user = self::user($request);

        return $process->status !== Enums\ProcessStatus::Draft ? redirect("/prozesse/{$id}") : Inertia::render('processes/wizard', [
            'process' => Present::process($process, true), 'me' => ['user_id' => $user->id, 'display_name' => $user->name, 'email' => $user->email],
            'levels' => Drivers::signatureLevels(), 'signatureAvailable' => Drivers::signature() !== 'off', 'externalSigners' => (bool) config('sign.signature.external_signers'),
            'options' => ['levels' => Enums\SignatureLevel::options(), 'jurisdictions' => Enums\Jurisdiction::options(), 'orders' => Enums\SigningOrder::options(), 'roles' => Enums\ParticipantRole::options()],
            'canSeal' => $user->can('seals.write') && Drivers::seal() !== 'off',
        ]);
    }

    public function inbox(Request $request): Response
    {
        $list = SignatureRequest::query()->where('user_id', self::user($request)->id)->with(['process.initiator', 'participant'])->orderByDesc('received_at')->limit(300)->get();

        return Inertia::render('inbox/index', ['requests' => $list->map(fn (SignatureRequest $r): array => Present::request($r))]);
    }

    public function request(Request $request, string $id): Response
    {
        $entry = SignatureRequest::query()->where('user_id', self::user($request)->id)->with(['process.initiator', 'process.participants', 'process.fields', 'participant'])->findOrFail($id);

        return Inertia::render('inbox/show', ['request' => Present::request($entry, true), 'account' => self::user($request)->email]);
    }

    public function verification(): Response
    {
        return Inertia::render('verification');
    }

    public function sync(Request $request): Response
    {
        $user = self::user($request);
        $conflicts = Document::query()->where('user_id', $user->id)->where('sync_status', Enums\SyncStatus::Conflict->value)->orderBy('name')->get();

        return Inertia::render('sync', [
            'sync' => SyncController::state($user), 'conflicts' => $conflicts->map(Present::document(...)),
            'options' => ['directions' => Enums\SyncDirection::options(), 'rules' => Enums\ConflictRule::options()],
        ]);
    }

    public static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private static function ownProcess(Request $request, string $id): SignatureProcess
    {
        return SignatureProcess::query()->where('initiator_id', self::user($request)->id)->with(['participants', 'fields', 'events', 'initiator'])->findOrFail($id);
    }

    /** @return array{preferences: array<string, string>, levels: array<string, string>, jurisdictions: array<string, string>} */
    public static function preferences(User $user): array
    {
        return ['preferences' => PreferenceController::values($user), 'levels' => Enums\SignatureLevel::options(), 'jurisdictions' => Enums\Jurisdiction::options()];
    }
}
