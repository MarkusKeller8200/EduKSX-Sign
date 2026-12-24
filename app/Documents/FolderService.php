<?php

namespace App\Documents;

use App\Enums\DocumentStatus;
use App\Enums\SystemFolder;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;

/** Ordnerbaum der persönlichen Ablage (SGN-F-01). */
final class FolderService
{
    private const MAX_DEPTH = 10;

    /** Ordner einer neuen Person (Konzept Abschnitt 6). */
    public const DEFAULTS = ['Formulare', 'Verträge'];

    public function __construct(private readonly DocumentService $documents) {}

    public function ensureDefaults(User $owner): void
    {
        DB::transaction(function () use ($owner): void {
            User::query()->lockForUpdate()->findOrFail($owner->id);
            $this->received($owner);
            foreach (self::DEFAULTS as $name) {
                if (! $this->taken($owner, null, $name)) {
                    $this->make($owner, null, $name);
                }
            }
        });
    }

    /** Ordner «Unterzeichnet erhalten» (SG6); fehlt er, entsteht er neu. */
    public function received(User $owner): Folder
    {
        $folder = Folder::query()->where('user_id', $owner->id)->where('system_folder', SystemFolder::ReceivedSignatures->value)->first();
        if ($folder !== null) {
            return $folder;
        }
        $name = SystemFolder::ReceivedSignatures->label();
        for ($number = 2; $this->taken($owner, null, $name); $number++) {
            $name = FileName::numbered(SystemFolder::ReceivedSignatures->label(), $number);
        }

        return $this->make($owner, null, $name, SystemFolder::ReceivedSignatures);
    }

    public function create(User $owner, ?string $parentId, string $name): Folder
    {
        $name = FileName::clean($name);

        return DB::transaction(function () use ($owner, $parentId, $name): Folder {
            User::query()->lockForUpdate()->findOrFail($owner->id);
            $this->assertParent($owner, $parentId);
            if ($this->taken($owner, $parentId, $name)) {
                throw self::nameTaken();
            }

            return $this->make($owner, $parentId, $name);
        });
    }

    public function update(Folder $folder, ?string $name, ?string $parentId, bool $move): Folder
    {
        return DB::transaction(function () use ($folder, $name, $parentId, $move): Folder {
            $owner = User::query()->lockForUpdate()->findOrFail($folder->user_id);
            $newName = $name === null ? $folder->name : FileName::clean($name);
            $target = $move ? $parentId : $folder->parent_id;
            if ($folder->system_folder !== null && ($newName !== $folder->name || $target !== $folder->parent_id)) {
                throw new Refused('system_folder', 'Diesen Ordner braucht EduKSX-Sign; er lässt sich nicht umbenennen oder verschieben.');
            }
            if ($target !== null && in_array($target, $this->subtree($folder), true)) {
                throw new Refused('folder_cycle', 'Ein Ordner lässt sich nicht in sich selbst verschieben.', 422);
            }
            $this->assertParent($owner, $target);
            if ($this->taken($owner, $target, $newName, $folder->id)) {
                throw self::nameTaken();
            }
            $folder->fill(['name' => $newName, 'parent_id' => $target]);
            if ($folder->isDirty()) {
                $folder->save();
            }

            return $folder;
        });
    }

    /** Ordner mit allem Inhalt löschen; nichts wird gelöscht, wenn darin ein Dokument in Signatur ist. */
    public function delete(Folder $folder): void
    {
        if ($folder->system_folder !== null) {
            throw new Refused('system_folder', 'Diesen Ordner braucht EduKSX-Sign; er lässt sich nicht löschen.');
        }
        DB::transaction(function () use ($folder): void {
            $ids = $this->subtree($folder);
            if (Document::query()->whereIn('folder_id', $ids)->where('status', DocumentStatus::InSigning->value)->exists()) {
                throw new Refused('document_in_signing', 'Im Ordner ist ein Dokument in Signatur. Bitte zuerst den Prozess zurückziehen.');
            }
            foreach (Document::query()->whereIn('folder_id', $ids)->get() as $document) {
                $this->documents->delete($document);
            }
            // von unten nach oben, damit nie ein Ordner ohne übergeordneten Ordner bleibt
            foreach (array_reverse($ids) as $id) {
                Folder::query()->findOrFail($id)->delete();
            }
        });
    }

    /** @return array{folders: int, documents: int} was beim Löschen verloren geht (für die Rückfrage) */
    public function contents(Folder $folder): array
    {
        $ids = $this->subtree($folder);

        return ['folders' => count($ids) - 1, 'documents' => Document::query()->whereIn('folder_id', $ids)->count()];
    }

    /** @return list<string> der Ordner und alle darunter, von oben nach unten */
    public function subtree(Folder $folder): array
    {
        $children = Folder::query()->where('user_id', $folder->user_id)->get(['id', 'parent_id'])->groupBy('parent_id');
        $ids = [$folder->id];
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($children->get($ids[$i], collect()) as $child) {
                $ids[] = $child->id;
            }
        }

        return $ids;
    }

    private function make(User $owner, ?string $parentId, string $name, ?SystemFolder $system = null): Folder
    {
        $folder = new Folder(['organization_id' => $owner->organization_id, 'user_id' => $owner->id, 'parent_id' => $parentId, 'name' => $name, 'system_folder' => $system]);
        $folder->save();

        return $folder;
    }

    private function taken(User $owner, ?string $parentId, string $name, ?string $except = null): bool
    {
        return Folder::query()->where('user_id', $owner->id)->where('parent_id', $parentId)->where('name', $name)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists();
    }

    private function assertParent(User $owner, ?string $parentId): void
    {
        for ($depth = 1; $parentId !== null; $depth++) {
            $parent = Folder::query()->where('user_id', $owner->id)->find($parentId);
            if ($parent === null) {
                throw new Refused('folder_not_found', 'Den Ordner gibt es nicht mehr.', 404);
            }
            if ($depth >= self::MAX_DEPTH) {
                throw new Refused('too_deep', 'Ordner lassen sich höchstens '.self::MAX_DEPTH.' Ebenen tief verschachteln.', 422);
            }
            $parentId = $parent->parent_id;
        }
    }

    private static function nameTaken(): Refused
    {
        return new Refused('name_taken', 'Es gibt hier schon einen Ordner mit diesem Namen.');
    }
}
