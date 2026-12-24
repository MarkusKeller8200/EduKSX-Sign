<?php

namespace App\Processes;

use App\Enums\ParticipantRole;
use App\Enums\ProcessStatus;
use App\Enums\RequestStatus;
use App\Enums\SignatureLevel;
use App\Mail\SigningCode;
use App\Models\SignatureRequest;
use App\Support\Refused;
use Illuminate\Support\Facades\Mail;

/** Eingang «Zu unterschreiben»: Bestätigungscode, unterschreiben, genehmigen, ablehnen (SGN-F-13). */
final class RequestService
{
    public function __construct(private readonly ProcessService $processes) {}

    /** Ab der Stufe «fortgeschritten» bestätigt ein Code die Unterschrift. */
    public static function needsCode(SignatureRequest $request): bool
    {
        return $request->process->provider === 'fake' && $request->participant->participant_role === ParticipantRole::Signer
            && $request->process->signature_level !== SignatureLevel::Simple;
    }

    public static function isReadable(SignatureRequest $request): bool
    {
        return in_array($request->process->status, [ProcessStatus::Running, ProcessStatus::Completed], true) && $request->status !== RequestStatus::Declined;
    }

    public function sendCode(SignatureRequest $request): void
    {
        $this->assertOpen($request);
        if (! self::needsCode($request)) {
            throw new Refused('no_code_needed', 'Für diese Unterschrift braucht es keinen Code.', 422);
        }
        $minutes = (int) config('sign.signature.code_minutes');
        if ($request->code_expires_at !== null && $request->code_expires_at->subMinutes($minutes)->greaterThan(now()->subMinute())) {
            throw new Refused('code_just_sent', 'Der Code ist unterwegs. Ein neuer geht frühestens nach einer Minute.', 429);
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $request->fill(['code_hash' => self::hash($request, $code), 'code_expires_at' => now()->addMinutes($minutes), 'code_attempts' => 0])->save();
        // sofort und nicht über die Warteschlange: dort stünde der Code sonst im Klartext
        Mail::to($request->participant->email)->send(new SigningCode($code, $minutes));
    }

    public function sign(SignatureRequest $request, ?string $code): void
    {
        $this->assertOpen($request);
        if (self::needsCode($request)) {
            $this->checkCode($request, (string) $code);
        }
        $this->processes->act($request);
    }

    private function checkCode(SignatureRequest $request, string $code): void
    {
        if ($request->code_hash === null || $request->code_expires_at === null || $request->code_expires_at->isPast()) {
            throw new Refused('code_missing', 'Der Code ist abgelaufen. Bitte einen neuen anfordern.', 422);
        }
        // zuerst zählen, dann vergleichen: gleichzeitige Versuche umgehen die Grenze nicht
        $counted = SignatureRequest::query()->whereKey($request->id)->where('code_attempts', '<', (int) config('sign.signature.code_attempts'))->increment('code_attempts');
        if ($counted === 0) {
            throw new Refused('code_locked', 'Zu viele falsche Versuche. Bitte einen neuen Code anfordern.', 429);
        }
        if (! hash_equals($request->code_hash, self::hash($request, preg_replace('/\D/', '', $code) ?? ''))) {
            throw new Refused('code_wrong', 'Der Code stimmt nicht.', 422);
        }
        $request->refresh();
    }

    private function assertOpen(SignatureRequest $request): void
    {
        if ($request->status !== RequestStatus::Open) {
            throw new Refused('request_closed', 'Diese Anfrage ist schon erledigt.');
        }
    }

    private static function hash(SignatureRequest $request, string $code): string
    {
        return hash_hmac('sha256', $request->id.'|'.$code, (string) config('app.key'));
    }
}
