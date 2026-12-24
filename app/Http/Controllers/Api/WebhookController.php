<?php

namespace App\Http\Controllers\Api;

use App\Jobs\ContinueProcess;
use App\Models\SignatureProcess;
use App\Signature\SignatureException;
use App\Signature\SignatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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
            try {
                // EduKSX-Connectors merkt sich den Stand 15 Minuten; ohne die Meldung käme gleich nochmals der alte
                app(SignatureService::class)->relayNotification($request->getContent(), $given);
            } catch (SignatureException $e) {
                Log::warning('sign.webhook: Meldung nicht weitergereicht', ['process' => $process->id, 'failure' => $e->errorCode]);
            }
            ContinueProcess::dispatch($process->id, $process->organization_id);
        }

        return new JsonResponse(['received' => true]);
    }
}
