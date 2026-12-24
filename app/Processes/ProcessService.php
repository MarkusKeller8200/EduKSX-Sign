<?php

namespace App\Processes;

use App\Documents\DocumentService;
use App\Documents\FileVault;
use App\Documents\WorkFiles;
use App\Enums\DocumentStatus;
use App\Enums\ParticipantRole;
use App\Enums\ParticipantStatus;
use App\Enums\ProcessStatus;
use App\Enums\RequestStatus;
use App\Enums\SignatureLevel;
use App\Enums\SigningOrder;
use App\Jobs\ContinueProcess;
use App\Mail\SignatureReminder;
use App\Mail\SignatureRequested;
use App\Models\Document;
use App\Models\Signature;
use App\Models\SignatureProcess;
use App\Models\SignatureProcessParticipant;
use App\Models\SignatureRequest;
use App\Models\SigningPreference;
use App\Models\User;
use App\Modules\Callbacks;
use App\Pdf\PdfInspector;
use App\Signature\SignatureException;
use App\Signature\SignatureService;
use App\Support\Drivers;
use App\Support\LocalTime;
use App\Support\Refused;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Signaturprozess vom Entwurf bis zum Abschluss (SGN-F-06 bis SGN-F-11). Jeder Schritt sperrt zuerst den Prozess in der
 * Datenbank; gleichzeitige Unterschriften, ein Rückzug und Meldungen des Signaturdienstes kommen so nacheinander.
 *
 * Aufwendiges (Dienst aufrufen, Ergebnis erstellen) erledigt der Auftrag {@see ContinueProcess} im Hintergrund.
 */
final class ProcessService
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly FileVault $vault,
        private readonly PdfInspector $inspector,
    ) {}

    /** Entwurf aus einem Dokument der eigenen Ablage; wandelt sofort in PDF/A um (Assistent Schritt 1). */
    public function draft(User $initiator, Document $document): SignatureProcess
    {
        if ($document->isLocked()) {
            throw Refused::locked();
        }
        $preference = SigningPreference::query()->where('user_id', $initiator->id)->first();
        $levels = Drivers::signatureLevels();
        $level = $preference !== null ? $preference->signature_level->value : SignatureLevel::Advanced->value;
        $process = DB::transaction(function () use ($initiator, $document, $preference, $levels, $level): SignatureProcess {
            $process = $this->numbered(new SignatureProcess([
                'organization_id' => $initiator->organization_id, 'initiator_id' => $initiator->id, 'document_id' => $document->id,
                'source_name' => $document->name, 'title' => pathinfo($document->name, PATHINFO_FILENAME),
                'status' => ProcessStatus::Draft, 'signing_order' => SigningOrder::Sequential,
                'signature_level' => $levels === [] || in_array($level, $levels, true) ? $level : $levels[0],
                'jurisdiction' => $preference->jurisdiction->value ?? 'zertes',
            ]));
            ProcessLog::add($process, 'created', 'Entwurf angelegt.');

            return $process;
        });
        try {
            $this->prepare($process, $document, false);
        } catch (\Throwable $e) {
            $process->delete();
            throw $e;
        }

        return $process->refresh();
    }

    /** Arbeitsfassung (PDF/A) erstellen: genau diese Fassung sehen und unterschreiben die Beteiligten. */
    private function prepare(SignatureProcess $process, Document $document, bool $hidePlaceholders): void
    {
        WorkFiles::run(function (WorkFiles $work) use ($process, $document, $hidePlaceholders): void {
            $path = $this->documents->pdfA($document, $work, $hidePlaceholders);
            $this->storeWork($process, $path, $work, $document->lock_version, $hidePlaceholders);
        });
    }

    public function storeWork(SignatureProcess $process, string $path, WorkFiles $work, ?int $sourceVersion, bool $hidden): void
    {
        $old = $process->work_storage_key;
        $process->fill([
            'work_storage_key' => $this->vault->put($path), 'work_sha256' => hash_file('sha256', $path),
            'work_page_count' => $this->inspector->inspect($path, $work)->pageCount(), 'source_lock_version' => $sourceVersion,
        ]);
        if (! $hidden) {
            $process->has_placeholders = $this->inspector->placeholders($path, $work) !== [];
        }
        $process->save();
        $this->vault->delete($old);
    }

    /**
     * Angaben des Assistenten speichern. Personen und Felder kommen immer vollständig.
     *
     * @param  array<string, mixed>  $values
     * @param  list<array{user_id?: string|null, display_name?: string|null, email?: string|null, participant_role: string}>|null  $participants
     * @param  list<array{participant: int, page_index: int, x_percent: float, y_percent: float, width_percent: float, height_percent: float, placeholder?: string|null}>|null  $fields
     */
    public function update(SignatureProcess $process, array $values, ?array $participants, ?array $fields): SignatureProcess
    {
        return DB::transaction(function () use ($process, $values, $participants, $fields): SignatureProcess {
            $locked = $this->lock($process);
            $locked->assertLockVersion($process->lock_version);
            $this->assertDraft($locked);
            $locked->fill($values);
            if ($participants !== null) {
                $this->replaceParticipants($locked, $participants);
                $fields ??= [];
            }
            if ($fields !== null) {
                $this->replaceFields($locked, $fields);
            }
            // auch wenn sich nur Personen oder Felder ändern: neuer Bearbeitungsstand
            $locked->setAttribute('updated_at', now()->addSecond());
            $locked->save();

            return $locked->refresh();
        });
    }

    /** @param  list<array{user_id?: string|null, display_name?: string|null, email?: string|null, participant_role: string}>  $participants */
    public function replaceParticipants(SignatureProcess $process, array $participants): void
    {
        foreach ($process->participants()->get() as $old) {
            $old->delete();
        }
        $seen = [];
        foreach ($participants as $index => $entry) {
            $user = isset($entry['user_id']) ? User::query()->find($entry['user_id']) : null;
            $email = mb_strtolower(trim((string) ($user->email ?? $entry['email'] ?? '')));
            $user ??= User::query()->where('email', $email)->first();
            if ($user !== null && ! $user->isActive()) {
                throw new Refused('person_inactive', $user->name.' hat kein aktives Konto.', 422);
            }
            if ($user === null && ! config('sign.signature.external_signers')) {
                throw new Refused('external_not_allowed', 'Personen ohne Konto können noch nicht unterschreiben.', 422);
            }
            if ($email === '' || isset($seen[$email])) {
                throw new Refused('person_twice', 'Jede Person darf nur einmal vorkommen.', 422);
            }
            $seen[$email] = true;
            $process->participants()->create([
                'organization_id' => $process->organization_id, 'position' => $index + 1, 'user_id' => $user?->id,
                'display_name' => $user->name ?? trim((string) ($entry['display_name'] ?? '')) ?: $email, 'email' => $email,
                'participant_role' => $entry['participant_role'], 'status' => ParticipantStatus::Open,
            ]);
        }
    }

    /** @param  list<array{participant: int, page_index: int, x_percent: float, y_percent: float, width_percent: float, height_percent: float, placeholder?: string|null}>  $fields */
    public function replaceFields(SignatureProcess $process, array $fields): void
    {
        foreach ($process->fields()->get() as $old) {
            $old->delete();
        }
        $participants = $process->participants()->get()->keyBy('position');
        foreach ($fields as $field) {
            $participant = $participants->get($field['participant']);
            if ($participant === null || $participant->participant_role !== ParticipantRole::Signer) {
                throw new Refused('field_without_signer', 'Ein Feld gehört zu keiner unterschreibenden Person.', 422);
            }
            if ($field['page_index'] >= (int) $process->work_page_count || $field['x_percent'] + $field['width_percent'] > 100.5 || $field['y_percent'] + $field['height_percent'] > 100.5) {
                throw new Refused('field_outside', 'Ein Unterschriftsfeld liegt ausserhalb des Dokuments.', 422);
            }
            unset($field['participant']);
            $process->fields()->create([...$field, 'organization_id' => $process->organization_id, 'participant_id' => $participant->id]);
        }
    }

    /** Platzhalter «#sign#n#» suchen und Felder für die n-te unterschreibende Person setzen (SGN-F-08). */
    public function detectPlaceholders(SignatureProcess $process): int
    {
        $found = WorkFiles::run(function (WorkFiles $work) use ($process): array {
            $path = $work->path('arbeit.pdf');
            $this->vault->copyTo((string) $process->work_storage_key, $path);

            return $this->inspector->placeholders($path, $work);
        });

        return DB::transaction(function () use ($process, $found): int {
            $locked = $this->lock($process);
            $this->assertDraft($locked);

            return $this->placeFields($locked, $found);
        });
    }

    /** @param  list<array{number: int, text: string, page_index: int, x_percent: float, y_percent: float, width_percent: float, height_percent: float}>  $found */
    public function placeFields(SignatureProcess $process, array $found): int
    {
        $signers = $process->participants()->get()->where('participant_role', ParticipantRole::Signer)->values();
        foreach ($process->fields()->whereNotNull('placeholder')->get() as $old) {
            $old->delete();
        }
        $count = 0;
        foreach ($found as $place) {
            $signer = $signers->get($place['number'] - 1);
            if ($signer === null) {
                continue;
            }
            // Feld in üblicher Grösse, das am Rand nicht aus der Seite läuft
            [$width, $height] = [30.0, 6.5];
            $process->fields()->create([
                'organization_id' => $process->organization_id, 'participant_id' => $signer->id, 'page_index' => $place['page_index'],
                'x_percent' => min($place['x_percent'], 100 - $width), 'y_percent' => max(0, min($place['y_percent'] + $place['height_percent'] / 2 - $height / 2, 100 - $height)),
                'width_percent' => $width, 'height_percent' => $height, 'placeholder' => $place['text'],
            ]);
            $count++;
        }

        return $count;
    }

    /** Prozess senden: prüfen, Dokument sperren, erste Personen benachrichtigen. */
    public function send(SignatureProcess $process): SignatureProcess
    {
        $document = $process->document;
        if ($process->status === ProcessStatus::Draft && $document !== null && ($process->has_placeholders || $process->source_lock_version !== $document->lock_version)) {
            $pages = $process->work_page_count;
            $this->prepare($process, $document, true);
            if ($process->work_page_count !== $pages) {
                throw new Refused('document_changed', 'Das Dokument hat jetzt eine andere Seitenzahl. Bitte die Unterschriftsfelder prüfen und nochmals senden.');
            }
        }
        DB::transaction(function () use ($process): void {
            $locked = $this->lock($process);
            $this->assertDraft($locked);
            $this->assertComplete($locked);
            $document = Document::query()->lockForUpdate()->find($locked->document_id);
            if ($locked->source_module === null) {
                if ($document === null) {
                    throw new Refused('document_missing', 'Das Dokument gibt es nicht mehr.');
                }
                if ($document->isLocked()) {
                    throw Refused::locked();
                }
                if ($document->lock_version !== $locked->source_lock_version) {
                    throw new Refused('document_changed', 'Das Dokument wurde gerade geändert. Bitte nochmals senden.');
                }
                $document->status = DocumentStatus::InSigning;
                $document->save();
            }
            $locked->fill(['status' => ProcessStatus::Running, 'sent_at' => now(), 'provider' => Drivers::signature()]);
            $locked->save();
            ProcessLog::add($locked, 'sent', 'Gesendet von '.$locked->senderLabel().'.');
            $this->advance($locked);
        });

        return $process->refresh();
    }

    private function assertComplete(SignatureProcess $process): void
    {
        if (Drivers::signature() === 'off') {
            throw new Refused('signature_off', 'Es ist noch kein Signaturdienst eingerichtet. Der Entwurf bleibt gespeichert.', 503);
        }
        if (! in_array($process->signature_level->value, Drivers::signatureLevels(), true)) {
            throw new Refused('level_unavailable', 'Der Signaturdienst bietet diese Stufe nicht an.', 422);
        }
        if (Drivers::signature() === 'connectors' && $this->vault->size((string) $process->work_storage_key) > SignatureService::MAX_BYTES) {
            throw new Refused('document_too_large', 'Das Dokument ist für den Signaturdienst zu gross (höchstens 40 MB).', 422);
        }
        $signers = $process->participants()->get()->where('participant_role', ParticipantRole::Signer);
        if ($signers->isEmpty()) {
            throw new Refused('no_signer', 'Mindestens eine Person muss unterschreiben.', 422);
        }
        if ($process->due_on !== null && $process->due_on->toDateString() < LocalTime::today()->toDateString()) {
            throw new Refused('due_in_past', 'Die Frist liegt in der Vergangenheit.', 422);
        }
        $fields = $process->fields()->get();
        foreach ($signers as $signer) {
            $count = $fields->where('participant_id', $signer->id)->count();
            if ($count === 0) {
                throw new Refused('field_missing', 'Für '.$signer->display_name.' fehlt noch ein Unterschriftsfeld.', 422);
            }
            if ($count > 1 && Drivers::signature() === 'connectors') {
                throw new Refused('one_field_only', 'Der Signaturdienst erlaubt nur ein Unterschriftsfeld je Person.', 422);
            }
        }
        // Personen des Kontos zuerst wieder prüfen: zwischen Entwurf und Senden kann ein Konto gesperrt worden sein
        foreach ($process->participants()->with('user')->get() as $participant) {
            if ($participant->user_id !== null && $participant->user?->isActive() !== true) {
                throw new Refused('person_inactive', $participant->display_name.' hat kein aktives Konto mehr.', 422);
            }
        }
    }

    /** Nächste Personen benachrichtigen oder den Prozess im Hintergrund weiterführen. Nur mit gesperrtem Prozess aufrufen. */
    private function advance(SignatureProcess $process): void
    {
        $pending = $process->participants()->get()->filter->isPending();
        if ($process->provider === 'connectors') {
            // Genehmigen geschieht in EduKSX-Sign, vor dem Versand an den Signaturdienst
            $approvers = $pending->where('participant_role', ParticipantRole::Approver);
            if ($approvers->isEmpty()) {
                ContinueProcess::dispatch($process->id, $process->organization_id)->afterCommit();

                return;
            }
            $pending = $approvers;
        }
        if ($pending->isEmpty()) {
            ContinueProcess::dispatch($process->id, $process->organization_id)->afterCommit();

            return;
        }
        $next = $process->signing_order === SigningOrder::Sequential ? $pending->take(1) : $pending;
        $this->invite($process, $next->where('status', ParticipantStatus::Open));
    }

    /** @param  Collection<int, SignatureProcessParticipant>  $participants */
    public function invite(SignatureProcess $process, Collection $participants, bool $mail = true): void
    {
        foreach ($participants as $participant) {
            $participant->status = ParticipantStatus::Notified;
            $participant->save();
            if ($participant->user_id !== null) {
                (new SignatureRequest([
                    'organization_id' => $process->organization_id, 'user_id' => $participant->user_id, 'signature_process_id' => $process->id,
                    'participant_id' => $participant->id, 'status' => RequestStatus::Open, 'received_at' => now(),
                ]))->save();
            }
            if ($mail) {
                Mail::to($participant->email)->queue((new SignatureRequested($process, $participant))->afterCommit());
            }
            ProcessLog::add($process, 'notified', $participant->display_name.' benachrichtigt.');
        }
    }

    /** Unterschreiben (Testdienst) oder genehmigen; die Prüfung des Codes geschieht vorher in RequestService. */
    public function act(SignatureRequest $request): void
    {
        DB::transaction(function () use ($request): void {
            [$process, $participant] = $this->openRequest($request);
            $signs = $participant->participant_role === ParticipantRole::Signer;
            if ($signs && $process->provider !== 'fake') {
                throw new Refused('sign_at_provider', 'Unterschrieben wird beim Signaturdienst. Der Link steht in der E-Mail.');
            }
            $participant->fill(['status' => $signs ? ParticipantStatus::Signed : ParticipantStatus::Approved, 'acted_at' => now()])->save();
            $request->fill(['status' => $signs ? RequestStatus::Signed : RequestStatus::Approved, 'code_hash' => null, 'code_expires_at' => null])->save();
            if ($signs) {
                $this->recordSignature($process, $participant, true);
            } else {
                ProcessLog::add($process, 'approved', $participant->display_name.' hat genehmigt.');
            }
            $this->advance($process);
        });
    }

    public function recordSignature(SignatureProcess $process, SignatureProcessParticipant $participant, bool $test): void
    {
        (new Signature([
            'organization_id' => $process->organization_id, 'signature_process_id' => $process->id, 'participant_id' => $participant->id,
            'signer_name' => $participant->display_name, 'signature_level' => $process->signature_level, 'jurisdiction' => $process->jurisdiction,
            'provider' => (string) $process->provider, 'is_test' => $test, 'signed_at' => $participant->acted_at ?? now(), 'content_sha256' => (string) $process->work_sha256,
        ]))->save();
        ProcessLog::add($process, 'signed', $participant->display_name.' hat unterschrieben.');
    }

    public function decline(SignatureRequest $request, string $reason): void
    {
        $cancelAtProvider = DB::transaction(function () use ($request, $reason): ?SignatureProcess {
            [$process, $participant] = $this->openRequest($request);
            $participant->fill(['status' => ParticipantStatus::Declined, 'acted_at' => now(), 'decline_reason' => $reason])->save();
            $request->fill(['status' => RequestStatus::Declined, 'code_hash' => null, 'code_expires_at' => null])->save();
            ProcessLog::add($process, 'declined', $participant->display_name.' hat abgelehnt: '.$reason);
            $this->close($process, ProcessStatus::Declined);

            return $process->provider_reference !== null ? $process : null;
        });
        $this->cancelAtProvider($cancelAtProvider);
    }

    public function withdraw(SignatureProcess $process): SignatureProcess
    {
        DB::transaction(function () use ($process): void {
            $locked = $this->lock($process);
            $locked->assertLockVersion($process->lock_version);
            if (! $locked->isRunning()) {
                throw new Refused('not_running', 'Zurückziehen geht nur, solange der Prozess läuft.');
            }
            if ($locked->participants()->get()->filter->isPending()->isEmpty()) {
                throw new Refused('already_signed', 'Alle haben schon unterschrieben; der Prozess wird gerade abgeschlossen.');
            }
            ProcessLog::add($locked, 'withdrawn', 'Zurückgezogen von '.$locked->senderLabel().'.');
            $this->close($locked, ProcessStatus::Withdrawn);
        });
        $process->refresh();
        $this->cancelAtProvider($process->provider_reference !== null ? $process : null);

        return $process;
    }

    /** Prozess ohne Ergebnis beenden: Dokument wieder bearbeitbar, offene Anfragen schliessen, Modul benachrichtigen. */
    public function close(SignatureProcess $process, ProcessStatus $status, ?string $failure = null): void
    {
        $process->fill(['status' => $status, 'completed_at' => now(), 'failure_code' => $failure, 'webhook_token_hash' => null])->save();
        $requestStatus = $status === ProcessStatus::Expired ? RequestStatus::Expired : RequestStatus::Withdrawn;
        foreach (SignatureRequest::query()->where('signature_process_id', $process->id)->where('status', RequestStatus::Open->value)->get() as $open) {
            $open->fill(['status' => $requestStatus, 'code_hash' => null, 'code_expires_at' => null])->save();
        }
        $document = $process->document_id !== null ? Document::query()->lockForUpdate()->find($process->document_id) : null;
        if ($document !== null && $document->status === DocumentStatus::InSigning) {
            $document->status = DocumentStatus::Editable;
            $document->save();
        }
        Callbacks::queue($process);
    }

    private function cancelAtProvider(?SignatureProcess $process): void
    {
        if ($process === null) {
            return;
        }
        try {
            app(SignatureService::class)->withdraw((string) $process->provider_reference);
            app(SignatureService::class)->delete((string) $process->provider_reference);
        } catch (SignatureException $e) {
            Log::warning('sign.process: Rückzug oder Löschen beim Signaturdienst nicht möglich', ['process' => $process->id, 'failure' => $e->errorCode]);
        }
    }

    /**
     * Offene Personen erinnern, höchstens einmal je Tag. Gibt die Zahl der Erinnerungen zurück. Liegt das Dokument beim
     * Signaturdienst, verschickt er die Erinnerung mit dem Link; geht das nicht, erinnert EduKSX-Sign selbst.
     */
    public function remind(SignatureProcess $process): int
    {
        [$locked, $open] = DB::transaction(function () use ($process): array {
            $locked = $this->lock($process);
            if (! $locked->isRunning()) {
                throw new Refused('not_running', 'Erinnern geht nur, solange der Prozess läuft.');
            }
            if ($locked->reminded_at !== null && $locked->reminded_at->greaterThan(now()->subDay())) {
                throw new Refused('reminded_today', 'In den letzten 24 Stunden ging schon eine Erinnerung hinaus.');
            }
            $open = $locked->participants()->get()->where('status', ParticipantStatus::Notified);
            $locked->reminded_at = now()->toImmutable();
            $locked->save();
            ProcessLog::add($locked, 'reminded', 'Erinnerung an '.$open->pluck('display_name')->implode(', ').'.');

            return [$locked, $open];
        });
        if ($open->isNotEmpty() && ! $this->remindAtProvider($locked)) {
            foreach ($open as $participant) {
                Mail::to($participant->email)->queue(new SignatureReminder($locked, $participant));
            }
        }

        return $open->count();
    }

    private function remindAtProvider(SignatureProcess $process): bool
    {
        if ($process->provider_reference === null) {
            return false;
        }
        try {
            app(SignatureService::class)->remind($process->provider_reference);

            return true;
        } catch (SignatureException $e) {
            Log::warning('sign.process: Erinnerung beim Signaturdienst nicht möglich', ['process' => $process->id, 'failure' => $e->errorCode]);

            return false;
        }
    }

    /** Entwurf oder beendeten Prozess löschen; laufende zuerst zurückziehen. */
    public function delete(SignatureProcess $process): void
    {
        $keys = DB::transaction(function () use ($process): array {
            $locked = $this->lock($process);
            if ($locked->isRunning()) {
                throw new Refused('still_running', 'Bitte den laufenden Prozess zuerst zurückziehen.');
            }
            $keys = [$locked->work_storage_key, $locked->result_storage_key];
            $locked->delete();

            return $keys;
        });
        array_map($this->vault->delete(...), $keys);
    }

    /** @return array{0: SignatureProcess, 1: SignatureProcessParticipant} */
    private function openRequest(SignatureRequest $request): array
    {
        $process = $this->lock($request->process);
        $request->refresh();
        $participant = $request->participant;
        if ($request->status !== RequestStatus::Open || ! $process->isRunning() || ! $participant->isPending()) {
            throw new Refused('request_closed', 'Diese Anfrage ist schon erledigt.');
        }

        return [$process, $participant];
    }

    private function lock(SignatureProcess $process): SignatureProcess
    {
        return SignatureProcess::query()->lockForUpdate()->findOrFail($process->id);
    }

    private function assertDraft(SignatureProcess $process): void
    {
        if ($process->status !== ProcessStatus::Draft) {
            throw new Refused('not_a_draft', 'Der Prozess ist schon gesendet und lässt sich nicht mehr ändern.');
        }
    }

    /** Nummer «S-2026-0001» vergeben; die Sperre auf dem letzten Eintrag verhindert doppelte Nummern. */
    public function numbered(SignatureProcess $process): SignatureProcess
    {
        $prefix = 'S-'.LocalTime::today()->format('Y').'-';
        if (DB::getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [$process->organization_id.$prefix]);
        }
        $last = SignatureProcess::query()->where('organization_id', $process->organization_id)->where('number', 'like', $prefix.'%')
            ->orderByRaw('length(number) desc')->orderByDesc('number')->value('number');
        $process->number = $prefix.str_pad((string) (1 + (int) substr((string) $last, strlen($prefix))), 4, '0', STR_PAD_LEFT);
        $process->save();

        return $process;
    }
}
