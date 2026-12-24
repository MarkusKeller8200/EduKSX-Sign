<?php

namespace App\Http\Controllers\Api;

use App\Documents\FileVault;
use App\Enums\RequestStatus;
use App\Http\FileResponse;
use App\Http\Present;
use App\Models\SignatureRequest;
use App\Processes\ProcessLog;
use App\Processes\ProcessService;
use App\Processes\RequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Eingang «Zu unterschreiben» der angemeldeten Person. */
final class RequestController extends ApiController
{
    public function __construct(private readonly RequestService $requests, private readonly ProcessService $processes) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate(['status' => ['nullable', Rule::in(RequestStatus::values())]]);
        $list = SignatureRequest::query()->with(['process.initiator', 'participant'])->where('user_id', $this->user($request)->id)->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->orderByDesc('received_at')->limit(200)->get();

        return $this->json(['data' => $list->map(fn (SignatureRequest $r) => Present::request($r))->values()->all()]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $entry = $this->entry($request, $id);
        if ($entry->viewed_at === null) {
            $entry->viewed_at = now()->toImmutable();
            $entry->save();
            ProcessLog::add($entry->process, 'viewed', $entry->participant->display_name.' hat das Dokument geöffnet.');
        }

        return $this->withETag(Present::request($entry, true), $entry);
    }

    public function content(Request $request, string $id, FileVault $vault): Response
    {
        $entry = $this->entry($request, $id);
        $process = $entry->process;
        // Endet der Prozess ohne Ergebnis, haben die Beteiligten keinen Grund mehr, das Dokument zu lesen
        abort_if($process->work_storage_key === null || ! RequestService::isReadable($entry), 404);

        return FileResponse::vault($vault, $process->work_storage_key, 'Dokument.pdf', 'application/pdf', true);
    }

    public function code(Request $request, string $id): JsonResponse
    {
        $this->requests->sendCode($this->entry($request, $id));

        return $this->json(['data' => ['sent' => true, 'minutes' => (int) config('sign.signature.code_minutes')]], 202);
    }

    public function sign(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['verification_code' => ['nullable', 'string', 'max:12'], 'is_declined' => ['sometimes', 'boolean'], 'decline_reason' => ['required_if_accepted:is_declined', 'nullable', 'string', 'min:3', 'max:500']]);
        $entry = $this->entry($request, $id);
        ($data['is_declined'] ?? false) ? $this->processes->decline($entry, (string) $data['decline_reason']) : $this->requests->sign($entry, $data['verification_code'] ?? null);

        return $this->json(['data' => Present::request($this->entry($request, $id), true)]);
    }

    private function entry(Request $request, string $id): SignatureRequest
    {
        return SignatureRequest::query()->with(['process.initiator', 'process.participants', 'process.fields', 'participant'])->where('user_id', $this->user($request)->id)->findOrFail($id);
    }
}
