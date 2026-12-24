<?php

namespace App\Http\Controllers\Api;

use App\Jobs\ContinueProcess;
use App\Models\SignatureProcess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Meldung des Signaturdienstes: löst nur eine Abfrage des Stands aus, der Inhalt der Meldung gilt nie als Beweis. */
final class WebhookController
{
    public function __invoke(Request $request, string $token): JsonResponse
    {
        $secret = (string) config('sign.signature.webhook_secret');
        abort_if($secret === '', 404);
        $given = strtolower(trim((string) $request->header('X-DeepSign-Signature-256')));
        $given = str_starts_with($given, 'sha256=') ? substr($given, 7) : $given;
        abort_unless(hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $given), 401);
        $process = SignatureProcess::query()->where('webhook_token_hash', hash('sha256', $token))->first();
        if ($process !== null) {
            ContinueProcess::dispatch($process->id, $process->organization_id);
        }

        return new JsonResponse(['received' => true]);
    }
}
