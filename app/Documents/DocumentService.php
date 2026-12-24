<?php

namespace App\Documents;

use App\Enums\Derivation;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\SyncStatus;
use App\Enums\VersionOrigin;
use App\Models\Document;
use App\Models\DocumentAnnotation;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\User;
use App\Pdf\ConversionFailed;
use App\Pdf\Mark;
use App\Pdf\PdfConverter;
use App\Pdf\PdfInspector;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Einzige Stelle, die Dokumente und ihre Versionen anlegt, ändert und löscht. Jede Speicherung wird eine neue Version mit
 * Prüfsumme (SGN-F-03); gesperrte Dokumente lassen sich hier nicht verändern, egal ob der Aufruf aus der Oberfläche, der
 * API oder dem Abgleich kommt (SGN-P-05).
 */
final class DocumentService
{
    public function __construct(
        private readonly FileVault $vault,
        private readonly VirusScanner $scanner,
        private readonly PdfConverter $converter,
        private readonly PdfInspector $inspector,
    ) {}

    /** Neue Datei prüfen und ablegen. Gleicher Name im Ordner: die neue Datei erhält eine Nummer. */
    public function upload(User $owner, ?string $folderId, string $path, string $name, VersionOrigin $origin = VersionOrigin::Upload): Document
    {
        $name = FileName::clean($name);
        $this->accept($path, $name);
        $this->assertQuota($owner, (int) filesize($path));

        return $this->create($owner, $folderId, $path, $name, $origin);
    }

    /** Neuen Inhalt als weitere Version speichern (Formular, Word, Cloud). */
    public function saveContent(Document $document, string $path, VersionOrigin $origin, ?int $expectedVersion = null): Document
    {
        $this->accept($path, $document->name);
        $info = FileInfo::detect($path, $document->name);
        if ($info->type !== $document->document_type) {
            throw new Refused('type_changed', 'Der neue Inhalt hat ein anderes Format als das Dokument.', 422);
        }
        $this->assertQuota($document->user, (int) filesize($path));
        $details = $this->details($path, $info);
        $key = $this->vault->put($path);
        try {
            return DB::transaction(function () use ($document, $path, $origin, $expectedVersion, $info, $details, $key): Document {
                $locked = Document::query()->lockForUpdate()->findOrFail($document->id);
                if ($locked->isLocked()) {
                    throw Refused::locked();
                }
                if ($expectedVersion !== null && $expectedVersion !== $locked->current_version) {
                    throw new Refused('version_changed', 'Das Dokument wurde inzwischen an anderer Stelle gespeichert. Bitte neu laden.');
                }
                $number = $locked->current_version + 1;
                $this->version($locked, $number, $key, $path, $info, $details, $origin);
                $locked->fill([
                    'current_version' => $number, 'size_bytes' => (int) filesize($path), 'mime_type' => $info->mime, 'content_changed_at' => now(),
                    'status' => $details['signed'] ? DocumentStatus::Signed : $locked->status,
                ]);
                $this->markForSync($locked);
                $locked->save();

                return $locked;
            });
        } catch (Throwable $e) {
            $this->vault->delete($key);
            throw $e;
        }
    }

    /**
     * Dokument aus einem eigenen Vorgang anlegen (Umwandlung, Signatur, Siegel, Kopie).
     *
     * @param  array{status?: DocumentStatus, derived_from_id?: string|null, derivation?: Derivation|null}  $extra
     */
    public function create(User $owner, ?string $folderId, string $path, string $name, VersionOrigin $origin, array $extra = []): Document
    {
        $info = FileInfo::detect($path, $name);
        $details = $this->details($path, $info);
        $key = $this->vault->put($path);
        try {
            return DB::transaction(function () use ($owner, $folderId, $path, $name, $origin, $extra, $info, $details, $key): Document {
                // Sperre auf dem Konto: zwei gleichzeitige Uploads finden nie denselben freien Namen
                User::query()->lockForUpdate()->findOrFail($owner->id);
                $this->assertFolder($owner, $folderId);
                $document = new Document([
                    'organization_id' => $owner->organization_id, 'user_id' => $owner->id, 'folder_id' => $folderId,
                    'name' => $this->freeName($owner, $folderId, $name),
                    'document_type' => $info->type, 'mime_type' => $info->mime, 'size_bytes' => (int) filesize($path),
                    // schon kryptografisch signiert: gesperrt wie ein eigenes Ergebnis (SGN-F-16)
                    'status' => $details['signed'] ? DocumentStatus::Signed : DocumentStatus::Editable,
                    'sync_status' => SyncStatus::Pending, 'current_version' => 1, 'content_changed_at' => now(), ...$extra,
                ]);
                $document->save();
                $this->version($document, 1, $key, $path, $info, $details, $origin);

                return $document;
            });
        } catch (Throwable $e) {
            $this->vault->delete($key);
            throw $e;
        }
    }

    /** Umbenennen oder verschieben. Auch gesperrte Dokumente: Der Inhalt bleibt unverändert. */
    public function update(Document $document, ?string $name, ?string $folderId, bool $move): Document
    {
        return DB::transaction(function () use ($document, $name, $folderId, $move): Document {
            $owner = User::query()->lockForUpdate()->findOrFail($document->user_id);
            if ($document->status === DocumentStatus::InSigning) {
                throw new Refused('document_in_signing', 'Das Dokument ist in Signatur und kann erst nach dem Abschluss umbenannt oder verschoben werden.');
            }
            $target = $move ? $folderId : $document->folder_id;
            $newName = $name === null ? $document->name : FileName::clean($name);
            if (FileName::extension($newName) !== FileName::extension($document->name)) {
                throw new Refused('extension_changed', 'Die Dateiendung muss gleich bleiben.', 422);
            }
            $this->assertFolder($owner, $target);
            if ($this->nameTaken($owner, $target, $newName, $document->id)) {
                throw new Refused('name_taken', 'In diesem Ordner gibt es schon eine Datei mit diesem Namen.');
            }
            $document->fill(['name' => $newName, 'folder_id' => $target]);
            if ($document->isDirty()) {
                $this->markForSync($document);
                $document->save();
            }

            return $document;
        });
    }

    /** Bearbeitbare Kopie ohne Signaturen und ohne Sperre (SGN-F-16). */
    public function copy(Document $document): Document
    {
        $version = $document->currentVersion();
        [$base, $extension] = FileName::split($document->name);

        return WorkFiles::run(function (WorkFiles $work) use ($document, $version, $base, $extension): Document {
            $path = $work->path('kopie');
            $this->vault->copyTo($version->storage_key, $path);
            if ($document->document_type === DocumentType::Pdf && PdfInspector::hasSignatures($path)) {
                $path = $this->converter->withoutSignatures($path, $work);
            }
            $this->assertQuota($document->user, (int) filesize($path));
            $copy = $this->create($document->user, $document->folder_id, $path, $base.' – Kopie'.$extension, VersionOrigin::Copy, [
                'status' => DocumentStatus::Editable, 'derived_from_id' => $document->id, 'derivation' => Derivation::Copy,
            ]);
            if (! $document->isLocked()) {
                foreach ($document->annotations as $annotation) {
                    $copy->annotations()->save($annotation->replicate(['id', 'document_id', 'created_at', 'updated_at']));
                }
            }

            return $copy;
        });
    }

    /** In PDF/A-2b umwandeln und als eigenes Dokument daneben ablegen. */
    public function convertToPdfA(Document $document): Document
    {
        return WorkFiles::run(function (WorkFiles $work) use ($document): Document {
            $path = $this->pdfA($document, $work);
            $this->assertQuota($document->user, (int) filesize($path));

            return $this->create($document->user, $document->folder_id, $path, FileName::result($document->name, '_pdfa'), VersionOrigin::Conversion, [
                'derived_from_id' => $document->id, 'derivation' => Derivation::Pdfa,
            ]);
        });
    }

    /** Aktuelle Version als PDF/A-2b mit eingebrannten Anmerkungen in einer Arbeitsdatei. */
    public function pdfA(Document $document, WorkFiles $work, bool $hidePlaceholders = false): string
    {
        $path = $work->path('original');
        $this->vault->copyTo($document->currentVersion()->storage_key, $path);
        $pdf = $this->converter->toPdf($path, $document->document_type, FileName::extension($document->name), $work);

        return $this->converter->toPdfA($pdf, $this->marks($document), $work, null, $hidePlaceholders);
    }

    /** Aktuelle Fassung zum Herunterladen: Einträge und Formularfelder fest im PDF, die Ablage bleibt unverändert. */
    public function filled(Document $document): string
    {
        if ($document->document_type !== DocumentType::Pdf) {
            throw new Refused('not_a_pdf', 'Einträge gibt es nur auf PDF.', 422);
        }

        return WorkFiles::run(fn (WorkFiles $work): string => (string) file_get_contents($this->pdfA($document, $work)));
    }

    /** @return list<Mark> */
    private function marks(Document $document): array
    {
        $marks = [];
        foreach ($document->annotations as $a) {
            $kind = match ($a->annotation_type->value) {
                'text', 'date' => Mark::TEXT,
                'comment' => Mark::COMMENT,
                'checkmark' => Mark::CHECK,
                'checkbox' => Mark::BOX,
                'signature' => Mark::SIGNATURE,
                default => null,   // Unterschriftsfelder sind Vorlagen für den Assistenten, kein Inhalt
            };
            if ($kind !== null) {
                $marks[] = new Mark($kind, $a->page_index, $a->x_percent, $a->y_percent, $a->width_percent, $a->height_percent, (string) $a->content);
            }
        }

        return $marks;
    }

    /** PDF für die Anzeige; Word, Excel und Text einmal je Version umwandeln und verschlüsselt behalten. */
    public function previewKey(DocumentVersion $version, DocumentType $type, string $name): string
    {
        if ($type === DocumentType::Pdf) {
            return $version->storage_key;
        }
        $cache = 'sign.preview.'.$version->id;
        $known = cache()->get($cache);
        if (is_string($known) && $this->vault->exists($known)) {
            return $known;
        }

        return WorkFiles::run(function (WorkFiles $work) use ($version, $type, $name, $cache): string {
            $path = $work->path('original');
            $this->vault->copyTo($version->storage_key, $path);
            $key = $this->vault->put($this->converter->toPdf($path, $type, FileName::extension($name), $work));
            cache()->put($cache, $key, now()->addDays(7));

            return $key;
        });
    }

    public function delete(Document $document): void
    {
        if ($document->status === DocumentStatus::InSigning) {
            throw new Refused('document_in_signing', 'Das Dokument ist in Signatur. Bitte zuerst den Prozess zurückziehen.');
        }
        $keys = $this->storageKeys($document);
        DB::transaction(function () use ($document, $keys): void {
            $document->delete();
            DB::afterCommit(fn () => array_map($this->vault->delete(...), $keys));
        });
    }

    /** @return list<string> alle Dateien eines Dokuments samt zwischengespeicherter Anzeige */
    private function storageKeys(Document $document): array
    {
        $keys = [];
        foreach ($document->versions()->get() as $version) {
            $keys[] = $version->storage_key;
            $preview = cache()->pull('sign.preview.'.$version->id);
            if (is_string($preview)) {
                $keys[] = $preview;
            }
        }

        return $keys;
    }

    /** Freier Name im Ordner: «Vertrag.pdf», «Vertrag (2).pdf», … */
    public function freeName(User $owner, ?string $folderId, string $name): string
    {
        $candidate = $name;
        for ($number = 2; $this->nameTaken($owner, $folderId, $candidate); $number++) {
            $candidate = FileName::numbered($name, $number);
        }

        return $candidate;
    }

    private function nameTaken(User $owner, ?string $folderId, string $name, ?string $except = null): bool
    {
        return Document::query()->where('user_id', $owner->id)->where('folder_id', $folderId)->where('name', $name)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists();
    }

    private function assertFolder(User $owner, ?string $folderId): void
    {
        if ($folderId !== null && ! Folder::query()->where('user_id', $owner->id)->whereKey($folderId)->exists()) {
            throw new Refused('folder_not_found', 'Den Ordner gibt es nicht mehr.', 404);
        }
    }

    /** Endung, Grösse und Viren prüfen. */
    public function accept(string $path, string $name): void
    {
        $size = (int) filesize($path);
        if ($size === 0) {
            throw new UploadRejected('empty', 'Die Datei ist leer.');
        }
        if ($size > (int) config('sign.files.max_bytes')) {
            throw new UploadRejected('too_large', 'Die Datei ist grösser als '.(int) (config('sign.files.max_bytes') / 1048576).' MB.');
        }
        if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), (array) config('sign.files.blocked_extensions'), true)) {
            throw new UploadRejected('blocked_type', 'Programme und Skripte lassen sich nicht ablegen.');
        }
        $this->scanner->check($path);
    }

    public function usedBytes(User $owner): int
    {
        return (int) DocumentVersion::query()->where('user_id', $owner->id)->sum('size_bytes');
    }

    private function assertQuota(User $owner, int $bytes): void
    {
        if ($this->usedBytes($owner) + $bytes > (int) config('sign.files.quota_bytes')) {
            throw new UploadRejected('quota', 'Der Speicherplatz ist voll. Bitte zuerst nicht mehr gebrauchte Dokumente löschen.');
        }
    }

    /** @return array{pages: int|null, pdfa: string|null, signed: bool} */
    private function details(string $path, FileInfo $info): array
    {
        if ($info->type !== DocumentType::Pdf) {
            return ['pages' => null, 'pdfa' => null, 'signed' => false];
        }
        try {
            $pdf = WorkFiles::run(fn (WorkFiles $work) => $this->inspector->inspect($path, $work));
        } catch (ConversionFailed) {
            // beschädigt oder mit Passwort: ablegen ja, anzeigen und unterschreiben nein
            return ['pages' => null, 'pdfa' => null, 'signed' => PdfInspector::hasSignatures($path)];
        }

        return ['pages' => $pdf->pageCount(), 'pdfa' => $pdf->pdfaLevel, 'signed' => $pdf->hasSignatures];
    }

    /** @param  array{pages: int|null, pdfa: string|null, signed: bool}  $details */
    private function version(Document $document, int $number, string $key, string $path, FileInfo $info, array $details, VersionOrigin $origin): void
    {
        $document->versions()->create([
            'organization_id' => $document->organization_id, 'user_id' => $document->user_id, 'version_number' => $number,
            'storage_key' => $key, 'sha256' => (string) hash_file('sha256', $path), 'size_bytes' => (int) filesize($path),
            'mime_type' => $info->mime, 'page_count' => $details['pages'], 'pdfa_level' => $details['pdfa'], 'origin' => $origin,
        ]);
    }

    private function markForSync(Document $document): void
    {
        if ($document->sync_status !== SyncStatus::Conflict) {
            $document->sync_status = SyncStatus::Pending;
        }
    }

    /**
     * Anmerkungen als Ganzes ersetzen; die Oberfläche sendet immer den vollen Stand.
     *
     * @param  list<array{annotation_type: string, page_index: int, x_percent: float, y_percent: float, width_percent: float, height_percent: float, content?: string|null}>  $annotations
     */
    public function replaceAnnotations(Document $document, array $annotations): Document
    {
        return DB::transaction(function () use ($document, $annotations): Document {
            $locked = Document::query()->lockForUpdate()->findOrFail($document->id);
            $locked->assertLockVersion($document->lock_version);
            if ($locked->isLocked()) {
                throw Refused::locked();
            }
            if ($locked->document_type !== DocumentType::Pdf) {
                throw new Refused('not_a_pdf', 'Anmerkungen gibt es nur auf PDF.', 422);
            }
            $pages = $locked->currentVersion()->page_count ?? 0;
            foreach ($locked->annotations as $old) {
                $old->delete();
            }
            foreach ($annotations as $annotation) {
                if ($annotation['page_index'] >= $pages) {
                    throw new Refused('invalid_page', 'Eine Anmerkung liegt auf einer Seite, die es nicht gibt.', 422);
                }
                (new DocumentAnnotation([...$annotation, 'organization_id' => $locked->organization_id, 'user_id' => $locked->user_id, 'document_id' => $locked->id]))->save();
            }
            // neuer Bearbeitungsstand, damit ein zweites Fenster nichts überschreibt
            $locked->setAttribute('updated_at', now()->addSecond());
            $locked->save();

            return $locked->refresh();
        });
    }
}
