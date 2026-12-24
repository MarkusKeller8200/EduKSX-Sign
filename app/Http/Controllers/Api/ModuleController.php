<?php

namespace App\Http\Controllers\Api;

use App\Documents\FileVault;
use App\Documents\WorkFiles;
use App\Enums\Jurisdiction;
use App\Enums\SealLevel;
use App\Http\FileResponse;
use App\Http\Present;
use App\Models\SignatureProcess;
use App\Modules\ModuleRequests;
use App\Processes\ProcessService;
use App\Seals\SealService;
use App\Support\Refused;
use EduKSX\Core\OrganizationContext;
use EduKSX\Core\Problem\ProblemException;
use EduKSX\Core\Service\ServiceAccounts;
use EduKSX\Core\Service\ServiceCaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Schnittstelle für andere Module mit Dienst-Token (SGN-F-14). Jedes Modul sieht nur seine eigenen Prozesse. */
final class ModuleController
{
    public function store(Request $request, ModuleRequests $modules): JsonResponse
    {
        [$organization, $module] = $this->caller($request);
        $key = trim((string) $request->header('Idempotency-Key', (string) $request->input('idempotency_key')));
        if ($key === '' || strlen($key) > 200) {
            throw ProblemException::common(422, 'idempotency_key_missing', 'Der Kopf Idempotency-Key fehlt (höchstens 200 Zeichen).');
        }
        $limit = (int) ceil((int) config('sign.files.max_bytes') * 4 / 3) + 4;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'file_name' => ['required', 'string', 'max:150'], 'file_base64' => ['required', 'string', 'max:'.$limit],
            'source_reference' => ['nullable', 'string', 'max:200'], 'sender_label' => ['nullable', 'string', 'max:120'], 'callback_url' => ['nullable', 'url:https,http', 'max:500'],
            ...ProcessController::rules(), 'participants' => ['required', 'array', 'min:1', 'max:30'],
        ]);
        $data['participants'] = array_values($data['participants']);
        [$process, $new] = $modules->create($organization, $module, $key, $data, hash('sha256', (string) json_encode($data)));

        return $this->json($process, $new ? 201 : 200);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->json($this->process($request, $id));
    }

    public function result(Request $request, string $id, FileVault $vault): Response
    {
        $process = $this->process($request, $id);
        if ($process->result_storage_key === null) {
            throw new Refused('no_result', 'Es gibt (noch) kein Ergebnis zu diesem Prozess.', 404);
        }
        $response = FileResponse::vault($vault, $process->result_storage_key, 'Ergebnis.pdf', 'application/pdf', false);
        $response->headers->set('X-Sha256', (string) $process->result_sha256);

        return $response;
    }

    public function withdraw(Request $request, string $id, ProcessService $processes): JsonResponse
    {
        return $this->json($processes->withdraw($this->process($request, $id)));
    }

    public function seal(Request $request, SealService $seals): Response
    {
        [$organization, $module] = $this->caller($request);
        $data = $request->validate(['file' => ['required', 'file'], ...SealController::rules()]);
        $file = $request->file('file');
        abort_if($file === null || is_array($file), 422);

        return WorkFiles::run(fn (WorkFiles $work): Response => FileResponse::bytes((string) file_get_contents($seals->sealForModule(
            $organization, $module, $file->getPathname(), $file->getClientOriginalName(), SealLevel::from($data['seal_level'] ?? 'advanced'), Jurisdiction::from($data['jurisdiction'] ?? 'zertes'), (bool) ($data['is_visible'] ?? true), $work,
        )), 'Versiegelt.pdf', 'application/pdf'));
    }

    private function process(Request $request, string $id): SignatureProcess
    {
        [$organization, $module] = $this->caller($request);
        abort_unless(Str::isUuid($id), 404);

        return SignatureProcess::query()->with(['participants', 'events', 'fields'])->where('organization_id', $organization)->where('source_module', $module)->findOrFail($id);
    }

    /**
     * Organisation und Modul des Dienst-Tokens. Das Modul ist der Name des Servicekontos (bei Ident die Kennung).
     *
     * @return array{0: string, 1: string}
     */
    private function caller(Request $request): array
    {
        $caller = $request->attributes->get(ServiceCaller::ATTRIBUTE);
        if (! $caller instanceof ServiceCaller || $caller->organizationId === null || $caller->organizationId !== (string) config('sign.organization_id')) {
            throw ProblemException::common(403, 'organization_missing', 'Dieses Dienst-Token gilt nicht für diese Organisation.');
        }
        OrganizationContext::set($caller->organizationId);
        $name = $caller->kind === ServiceCaller::ACCOUNT ? (string) ServiceAccounts::accountModel()::query()->whereKey($caller->id)->value('name') : $caller->id;
        $module = Str::limit(Str::slug($name), 40, '');
        if ($module === '') {
            throw ProblemException::common(403, 'module_unknown', 'Das Servicekonto hat keinen gültigen Namen.');
        }

        return [$caller->organizationId, $module];
    }

    private function json(SignatureProcess $process, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => Present::process($process->load(['participants', 'fields', 'events']), true)], $status, ['Cache-Control' => 'private, no-store']);
    }
}
