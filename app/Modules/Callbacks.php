<?php

namespace App\Modules;

use App\Enums\CallbackStatus;
use App\Enums\ProcessStatus;
use App\Models\SignatureCallback;
use App\Models\SignatureProcess;
use EduKSX\Core\Events\CloudEvent;
use EduKSX\Core\Events\Signer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Rückmeldungen an Module (SGN-NF-06): CloudEvent mit HMAC-Signatur (EduKSX-Signature), Wiederholung mit wachsendem
 * Abstand. Der Inhalt nennt nur IDs und den Stand; das Ergebnis holt das Modul mit seinem Dienst-Token.
 */
final class Callbacks
{
    public static function queue(SignatureProcess $process): void
    {
        if ($process->source_module === null || $process->callback_url === null) {
            return;
        }
        $type = 'sign.process.'.match ($process->status) {
            ProcessStatus::Completed => 'completed', ProcessStatus::Declined => 'declined', ProcessStatus::Withdrawn => 'withdrawn', ProcessStatus::Expired => 'expired', default => 'failed',
        };
        $event = CloudEvent::make((string) config('app.url'), $type, array_filter([
            'process_id' => $process->id, 'number' => $process->number, 'status' => $process->status->value, 'source_reference' => $process->source_reference,
            'result_sha256' => $process->result_sha256, 'organization_id' => $process->organization_id,
        ], fn ($value) => $value !== null), $process->id);
        (new SignatureCallback([
            'organization_id' => $process->organization_id, 'signature_process_id' => $process->id, 'event_type' => $type,
            'body' => CloudEvent::encode($event), 'status' => CallbackStatus::Pending, 'attempts' => 0, 'next_attempt_at' => now(),
        ]))->save();
    }

    /** Fällige Rückmeldungen zustellen (Zeitplan, jede Minute). */
    public static function deliverDue(): int
    {
        $delivered = 0;
        $due = SignatureCallback::query()->where('status', CallbackStatus::Pending->value)->where('next_attempt_at', '<=', now())->orderBy('next_attempt_at')->limit(50)->get();
        foreach ($due as $callback) {
            $delivered += self::deliver($callback) ? 1 : 0;
        }

        return $delivered;
    }

    private static function deliver(SignatureCallback $callback): bool
    {
        $process = $callback->process;
        $url = (string) $process->callback_url;
        $keys = self::keys((string) $process->source_module);
        $status = null;
        if ($keys !== [] && self::allowed($url)) {
            try {
                $status = Http::withHeaders([Signer::HEADER => Signer::header($callback->body, $keys)])->withBody($callback->body, 'application/cloudevents+json')
                    ->withoutRedirecting()->connectTimeout(5)->timeout(15)->post($url)->status();
            } catch (ConnectionException) {
                $status = null;
            }
        }
        $callback->fill(['attempts' => $callback->attempts + 1, 'last_status_code' => $status]);
        $ok = $status !== null && $status >= 200 && $status < 300;
        $wait = ((array) config('sign.callbacks.backoff'))[$callback->attempts - 1] ?? null;
        $callback->fill(match (true) {
            $ok => ['status' => CallbackStatus::Delivered, 'delivered_at' => now(), 'next_attempt_at' => null],
            $wait === null => ['status' => CallbackStatus::Failed, 'next_attempt_at' => null],
            default => ['next_attempt_at' => now()->addSeconds((int) $wait)],
        })->save();
        if ($callback->status === CallbackStatus::Failed) {
            Log::error('sign.callbacks: endgültig nicht zugestellt', ['callback' => $callback->id, 'module' => $process->source_module]);
        }

        return $ok;
    }

    /** Nur https und nur Hosts aus SIGN_CALLBACK_HOSTS: Ein Modul kann den Server nicht auf interne Adressen lenken. */
    public static function allowed(string $url): bool
    {
        $parts = parse_url($url);
        $hosts = array_map('strtolower', (array) config('sign.callbacks.hosts'));

        return is_array($parts) && isset($parts['host']) && ! isset($parts['user']) && in_array(strtolower($parts['host']), $hosts, true)
            && (($parts['scheme'] ?? '') === 'https' || (($parts['scheme'] ?? '') === 'http' && app()->environment('local')));
    }

    /** @return list<string> Schlüssel eines Moduls; während eines Wechsels mehrere */
    public static function keys(string $module): array
    {
        $keys = [];
        foreach (explode(',', (string) config('sign.callbacks.keys')) as $entry) {
            [$name, $key] = array_pad(explode('=', trim($entry), 2), 2, '');
            if ($name === $module && strlen($key) >= Signer::MIN_KEY_LENGTH) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
