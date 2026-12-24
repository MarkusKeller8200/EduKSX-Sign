<?php

namespace App\Sync;

use App\Documents\DocumentService;
use App\Documents\FileName;
use App\Documents\FileVault;
use App\Documents\FolderService;
use App\Documents\UploadRejected;
use App\Documents\WorkFiles;
use App\Enums\ConflictRule;
use App\Enums\SyncDirection;
use App\Enums\SyncStatus;
use App\Enums\VersionOrigin;
use App\Models\Document;
use App\Models\Folder;
use App\Models\SyncEvent;
use App\Models\SyncItem;
use App\Models\SyncSetting;
use App\Models\User;
use App\Support\Drivers;
use App\Support\Refused;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Abgleich der persönlichen Ablage mit der Cloud (SGN-F-15). Verglichen wird mit dem Stand beim letzten Abgleich
 * (`sync_items`): Version hier, etag dort. Nur eine Seite geändert: übernehmen. Beide geändert: Konfliktregel der Person.
 *
 * Schutz (SGN-P-05, SGN-P-08): Gesperrte Dokumente werden nie aus der Cloud überschrieben oder gelöscht, daraus wird ein
 * Konflikt. Gelöscht wird nur, was beim letzten Abgleich auf beiden Seiten gleich war; in der Cloud in den Papierkorb.
 * Ist die Cloud plötzlich leer, wird nichts gelöscht.
 */
final class SyncService
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly FolderService $folders,
        private readonly FileVault $vault,
    ) {}

    /** @return array{uploaded: int, downloaded: int, deleted: int, conflicts: int} */
    public function run(User $user, SyncSetting $setting): array
    {
        if (Drivers::sync() === 'off') {
            throw new Refused('sync_off', 'Der Abgleich mit OneDrive ist noch nicht eingerichtet.', 503);
        }
        $lock = Cache::lock('sign.sync.'.$user->id, 1800);
        if (! $lock->get()) {
            throw new Refused('sync_running', 'Der Abgleich läuft gerade.');
        }
        try {
            return $this->synchronize($user, $setting, new FakeCloudStorage($user->id, $setting->target_path));
        } finally {
            $lock->release();
        }
    }

    /** @return array{uploaded: int, downloaded: int, deleted: int, conflicts: int} */
    private function synchronize(User $user, SyncSetting $setting, CloudStorage $cloud): array
    {
        $count = ['uploaded' => 0, 'downloaded' => 0, 'deleted' => 0, 'conflicts' => 0];
        $down = $setting->direction !== SyncDirection::Upload;
        $up = $setting->direction !== SyncDirection::Download;
        $remote = collect($cloud->list())->keyBy('id');
        $items = SyncItem::query()->where('user_id', $user->id)->get();
        if ($remote->isEmpty() && $items->isNotEmpty()) {
            $this->log($user, 'Der Zielordner in der Cloud ist leer. Vorsichtshalber wurde nichts gelöscht; alles wird neu hochgeladen.');
            $items->each->delete();
            $items = $items->take(0);
        }
        [$folderPaths, $folderIds] = $this->syncFolders($user, $cloud, $remote, $items, $up, $down);

        $known = $items->whereNotNull('document_id')->keyBy('document_id');
        $seen = [];
        foreach (Document::query()->where('user_id', $user->id)->orderBy('id')->get() as $document) {
            $path = ltrim(($folderPaths[$document->folder_id ?? ''] ?? '').'/'.$document->name, '/');
            $item = $known->get($document->id);
            $entry = $item !== null ? $remote->get($item->cloud_item_id) : null;
            if ($item !== null) {
                $seen[$item->cloud_item_id] = true;
            }
            if ($item === null) {
                // gleicher Pfad und gleicher Inhalt: nur verknüpfen
                $same = $remote->first(fn (CloudItem $c): bool => ! $c->isFolder && $c->path === $path && ! isset($seen[$c->id]) && ! $items->contains('cloud_item_id', $c->id));
                if ($same !== null && $same->etag === $document->currentVersion()->sha256) {
                    $seen[$same->id] = true;
                    $this->remember($user, $document, $same);

                    continue;
                }
                if ($up) {
                    $count['uploaded'] += $this->upload($user, $document, $same !== null ? self::beside($path, 'EduKSX-Sign') : $path, $cloud, null, $seen);
                }

                continue;
            }
            if ($entry === null) {
                $count = $this->goneInCloud($user, $document, $item, $path, $cloud, $up, $down, $count, $seen);

                continue;
            }
            $localChanged = $item->local_version !== $document->current_version;
            $cloudChanged = $item->cloud_etag !== $entry->etag;
            if ($localChanged && $cloudChanged && $document->currentVersion()->sha256 !== $entry->etag) {
                $count = $this->conflict($user, $document, $entry, $setting->conflict_rule, $path, $cloud, $count, $seen);
            } elseif ($cloudChanged && $down) {
                if ($document->isLocked()) {
                    $count['conflicts'] += $this->markConflict($user, $document, $entry, 'ist hier gesperrt, wurde aber in der Cloud geändert');
                } else {
                    $count['downloaded'] += $this->download($user, $document, $entry, $cloud);
                }
            } elseif ($localChanged && $up) {
                $count['uploaded'] += $this->upload($user, $document, $entry->path, $cloud, $entry, $seen);
            } elseif ($entry->path !== $path && $item->cloud_path === $entry->path && $up) {
                $this->remember($user, $document, $this->tryMove($cloud, $entry, $path));
            } elseif ($entry->path !== $item->cloud_path && $down) {
                $this->adoptPath($user, $document, $entry, $folderIds);
            } elseif (! $localChanged && ! $cloudChanged && $document->sync_status === SyncStatus::Pending) {
                $this->remember($user, $document, $entry);
            }
        }
        // hier gelöschte Dokumente: in der Cloud nur entfernen, wenn sie dort seither unverändert sind
        foreach ($items->whereNotNull('document_id') as $item) {
            if (Document::query()->whereKey($item->document_id)->exists()) {
                continue;
            }
            $entry = $remote->get($item->cloud_item_id);
            $item->delete();
            if ($entry !== null && $up && $entry->etag === $item->cloud_etag) {
                $cloud->trash($entry);
                $seen[$entry->id] = true;
                $count['deleted']++;
                $this->log($user, '«'.basename($entry->path).'» in der Cloud in den Papierkorb gelegt.');
            }
        }
        if ($down) {
            foreach ($remote as $entry) {
                if (! $entry->isFolder && ! isset($seen[$entry->id])) {
                    $count['downloaded'] += $this->import($user, $entry, $cloud, $folderIds);
                }
            }
        }
        $setting->last_synced_at = now()->toImmutable();
        $setting->save();
        $this->log($user, "Abgleich fertig: {$count['uploaded']} hochgeladen, {$count['downloaded']} heruntergeladen, {$count['deleted']} gelöscht, {$count['conflicts']} Konflikte.");

        return $count;
    }

    /**
     * Ordner auf beiden Seiten angleichen (nur anlegen; gelöscht werden Ordner nie automatisch).
     *
     * @param  Collection<string, CloudItem>  $remote
     * @param  \Illuminate\Database\Eloquent\Collection<int, SyncItem>  $items
     * @return array{0: array<string, string>, 1: array<string, string>} Ordner-ID → Pfad, Pfad → Ordner-ID
     */
    private function syncFolders(User $user, CloudStorage $cloud, $remote, $items, bool $up, bool $down): array
    {
        $all = Folder::query()->where('user_id', $user->id)->get()->keyBy('id');
        $paths = [];
        $pathOf = function (?string $id) use (&$pathOf, $all): string {
            $folder = $id !== null ? $all->get($id) : null;

            return $folder === null ? '' : ltrim($pathOf($folder->parent_id).'/'.$folder->name, '/');
        };
        foreach ($all->keys() as $id) {
            $paths[(string) $id] = $pathOf((string) $id);
        }
        asort($paths);
        $ids = array_flip($paths);
        $remotePaths = $remote->filter(fn (CloudItem $i): bool => $i->isFolder)->pluck('path')->all();
        if ($up) {
            foreach ($paths as $path) {
                if (! in_array($path, $remotePaths, true)) {
                    $cloud->createFolder($path);
                }
            }
        }
        if ($down) {
            sort($remotePaths);
            foreach ($remotePaths as $path) {
                if (! isset($ids[$path])) {
                    try {
                        $parent = dirname($path) === '.' ? null : ($ids[dirname($path)] ?? null);
                        $folder = $this->folders->create($user, $parent, basename($path));
                        $ids[$path] = $folder->id;
                        $paths[$folder->id] = $path;
                    } catch (Refused $e) {
                        $this->log($user, 'Ordner «'.basename($path).'» nicht übernommen: '.$e->getMessage());
                    }
                }
            }
        }

        return [$paths, $ids];
    }

    /**
     * @param  array{uploaded: int, downloaded: int, deleted: int, conflicts: int}  $count
     * @param  array<string, bool>  $seen
     * @return array{uploaded: int, downloaded: int, deleted: int, conflicts: int}
     */
    private function goneInCloud(User $user, Document $document, SyncItem $item, string $path, CloudStorage $cloud, bool $up, bool $down, array $count, array &$seen): array
    {
        $unchanged = $item->local_version === $document->current_version;
        if ($down && $unchanged && ! $document->isLocked()) {
            $item->delete();
            $this->documents->delete($document);
            $count['deleted']++;
            $this->log($user, '«'.$document->name.'» gelöscht, weil es in der Cloud gelöscht wurde.');
        } elseif ($up) {
            // hier geändert oder gesperrt: das Dokument geht vor und kommt wieder in die Cloud
            $item->delete();
            $count['uploaded'] += $this->upload($user, $document, $path, $cloud, null, $seen);
        }

        return $count;
    }

    /**
     * @param  array{uploaded: int, downloaded: int, deleted: int, conflicts: int}  $count
     * @param  array<string, bool>  $seen
     * @return array{uploaded: int, downloaded: int, deleted: int, conflicts: int}
     */
    private function conflict(User $user, Document $document, CloudItem $entry, ConflictRule $rule, string $path, CloudStorage $cloud, array $count, array &$seen): array
    {
        if ($rule === ConflictRule::Newer) {
            $rule = $entry->modifiedAt->greaterThan($document->content_changed_at) ? ConflictRule::Cloud : ConflictRule::Local;
        }
        if ($rule === ConflictRule::Cloud && $document->isLocked()) {
            $count['conflicts'] += $this->markConflict($user, $document, $entry, 'ist hier gesperrt, wurde aber in der Cloud geändert');

            return $count;
        }
        if ($rule === ConflictRule::KeepBoth) {
            $count['conflicts'] += $this->markConflict($user, $document, $entry, 'wurde auf beiden Seiten geändert');

            return $count;
        }
        if ($rule === ConflictRule::Cloud) {
            $count['downloaded'] += $this->download($user, $document, $entry, $cloud);
        } else {
            $count['uploaded'] += $this->upload($user, $document, $entry->path, $cloud, $entry, $seen);
        }

        return $count;
    }

    /** Konflikt von Hand lösen: hiesige Fassung, Fassung der Cloud oder beide. */
    public function resolve(User $user, SyncSetting $setting, Document $document, string $keep): Document
    {
        $item = SyncItem::query()->where('user_id', $user->id)->where('document_id', $document->id)->where('status', SyncStatus::Conflict->value)->first()
            ?? throw new Refused('no_conflict', 'Zu diesem Dokument gibt es keinen Konflikt.', 404);
        $cloud = new FakeCloudStorage($user->id, $setting->target_path);
        $entry = collect($cloud->list())->firstWhere('id', $item->cloud_item_id);
        $seen = [];
        if ($keep === 'cloud' && $document->isLocked()) {
            throw new Refused('document_locked', 'Das Dokument ist gesperrt und lässt sich nicht überschreiben. Bitte «beide behalten» wählen.');
        }
        if ($entry === null) {
            $item->delete();
            $document->sync_status = SyncStatus::Pending;
            $document->save();
        } elseif ($keep === 'cloud') {
            $this->download($user, $document, $entry, $cloud);
        } elseif ($keep === 'local') {
            $this->upload($user, $document, $entry->path, $cloud, $entry, $seen);
        } else {
            // die Fassung der Cloud wird ein eigenes Dokument, die hiesige geht unter neuem Namen in die Cloud
            $item->delete();
            $folder = $document->folder_id;
            WorkFiles::run(function (WorkFiles $work) use ($user, $entry, $cloud, $folder): void {
                $file = $work->path('cloud');
                $cloud->download($entry, $file);
                $copy = $this->documents->upload($user, $folder, $file, self::beside(basename($entry->path), 'Cloud'), VersionOrigin::Cloud);
                $this->remember($user, $copy, $entry);
            });
            $document->sync_status = SyncStatus::Pending;
            $document->save();
        }
        $this->log($user, 'Konflikt bei «'.$document->name.'» gelöst.');

        return $document->refresh();
    }

    private function markConflict(User $user, Document $document, CloudItem $entry, string $why): int
    {
        $item = SyncItem::query()->where('user_id', $user->id)->where('document_id', $document->id)->first();
        if ($item !== null && $item->status !== SyncStatus::Conflict) {
            $item->status = SyncStatus::Conflict;
            $item->save();
            $this->log($user, '«'.$document->name.'» '.$why.'. Bitte entscheiden, welche Fassung gilt.');
        }
        if ($document->sync_status !== SyncStatus::Conflict) {
            $document->sync_status = SyncStatus::Conflict;
            $document->save();
        }

        return 1;
    }

    private function download(User $user, Document $document, CloudItem $entry, CloudStorage $cloud): int
    {
        return WorkFiles::run(function (WorkFiles $work) use ($user, $document, $entry, $cloud): int {
            $file = $work->path('cloud');
            $cloud->download($entry, $file);
            try {
                $document = $this->documents->saveContent($document, $file, VersionOrigin::Cloud);
            } catch (UploadRejected|Refused $e) {
                $this->log($user, '«'.$document->name.'» nicht übernommen: '.$e->getMessage());

                return 0;
            }
            $this->remember($user, $document, $entry);
            $this->log($user, '«'.$document->name.'» aus der Cloud übernommen.');

            return 1;
        });
    }

    /** @param  array<string, string>  $folderIds */
    private function import(User $user, CloudItem $entry, CloudStorage $cloud, array $folderIds): int
    {
        return WorkFiles::run(function (WorkFiles $work) use ($user, $entry, $cloud, $folderIds): int {
            $file = $work->path('cloud');
            $cloud->download($entry, $file);
            $folder = dirname($entry->path) === '.' ? null : ($folderIds[dirname($entry->path)] ?? null);
            try {
                $document = $this->documents->upload($user, $folder, $file, basename($entry->path), VersionOrigin::Cloud);
            } catch (UploadRejected|Refused $e) {
                $this->log($user, '«'.basename($entry->path).'» nicht übernommen: '.$e->getMessage());

                return 0;
            }
            $this->remember($user, $document, $entry);
            $this->log($user, '«'.$document->name.'» aus der Cloud geholt.');

            return 1;
        });
    }

    /** @param  array<string, bool>  $seen */
    private function upload(User $user, Document $document, string $path, CloudStorage $cloud, ?CloudItem $previous, array &$seen): int
    {
        return WorkFiles::run(function (WorkFiles $work) use ($user, $document, $path, $cloud, $previous, &$seen): int {
            $file = $work->path('lokal');
            $this->vault->copyTo($document->currentVersion()->storage_key, $file);
            try {
                $entry = $cloud->upload($path, $file, $previous);
            } catch (CloudChanged $e) {
                $this->log($user, '«'.$document->name.'» noch nicht hochgeladen: '.$e->getMessage());

                return 0;
            }
            $seen[$entry->id] = true;
            $this->remember($user, $document, $entry);
            $this->log($user, '«'.$document->name.'» hochgeladen.');

            return 1;
        });
    }

    private function tryMove(CloudStorage $cloud, CloudItem $entry, string $path): CloudItem
    {
        try {
            return $cloud->move($entry, $path);
        } catch (CloudChanged) {
            return $entry;
        }
    }

    /** @param  array<string, string>  $folderIds */
    private function adoptPath(User $user, Document $document, CloudItem $entry, array $folderIds): void
    {
        $folder = dirname($entry->path) === '.' ? null : ($folderIds[dirname($entry->path)] ?? null);
        try {
            $this->documents->update($document, basename($entry->path), $folder, true);
            $this->log($user, '«'.$document->name.'» wie in der Cloud umbenannt oder verschoben.');
        } catch (Refused $e) {
            $this->log($user, '«'.$document->name.'» nicht verschoben: '.$e->getMessage());
        }
        $this->remember($user, $document->refresh(), $entry);
    }

    private function remember(User $user, Document $document, CloudItem $entry): void
    {
        $item = SyncItem::query()->where('user_id', $user->id)->where('document_id', $document->id)->first()
            ?? new SyncItem(['organization_id' => $user->organization_id, 'user_id' => $user->id, 'document_id' => $document->id]);
        $item->fill([
            'cloud_item_id' => $entry->id, 'cloud_etag' => $entry->etag, 'cloud_path' => $entry->path, 'local_version' => $document->current_version,
            'status' => SyncStatus::Ok, 'synced_at' => now(),
        ])->save();
        if ($document->sync_status !== SyncStatus::Ok) {
            $document->sync_status = SyncStatus::Ok;
            $document->save();
        }
    }

    private static function beside(string $path, string $suffix): string
    {
        [$base, $extension] = FileName::split(basename($path));
        $folder = dirname($path) === '.' ? '' : dirname($path).'/';

        return $folder.$base.' ('.$suffix.')'.$extension;
    }

    private function log(User $user, string $text): void
    {
        SyncEvent::query()->create(['event_id' => (string) Str::uuid7(), 'organization_id' => $user->organization_id, 'user_id' => $user->id, 'occurred_at' => now(), 'text' => Str::limit($text, 490, '…')]);
    }
}
