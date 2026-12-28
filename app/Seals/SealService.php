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
use App\Pdf\PdfInspector;
use App\Signature\SignatureException;
use App\Support\Drivers;
use App\Support\LocalTime;
use App\Support\Refused;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\Log;

/**
 * Siegel der Organisation (SGN-F-12): Ergebnis «<Name>_seal.pdf» neben dem Original. Treiber «connectors» bringt
 * das Siegel der Schule bei DeepSign an; der Testdienst zeichnet nur einen Rahmen ohne Rechtswirkung.
 */
final class SealService
{
    /** Lage auf der ersten Seite in Prozent ab oben links: x, y, Breite, Höhe. */
    private const AREA = [60, 2, 37, 6.5];

    public function __construct(
        private readonly DocumentService $documents,
        private readonly PdfConverter $converter,
        private readonly PdfInspector $inspector,
    ) {}

    public function seal(Document $document, User $actor, ?SealLevel $level = null, Jurisdiction $jurisdiction = Jurisdiction::Zertes, bool $visible = true): Document
    {
        if ($document->status === DocumentStatus::InSigning) {
            throw new Refused('document_in_signing', 'Das Dokument ist in Signatur. Versiegeln geht nach dem Abschluss.');
        }
        if ($document->status === DocumentStatus::Sealed) {
            throw new Refused('already_sealed', 'Das Dokument trägt schon ein Siegel.');
        }
        $level = $this->level($level, $jurisdiction);

        return WorkFiles::run(function (WorkFiles $work) use ($document, $actor, $level, $jurisdiction, $visible): Document {
            $source = $this->documents->pdfA($document, $work);
            $path = $this->apply($source, $visible, $work);
            $result = $this->documents->create($document->user, $document->folder_id, $path, FileName::result($document->name, '_seal'), VersionOrigin::Seal, [
                'status' => DocumentStatus::Sealed, 'derived_from_id' => $document->id, 'derivation' => Derivation::Sealed,
            ]);
            $this->record($result->organization_id, $source, $path, $document->name, $level, $jurisdiction, $visible, $result, $actor, null);

            return $result;
        });
    }

    /** Siegel für ein Modul: Datei hinein, versiegelte Datei zurück; gespeichert wird nur der Nachweis. */
    public function sealForModule(string $organizationId, string $module, string $file, string $name, ?SealLevel $level, Jurisdiction $jurisdiction, bool $visible, WorkFiles $work): string
    {
        if (! config('sign.seal.modules_allowed')) {
            throw new Refused('seal_not_allowed', 'Die Organisation erlaubt das Versiegeln durch Module nicht.', 403);
        }
        $level = $this->level($level, $jurisdiction);
        $this->documents->accept($file, $name);
        $info = FileInfo::detect($file, $name);
        $source = $this->converter->toPdfA($this->converter->toPdf($file, $info->type, FileName::extension($name), $work), [], $work);
        $path = $this->apply($source, $visible, $work);
        $this->record($organizationId, $source, $path, $name, $level, $jurisdiction, $visible, null, null, $module);

        return $path;
    }

    /** Gewünschte Stufe prüfen; ohne Angabe die erste, die das Siegel bietet. */
    private function level(?SealLevel $level, Jurisdiction $jurisdiction): SealLevel
    {
        $levels = Drivers::sealLevels();
        if ($levels === []) {
            throw new Refused('seal_off', 'Es ist noch kein Siegel der Organisation eingerichtet.', 503);
        }
        $level ??= SealLevel::from($levels[0]);
        if (! in_array($level->value, $levels, true) || (Drivers::seal() === 'connectors' && $jurisdiction !== Jurisdiction::Zertes)) {
            throw new Refused('seal_level_unavailable', 'Diese Stufe oder diesen Rechtsraum bietet das Siegel der Organisation nicht.', 422);
        }

        return $level;
    }

    private function apply(string $path, bool $visible, WorkFiles $work): string
    {
        return Drivers::seal() === 'connectors' ? $this->remote($path, $visible, $work) : $this->stamp($path, $visible, $work);
    }

    /** Siegel bei DeepSign. Die Antwort wird unverändert abgelegt, jede Umwandlung würde das Siegel zerstören. */
    private function remote(string $path, bool $visible, WorkFiles $work): string
    {
        if ((int) filesize($path) > ConnectorsSeal::MAX_BYTES) {
            throw new Refused('document_too_large', 'Das Dokument ist zu gross. Der Signaturdienst nimmt höchstens 40 MB an.', 422);
        }
        $position = null;
        if ($visible) {
            ['width' => $width, 'height' => $height] = $this->inspector->inspect($path, $work)->pages[0];
            [$x, $y, $w, $h] = self::AREA;
            $position = [
                'pageNumber' => 1, 'x' => round($x / 100 * $width, 1), 'y' => round((100 - $y - $h) / 100 * $height, 1),
                'width' => round($w / 100 * $width, 1), 'height' => round($h / 100 * $height, 1),
            ];
        }
        try {
            $sealed = $work->write('versiegelt.pdf', app(ConnectorsSeal::class)->apply((string) file_get_contents($path), $position));
            if (! PdfInspector::hasSignatures($sealed)) {
                throw new SignatureException('invalid_response');
            }
        } catch (SignatureException $e) {
            Log::warning('sign.seal: Siegel nicht angebracht', ['failure' => $e->errorCode]);
            throw new Refused('seal_failed', $e->errorCode === 'dry_run'
                ? 'Der Signaturdienst läuft im Probelauf. Es wurde kein Siegel angebracht.'
                : 'Der Signaturdienst hat das Siegel nicht angebracht. Bitte die Administration informieren.', 503);
        }

        return $sealed;
    }

    private function stamp(string $path, bool $visible, WorkFiles $work): string
    {
        // unsichtbar heisst hier: nur im Nachweis; ein echtes Siegel steckt kryptografisch in der Datei
        [$x, $y, $w, $h] = self::AREA;
        $marks = $visible ? [new Mark(Mark::STAMP, 0, $x, $y, $w, $h, self::holder(), [
            'Siegel der Organisation · '.LocalTime::format(now()), 'TEST – ohne Rechtswirkung',
        ])] : [];

        return $this->converter->toPdfA($path, $marks, $work);
    }

    private function record(string $organizationId, string $source, string $result, string $name, SealLevel $level, Jurisdiction $jurisdiction, bool $visible, ?Document $document, ?User $actor, ?string $module): void
    {
        $seal = new Seal([
            'organization_id' => $organizationId, 'document_id' => $document?->id, 'document_name' => $name, 'seal_holder' => self::holder(),
            'seal_level' => $level, 'jurisdiction' => $jurisdiction, 'is_visible' => $visible, 'provider' => Drivers::seal(), 'is_test' => Drivers::seal() === 'fake', 'source_module' => $module,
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
