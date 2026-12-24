<?php

namespace App\Modules;

use App\Documents\DocumentService;
use App\Documents\FileInfo;
use App\Documents\FileName;
use App\Documents\WorkFiles;
use App\Enums\ProcessStatus;
use App\Models\SignatureProcess;
use App\Models\User;
use App\Pdf\PdfConverter;
use App\Pdf\PdfInspector;
use App\Processes\ProcessLog;
use App\Processes\ProcessService;
use App\Support\Refused;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Signaturanfrage eines anderen Moduls in einem Aufruf (SGN-F-14); gleicher Schlüssel, gleiche Anfrage, gleiche Antwort. */
final class ModuleRequests
{
    public function __construct(
        private readonly ProcessService $processes,
        private readonly DocumentService $documents,
        private readonly PdfConverter $converter,
        private readonly PdfInspector $inspector,
    ) {}

    /**
     * @param  array<string, mixed>  $data  geprüfte Angaben
     * @return array{0: SignatureProcess, 1: bool} Prozess und ob er neu ist
     */
    public function create(string $organizationId, string $module, string $idempotencyKey, array $data, string $fingerprint): array
    {
        $known = $this->known($organizationId, $module, $idempotencyKey, $fingerprint);
        if ($known !== null) {
            return [$known, false];
        }
        if (isset($data['callback_url']) && (! Callbacks::allowed((string) $data['callback_url']) || Callbacks::keys($module) === [])) {
            throw new Refused('callback_not_allowed', 'Die Rückmeldeadresse ist für dieses Modul nicht freigegeben.', 422);
        }
        $bytes = base64_decode((string) $data['file_base64'], true);
        if ($bytes === false) {
            throw new Refused('invalid_file', 'file_base64 ist nicht lesbar.', 422);
        }
        $name = FileName::clean((string) $data['file_name']);
        try {
            return WorkFiles::run(function (WorkFiles $work) use ($organizationId, $module, $idempotencyKey, $data, $fingerprint, $bytes, $name): array {
                $file = $work->write('eingang', $bytes);
                $this->documents->accept($file, $name);
                $pdf = $this->converter->toPdf($file, FileInfo::detect($file, $name)->type, FileName::extension($name), $work);
                $placeholders = $this->inspector->placeholders($pdf, $work);
                $ready = $this->converter->toPdfA($pdf, [], $work, null, true);
                $process = DB::transaction(function () use ($organizationId, $module, $idempotencyKey, $data, $fingerprint, $name): SignatureProcess {
                    $process = $this->processes->numbered(new SignatureProcess([
                        'organization_id' => $organizationId, 'source_name' => $name, 'title' => $data['title'], 'status' => ProcessStatus::Draft,
                        'signing_order' => $data['signing_order'] ?? 'sequential', 'signature_level' => $data['signature_level'] ?? 'advanced', 'jurisdiction' => $data['jurisdiction'] ?? 'zertes',
                        'message' => $data['message'] ?? null, 'due_on' => $data['due_on'] ?? null, 'reminder_days' => $data['reminder_days'] ?? null,
                        'source_module' => $module, 'source_reference' => $data['source_reference'] ?? null, 'sender_label' => $data['sender_label'] ?? null,
                        'callback_url' => $data['callback_url'] ?? null, 'idempotency_key' => $idempotencyKey, 'request_fingerprint' => $fingerprint,
                    ]));
                    ProcessLog::add($process, 'created', 'Anfrage aus dem Modul «'.$module.'».');

                    return $process;
                });
                try {
                    $this->processes->storeWork($process, $ready, $work, null, true);
                    $this->processes->replaceParticipants($process, $this->people($data['participants']));
                    isset($data['fields']) ? $this->processes->replaceFields($process, $data['fields']) : $this->processes->placeFields($process, $placeholders);
                    $this->processes->send($process);
                } catch (\Throwable $e) {
                    // nichts Halbes zurücklassen: Das Modul kann mit demselben Schlüssel nochmals senden
                    $this->processes->delete($process->refresh());
                    throw $e;
                }

                return [$process->refresh(), true];
            });
        } catch (UniqueConstraintViolationException $e) {
            return [$this->known($organizationId, $module, $idempotencyKey, $fingerprint) ?? throw $e, false];
        }
    }

    private function known(string $organizationId, string $module, string $key, string $fingerprint): ?SignatureProcess
    {
        $process = SignatureProcess::query()->where('organization_id', $organizationId)->where('source_module', $module)->where('idempotency_key', $key)->first();
        if ($process !== null && ! hash_equals((string) $process->request_fingerprint, $fingerprint)) {
            throw new Refused('idempotency_key_reused', 'Dieser Idempotency-Key gehört zu einer anderen Anfrage.');
        }

        return $process;
    }

    /**
     * Personen über die ID der Plattform oder die E-Mail-Adresse finden.
     *
     * @param  list<array<string, mixed>>  $people
     * @return list<array{user_id: string|null, display_name: string|null, email: string|null, participant_role: string}>
     */
    private function people(array $people): array
    {
        return array_map(function (array $person): array {
            $user = isset($person['platform_id']) ? User::query()->where('platform_id', $person['platform_id'])->first() : null;

            return ['user_id' => $user?->id, 'display_name' => $person['display_name'] ?? null, 'email' => $person['email'] ?? null, 'participant_role' => (string) ($person['participant_role'] ?? 'signer')];
        }, $people);
    }
}
