<?php

namespace App\Seals;

use App\Documents\DocumentService;
use App\Documents\FileInfo;
use App\Documents\FileName;
use App\Documents\WorkFiles;
use App\Enums\Derivation;
use App\Enums\DocumentStatus;
use App\Enums\Jurisdiction;
use App\Enums\SealLevel;
use App\Enums\VersionOrigin;
use App\Models\Document;
use App\Models\Seal;
use App\Models\User;
use App\Pdf\Mark;
use App\Pdf\PdfConverter;
use App\Support\Drivers;
use App\Support\LocalTime;
use App\Support\Refused;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;

/**
 * Siegel der Organisation (SGN-F-12): Ergebnis «<Name>_seal.pdf» neben dem Original. EduKSX-Connectors hat noch kein
 * Profil für Siegel; bis dahin gibt es nur den Testdienst ohne Rechtswirkung.
 */
final class SealService
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly PdfConverter $converter,
    ) {}

    public function seal(Document $document, User $actor, SealLevel $level = SealLevel::Advanced, Jurisdiction $jurisdiction = Jurisdiction::Zertes, bool $visible = true): Document
    {
        if ($document->status === DocumentStatus::InSigning) {
            throw new Refused('document_in_signing', 'Das Dokument ist in Signatur. Versiegeln geht nach dem Abschluss.');
        }
        if ($document->status === DocumentStatus::Sealed) {
            throw new Refused('already_sealed', 'Das Dokument trägt schon ein Siegel.');
        }
        $this->assertAvailable();

        return WorkFiles::run(function (WorkFiles $work) use ($document, $actor, $level, $jurisdiction, $visible): Document {
            $source = $this->documents->pdfA($document, $work);
            $path = $this->stamp($source, $visible, $work);
            $result = $this->documents->create($document->user, $document->folder_id, $path, FileName::result($document->name, '_seal'), VersionOrigin::Seal, [
                'status' => DocumentStatus::Sealed, 'derived_from_id' => $document->id, 'derivation' => Derivation::Sealed,
            ]);
            $this->record($result->organization_id, $source, $path, $document->name, $level, $jurisdiction, $visible, $result, $actor, null);

            return $result;
        });
    }

    /** Siegel für ein Modul: Datei hinein, versiegelte Datei zurück; gespeichert wird nur der Nachweis. */
    public function sealForModule(string $organizationId, string $module, string $file, string $name, SealLevel $level, Jurisdiction $jurisdiction, bool $visible, WorkFiles $work): string
    {
        if (! config('sign.seal.modules_allowed')) {
            throw new Refused('seal_not_allowed', 'Die Organisation erlaubt das Versiegeln durch Module nicht.', 403);
        }
        $this->assertAvailable();
        $this->documents->accept($file, $name);
        $info = FileInfo::detect($file, $name);
        $source = $this->converter->toPdfA($this->converter->toPdf($file, $info->type, FileName::extension($name), $work), [], $work);
        $path = $this->stamp($source, $visible, $work);
        $this->record($organizationId, $source, $path, $name, $level, $jurisdiction, $visible, null, null, $module);

        return $path;
    }

    private function assertAvailable(): void
    {
        if (Drivers::seal() === 'off') {
            throw new Refused('seal_off', 'Es ist noch kein Siegel der Organisation eingerichtet.', 503);
        }
    }

    private function stamp(string $path, bool $visible, WorkFiles $work): string
    {
        // unsichtbar heisst hier: nur im Nachweis; ein echtes Siegel steckt kryptografisch in der Datei
        $marks = $visible ? [new Mark(Mark::STAMP, 0, 60, 2, 37, 6.5, self::holder(), [
            'Siegel der Organisation · '.LocalTime::format(now()), 'TEST – ohne Rechtswirkung',
        ])] : [];

        return $this->converter->toPdfA($path, $marks, $work);
    }

    private function record(string $organizationId, string $source, string $result, string $name, SealLevel $level, Jurisdiction $jurisdiction, bool $visible, ?Document $document, ?User $actor, ?string $module): void
    {
        $seal = new Seal([
            'organization_id' => $organizationId, 'document_id' => $document?->id, 'document_name' => $name, 'seal_holder' => self::holder(),
            'seal_level' => $level, 'jurisdiction' => $jurisdiction, 'is_visible' => $visible, 'provider' => 'fake', 'is_test' => true, 'source_module' => $module,
            'content_sha256' => (string) hash_file('sha256', $source), 'result_sha256' => (string) hash_file('sha256', $result), 'sealed_at' => now(), 'sealed_by_id' => $actor?->id,
        ]);
        $seal->save();
        SecurityLog::record('seal.applied', $organizationId, ['seal' => $seal->id, 'module' => $module], null, $actor !== null ? new Actor('user', $actor->id) : new Actor('service', null));
    }

    public static function holder(): string
    {
        return (string) config('sign.organization_name');
    }
}
