<?php

namespace App\Processes;

use App\Documents\DocumentService;
use App\Documents\FileName;
use App\Documents\FileVault;
use App\Documents\FolderService;
use App\Documents\WorkFiles;
use App\Enums\Derivation;
use App\Enums\DocumentStatus;
use App\Enums\ParticipantRole;
use App\Enums\ParticipantStatus;
use App\Enums\ProcessStatus;
use App\Enums\RequestStatus;
use App\Enums\VersionOrigin;
use App\Mail\ProcessFinished;
use App\Models\Document;
use App\Models\SignatureProcess;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Modules\Callbacks;
use App\Pdf\Mark;
use App\Pdf\Overlay;
use App\Pdf\PdfConverter;
use App\Pdf\PdfInspector;
use App\Seals\SealService;
use App\Signature\SignatureDocument;
use App\Signature\SignatureException;
use App\Signature\SignatureService;
use App\Signature\SigneeInput;
use App\Support\LocalTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Hintergrundarbeit eines laufenden Prozesses: an den Signaturdienst senden, Stand holen, Ergebnis erstellen. */
final class ProcessFinisher
{
    public function __construct(
        private readonly ProcessService $processes,
        private readonly DocumentService $documents,
        private readonly FolderService $folders,
        private readonly FileVault $vault,
        private readonly PdfConverter $converter,
        private readonly PdfInspector $inspector,
        private readonly Overlay $overlay,
        private readonly SealService $seals,
    ) {}

    /** Nächsten Schritt ausführen; mehrfaches Aufrufen schadet nicht. */
    public function run(SignatureProcess $process): void
    {
        if (! $process->isRunning()) {
            return;
        }
        if ($process->provider === 'connectors') {
            $this->runAtProvider($process);

            return;
        }
        if ($process->participants->filter->isPending()->isEmpty()) {
            WorkFiles::run(fn (WorkFiles $work) => $this->complete($process, $this->stamped($process, $work), $work));
        }
    }

    private function runAtProvider(SignatureProcess $process): void
    {
        $service = app(SignatureService::class);
        try {
            if ($process->provider_reference === null) {
                if ($process->participants->where('participant_role', ParticipantRole::Approver)->filter->isPending()->isEmpty()) {
                    // Vermerk vor dem Auftrag: Bricht der Lauf mitten im Auftrag ab, ist offen, ob Einladungen hinausgingen.
                    // Dann nie von selbst nochmals senden.
                    if ($process->provider_checked_at !== null) {
                        throw new SignatureException('unreachable');
                    }
                    $process->provider_checked_at = now()->toImmutable();
                    $process->save();
                    $this->submit($process, $service);
                }

                return;
            }
            $remote = $service->status($process->provider_reference);
            $this->applyStatus($process, $remote->signees);
            if ($remote->status === 'signed') {
                $bytes = $service->download($process->provider_reference);
                // unverändert ablegen: jede Änderung würde die Signaturen ungültig machen
                WorkFiles::run(fn (WorkFiles $work) => $this->complete($process, $work->write('signiert.pdf', $bytes), $work));
                $this->deleteAtProvider($process, $service);
            } elseif ($remote->status === 'rejected' || $remote->status === 'withdrawn') {
                DB::transaction(function () use ($process, $remote): void {
                    $locked = SignatureProcess::query()->lockForUpdate()->findOrFail($process->id);
                    if ($locked->isRunning()) {
                        ProcessLog::add($locked, $remote->status === 'rejected' ? 'declined' : 'withdrawn', $remote->status === 'rejected' ? 'Beim Signaturdienst abgelehnt.' : 'Beim Signaturdienst zurückgezogen.');
                        $this->processes->close($locked, $remote->status === 'rejected' ? ProcessStatus::Declined : ProcessStatus::Withdrawn);
                    }
                });
            }
        } catch (SignatureException $e) {
            Log::warning('sign.provider: Aufruf fehlgeschlagen', ['process' => $process->id, 'failure' => $e->errorCode]);
            // Anlegen misslungen: nicht wiederholen, sonst gingen Einladungen doppelt hinaus
            if ($process->provider_reference === null) {
                DB::transaction(function () use ($process, $e): void {
                    $locked = SignatureProcess::query()->lockForUpdate()->findOrFail($process->id);
                    ProcessLog::add($locked, 'failed', 'Der Signaturdienst hat den Auftrag nicht angenommen.');
                    $this->processes->close($locked, ProcessStatus::Failed, $e->errorCode);
                });
            }
        }
    }

    /** Nach dem Ablegen beim Dienst löschen (Datenminimierung). Lehnt er ab, löscht er nach seiner eigenen Frist. */
    private function deleteAtProvider(SignatureProcess $process, SignatureService $service): void
    {
        if ($process->refresh()->status !== ProcessStatus::Completed) {
            return;
        }
        try {
            $service->delete((string) $process->provider_reference);
        } catch (SignatureException $e) {
            Log::info('sign.provider: Dokument beim Signaturdienst nicht gelöscht', ['process' => $process->id, 'failure' => $e->errorCode]);
        }
    }

    private function submit(SignatureProcess $process, SignatureService $service): void
    {
        $token = Str::random(48);
        [$bytes, $pages] = WorkFiles::run(function (WorkFiles $work) use ($process): array {
            $path = $work->path('arbeit.pdf');
            $this->vault->copyTo((string) $process->work_storage_key, $path);

            return [(string) file_get_contents($path), $this->inspector->inspect($path, $work)->pages];
        });
        $signers = $process->participants->where('participant_role', ParticipantRole::Signer)->values();
        $sequential = $process->signing_order->value === 'sequential';
        $signees = [];
        foreach ($signers as $index => $signer) {
            $field = $process->fields->firstWhere('participant_id', $signer->id) ?? throw new SignatureException('invalid_request');
            $page = $pages[$field->page_index] ?? throw new SignatureException('invalid_request');
            $signees[] = new SigneeInput(
                $signer->email, $sequential ? $index + 1 : 1, $field->page_index + 1,
                $field->x_percent / 100 * $page['width'], $field->y_percent / 100 * $page['height'],
                $field->width_percent / 100 * $page['width'], $field->height_percent / 100 * $page['height'], $page['height'],
            );
        }
        $webhook = (string) config('sign.signature.webhook_secret') !== '' && str_starts_with((string) config('app.url'), 'https://');
        $created = $service->create(new SignatureDocument(
            'Dokument '.$process->number, (string) Str::uuid(), $bytes, $process->signature_level, $process->jurisdiction, $signees,
            $webhook ? url('/webhooks/deepsign/'.$token) : null,
        ));
        DB::transaction(function () use ($process, $created, $signers, $token, $webhook): void {
            $locked = SignatureProcess::query()->lockForUpdate()->findOrFail($process->id);
            $locked->fill(['provider_reference' => $created->documentId, 'webhook_token_hash' => $webhook ? hash('sha256', $token) : null, 'provider_checked_at' => now()])->save();
            foreach ($signers as $index => $signer) {
                $signer->provider_reference = $created->signeeRefs[$index] ?? null;
            }
            // die Einladung verschickt der Signaturdienst selbst
            $this->processes->invite($locked, $signers, mail: false);
        });
    }

    /** @param  array<string, string>  $signees */
    private function applyStatus(SignatureProcess $process, array $signees): void
    {
        DB::transaction(function () use ($process, $signees): void {
            $locked = SignatureProcess::query()->lockForUpdate()->findOrFail($process->id);
            $locked->provider_checked_at = now()->toImmutable();
            $locked->save();
            foreach ($locked->participants as $participant) {
                $state = $signees[(string) $participant->provider_reference] ?? null;
                if (! $participant->isPending() || ! in_array($state, ['signed', 'rejected'], true)) {
                    continue;
                }
                $signed = $state === 'signed';
                $participant->fill(['status' => $signed ? ParticipantStatus::Signed : ParticipantStatus::Declined, 'acted_at' => now()])->save();
                SignatureRequest::query()->where('participant_id', $participant->id)->where('status', RequestStatus::Open->value)->first()
                    ?->fill(['status' => $signed ? RequestStatus::Signed : RequestStatus::Declined])->save();
                if ($signed) {
                    $this->processes->recordSignature($locked, $participant, false);
                }
            }
        });
    }

    /** Ergebnis des Testdienstes: sichtbare Unterschriften und Protokoll, wieder als PDF/A. */
    private function stamped(SignatureProcess $process, WorkFiles $work): string
    {
        $path = $work->path('arbeit.pdf');
        $this->vault->copyTo((string) $process->work_storage_key, $path);
        $marks = [];
        foreach ($process->fields as $field) {
            $signer = $process->participants->firstWhere('id', $field->participant_id);
            if ($signer?->acted_at !== null) {
                $marks[] = new Mark(Mark::STAMP, $field->page_index, $field->x_percent, $field->y_percent, $field->width_percent, $field->height_percent, $signer->display_name, [
                    LocalTime::format($signer->acted_at).' · '.$process->signature_level->label(), 'TEST – ohne Rechtswirkung',
                ]);
            }
        }
        $protocol = $work->write('protokoll.pdf', $this->protocol($process, now()));

        return $this->converter->toPdfA($path, $marks, $work, $protocol);
    }

    /** Signaturprotokoll als PDF (Anhang bzw. eigener Download). */
    public function protocol(SignatureProcess $process, ?\DateTimeInterface $completed = null): string
    {
        $completed ??= $process->completed_at;
        $facts = [
            ['label' => 'Prozess', 'value' => $process->number], ['label' => 'Titel', 'value' => $process->title], ['label' => 'Dokument', 'value' => $process->source_name],
            ['label' => 'Gestartet von', 'value' => $process->senderLabel()],
            ['label' => 'Stufe, Rechtsraum', 'value' => $process->signature_level->label().', '.$process->jurisdiction->label()],
            ['label' => 'Prüfsumme (SHA-256)', 'value' => trim(chunk_split((string) $process->work_sha256, 32, ' '))],
        ];
        if ($completed !== null) {
            $facts[] = ['label' => 'Abgeschlossen', 'value' => LocalTime::format($completed)];
        }
        foreach ($process->participants()->get() as $participant) {
            $done = $participant->acted_at !== null ? ' am '.LocalTime::format($participant->acted_at) : '';
            $facts[] = ['label' => ucfirst($participant->participant_role->label()), 'value' => $participant->display_name.' ('.$participant->email.'): '
                .($participant->participant_role === ParticipantRole::Copy ? 'erhält eine Kopie' : $participant->status->label().$done)];
        }
        $events = array_values($process->events()->get()->map(fn ($event): array => ['time' => LocalTime::format($event->occurred_at, 'd.m.Y H:i:s'), 'text' => $event->text])->all());
        $notes = $process->provider === 'fake' ? ['TEST – ohne Rechtswirkung. Diese Unterschriften stammen vom Testdienst und gelten rechtlich nicht.'] : [];

        return $this->overlay->protocol('Signaturprotokoll', $facts, $events, $notes);
    }

    private function complete(SignatureProcess $process, string $path, WorkFiles $work): void
    {
        $name = FileName::result($process->source_name, '_sign');
        $sha256 = (string) hash_file('sha256', $path);
        $result = $process->result_document_id !== null ? Document::query()->find($process->result_document_id) : null;
        $initiator = $process->initiator;
        if ($process->source_module === null && $initiator !== null && $result === null) {
            $result = $this->documents->create($initiator, $process->document?->folder_id, $path, $name, VersionOrigin::Signature, [
                'status' => DocumentStatus::Signed, 'derived_from_id' => $process->document_id, 'derivation' => Derivation::Signed,
            ]);
        }
        $key = $process->source_module !== null ? $this->vault->put($path) : null;
        $commit = fn (): bool => DB::transaction(function () use ($process, $result, $sha256, $key): bool {
            $locked = SignatureProcess::query()->lockForUpdate()->findOrFail($process->id);
            if (! $locked->isRunning()) {
                return false;
            }
            $locked->fill([
                'status' => ProcessStatus::Completed, 'completed_at' => now(), 'result_document_id' => $result?->id, 'result_storage_key' => $key,
                'result_sha256' => $sha256, 'webhook_token_hash' => null,
            ])->save();
            $original = $locked->document_id !== null ? Document::query()->lockForUpdate()->find($locked->document_id) : null;
            if ($original !== null) {
                $original->status = DocumentStatus::Signed;
                $original->save();
            }
            ProcessLog::add($locked, 'completed', 'Abgeschlossen; Prüfsumme des Ergebnisses '.substr($sha256, 0, 16).'….');
            Callbacks::queue($locked);

            return true;
        });
        $discard = function () use ($key, $result): void {
            $this->vault->delete($key);
            if ($result !== null) {
                $this->documents->delete($result);
            }
        };
        try {
            $done = $commit();
        } catch (Throwable $e) {
            // sonst läge bei jedem neuen Versuch ein weiteres Ergebnis in der Ablage
            $discard();
            throw $e;
        }
        if (! $done) {
            $discard();

            return;
        }
        $process->refresh();
        $this->deliverCopies($process, $path, $name);
        if ($process->seal_after && $result !== null && $initiator !== null) {
            $this->sealResult($process, $result, $initiator);
        }
        $this->notify($process);
    }

    /** Kopie in den Ordner «Unterzeichnet erhalten» der Beteiligten (SG6); die startende Person hat das Original. */
    private function deliverCopies(SignatureProcess $process, string $path, string $name): void
    {
        foreach ($process->participants()->with('user')->get() as $participant) {
            $user = $participant->user;
            if (! $user instanceof User || $user->id === $process->initiator_id) {
                continue;
            }
            try {
                $this->documents->create($user, $this->folders->received($user)->id, $path, $name, VersionOrigin::Signature, [
                    'status' => DocumentStatus::Signed, 'derivation' => Derivation::Received,
                ]);
            } catch (Throwable $e) {
                // eine fehlende Kopie darf den abgeschlossenen Prozess nicht rückgängig machen
                Log::error('sign.process: Kopie nicht abgelegt', ['process' => $process->id, 'exception' => $e::class]);
            }
        }
    }

    private function sealResult(SignatureProcess $process, Document $result, User $initiator): void
    {
        try {
            $this->seals->seal($result, $initiator);
            ProcessLog::add($process, 'sealed', 'Mit dem Siegel der Organisation versehen.');
        } catch (Throwable $e) {
            Log::warning('sign.process: Siegel nicht angebracht', ['process' => $process->id, 'exception' => $e::class]);
            ProcessLog::add($process, 'seal_failed', 'Das Siegel konnte nicht angebracht werden.');
        }
    }

    private function notify(SignatureProcess $process): void
    {
        $addresses = $process->participants()->pluck('email');
        if ($process->initiator !== null) {
            $addresses->push($process->initiator->email);
        }
        foreach ($addresses->unique() as $address) {
            Mail::to($address)->queue(new ProcessFinished($process));
        }
    }
}
