<?php

namespace App\Http\Controllers\Api;

use App\Documents\FileVault;
use App\Enums\Jurisdiction;
use App\Enums\ParticipantRole;
use App\Enums\ProcessStatus;
use App\Enums\SignatureLevel;
use App\Enums\SigningOrder;
use App\Http\FileResponse;
use App\Http\Present;
use App\Models\SignatureProcess;
use App\Models\User;
use App\Processes\ProcessFinisher;
use App\Processes\ProcessService;
use App\Support\LocalTime;
use App\Support\Refused;
use EduKSX\Core\Http\CursorPagination;
use EduKSX\Core\Http\ETag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Signaturprozesse der angemeldeten Person. */
final class ProcessController extends ApiController
{
    public function __construct(private readonly ProcessService $processes) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate(['status' => ['nullable', Rule::in(ProcessStatus::values())]]);
        $query = SignatureProcess::query()->with(['participants', 'initiator'])->where('initiator_id', $this->user($request)->id)->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v));

        return $this->json(CursorPagination::paginate($query, $request, ['created_at', 'number', 'title'], '-created_at', fn (SignatureProcess $p) => Present::process($p)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['document_id' => ['required', 'uuid']]);
        $process = $this->processes->draft($this->user($request), $this->document($request, $data['document_id']));

        return $this->withETag(Present::process($process, true), $process, 201)->withHeaders(['Location' => '/api/v1/org/signature-processes/'.$process->id]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $process = $this->process($request, $id);

        return $this->withETag(Present::process($process, true), $process);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $process = $this->process($request, $id);
        ETag::requireMatch($request, $process);
        $data = $request->validate(['title' => ['sometimes', 'required', 'string', 'max:200'], 'seal_after' => ['sometimes', 'boolean'], ...self::rules()]);
        if (($data['seal_after'] ?? false) && ! $this->user($request)->can('seals.write')) {
            throw new Refused('seal_not_allowed', 'Zum Versiegeln fehlt das Recht.', 403);
        }
        $values = array_intersect_key($data, array_flip(['title', 'signing_order', 'signature_level', 'jurisdiction', 'message', 'due_on', 'reminder_days', 'seal_after']));
        $process = $this->processes->update($process, $values, isset($data['participants']) ? array_values($data['participants']) : null, isset($data['fields']) ? array_values($data['fields']) : null);

        return $this->withETag(Present::process($process, true), $process);
    }

    /** @return array<string, list<mixed>> gemeinsame Regeln für den Assistenten und die Anfragen der Module */
    public static function rules(): array
    {
        return [
            'signing_order' => ['sometimes', Rule::in(SigningOrder::values())], 'signature_level' => ['sometimes', Rule::in(SignatureLevel::values())], 'jurisdiction' => ['sometimes', Rule::in(Jurisdiction::values())],
            'message' => ['sometimes', 'nullable', 'string', 'max:2000'], 'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::today()->toDateString()], 'reminder_days' => ['sometimes', 'nullable', 'integer', 'between:1,30'],
            'participants' => ['sometimes', 'array', 'max:30'],
            'participants.*.user_id' => ['nullable', 'uuid'], 'participants.*.platform_id' => ['nullable', 'uuid'],
            'participants.*.email' => ['nullable', 'email:rfc', 'max:254'], 'participants.*.display_name' => ['nullable', 'string', 'max:120'],
            'participants.*.participant_role' => ['required', Rule::in(ParticipantRole::values())],
            'fields' => ['sometimes', 'array', 'max:200'],
            'fields.*.participant' => ['required', 'integer', 'min:1'], 'fields.*.page_index' => ['required', 'integer', 'min:0'],
            'fields.*.x_percent' => ['required', 'numeric', 'between:0,100'], 'fields.*.y_percent' => ['required', 'numeric', 'between:0,100'],
            'fields.*.width_percent' => ['required', 'numeric', 'between:3,100'], 'fields.*.height_percent' => ['required', 'numeric', 'between:1.5,100'],
            'fields.*.placeholder' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $process = $this->process($request, $id);
        ETag::requireMatch($request, $process);
        $this->processes->delete($process);

        return $this->none();
    }

    public function placeholders(Request $request, string $id): JsonResponse
    {
        $process = $this->process($request, $id);
        $count = $this->processes->detectPlaceholders($process);
        $process = $this->process($request, $id);

        return $this->withETag(Present::process($process, true) + ['placed' => $count], $process);
    }

    public function send(Request $request, string $id): JsonResponse
    {
        $process = $this->process($request, $id);
        ETag::requireMatch($request, $process);
        $process = $this->processes->send($process);

        return $this->withETag(Present::process($process->load(['participants', 'fields', 'events']), true), $process);
    }

    public function remind(Request $request, string $id): JsonResponse
    {
        return $this->json(['data' => ['reminded' => $this->processes->remind($this->process($request, $id))]]);
    }

    public function withdraw(Request $request, string $id): JsonResponse
    {
        $process = $this->process($request, $id);
        ETag::requireMatch($request, $process);
        $process = $this->processes->withdraw($process);

        return $this->withETag(Present::process($process->load(['participants', 'fields', 'events']), true), $process);
    }

    /** Arbeitsfassung zum Platzieren der Felder und Lesen. */
    public function work(Request $request, string $id, FileVault $vault): Response
    {
        $process = $this->process($request, $id);
        abort_if($process->work_storage_key === null, 404);

        return FileResponse::vault($vault, $process->work_storage_key, 'Vorschau.pdf', 'application/pdf', true);
    }

    public function protocol(Request $request, string $id, ProcessFinisher $finisher): Response
    {
        $process = $this->process($request, $id);

        return FileResponse::bytes($finisher->protocol($process), 'Signaturprotokoll-'.$process->number.'.pdf', 'application/pdf');
    }

    /** Personen für den Assistenten: Name und E-Mail aktiver Konten, erst ab zwei Zeichen. */
    public function people(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($data['q'])).'%';
        $people = User::query()->whereNull('disabled_at')->where(fn ($q) => $q->whereRaw("lower(name) like ? escape '!'", [$like])->orWhereRaw("lower(email) like ? escape '!'", [$like]))->orderBy('name')->limit(10)->get(['id', 'name', 'email']);

        return $this->json(['data' => $people->map(fn (User $u): array => ['user_id' => $u->id, 'display_name' => $u->name, 'email' => $u->email])->all()]);
    }

    private function process(Request $request, string $id): SignatureProcess
    {
        return SignatureProcess::query()->with(['participants', 'fields', 'events', 'initiator'])->where('initiator_id', $this->user($request)->id)->findOrFail($id);
    }
}
