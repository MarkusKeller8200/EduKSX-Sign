<?php

namespace App\Accounts;

use App\Documents\FileVault;
use App\Documents\WorkFiles;
use App\Http\Present;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\SavedSignature;
use App\Models\SignatureProcess;
use App\Models\SignatureRequest;
use App\Models\SyncEvent;
use App\Models\SyncSetting;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use ZipArchive;

/** Alle Daten einer Person als ZIP: «daten.json» und die Dateien in ihrer Ordnerstruktur (Auskunft, Austritt). */
final class PersonExport
{
    public function __construct(private readonly FileVault $vault) {}

    /** Schreibt das Archiv nach $target; die Dateien liegen nur kurz entschlüsselt im Arbeitsordner. */
    public function write(User $user, string $target, WorkFiles $work): void
    {
        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Archiv nicht anlegbar.');
        }
        $zip->addFromString('daten.json', (string) json_encode($this->data($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $folders = Folder::query()->where('user_id', $user->id)->get()->keyBy('id');
        foreach (Document::query()->where('user_id', $user->id)->orderBy('id')->get() as $index => $document) {
            $path = $document->name;
            for ($id = $document->folder_id; $id !== null && $folders->has($id); $id = $folders[$id]->parent_id) {
                $path = $folders[$id]->name.'/'.$path;
            }
            $file = $work->path('export-'.$index);
            $this->vault->copyTo($document->currentVersion()->storage_key, $file);
            $zip->addFile($file, 'Ablage/'.$path);
        }
        if (! $zip->close()) {
            throw new RuntimeException('Archiv nicht schreibbar.');
        }
    }

    /** @return array<string, mixed> */
    public function data(User $user): array
    {
        return [
            'exported_at' => LocalTime::iso(now()),
            'account' => ['name' => $user->name, 'email' => $user->email, 'mobile_number' => $user->mobile_number, 'role' => $user->role->value, 'created_at' => LocalTime::iso($user->created_at)],
            'folders' => Folder::query()->where('user_id', $user->id)->get()->map(Present::folder(...))->all(),
            'documents' => Document::query()->where('user_id', $user->id)->with('annotations')->get()->map(fn (Document $d): array => Present::document($d) + [
                'annotations' => $d->annotations->map(Present::annotation(...))->all(),
                'versions' => $d->versions()->orderBy('version_number')->get()->map(fn (DocumentVersion $v): array => ['version_number' => $v->version_number, 'sha256' => $v->sha256, 'origin' => $v->origin->value, 'created_at' => LocalTime::iso($v->created_at)])->all(),
            ])->all(),
            'signature_processes' => SignatureProcess::query()->where('initiator_id', $user->id)->with(['participants', 'fields', 'events', 'initiator'])->get()->map(fn (SignatureProcess $p): array => Present::process($p, true))->all(),
            'signature_requests' => SignatureRequest::query()->where('user_id', $user->id)->with(['process.initiator', 'participant'])->get()->map(fn (SignatureRequest $r): array => Present::request($r))->all(),
            // nur für die Person selbst, nie bei der Einsicht durch die Administration
            'saved_signature' => Auth::id() === $user->id ? SavedSignature::query()->where('user_id', $user->id)->first()?->content : null,
            'sync' => Present::sync(SyncSetting::query()->where('user_id', $user->id)->first()),
            'sync_events' => SyncEvent::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (SyncEvent $e): array => ['occurred_at' => LocalTime::iso($e->occurred_at), 'text' => $e->text])->all(),
        ];
    }
}
