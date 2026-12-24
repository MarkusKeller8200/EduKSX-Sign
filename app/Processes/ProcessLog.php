<?php

namespace App\Processes;

use App\Models\SignatureProcess;
use App\Models\SignatureProcessEvent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Protokoll eines Signaturprozesses: nur anfügen. */
final class ProcessLog
{
    public static function add(SignatureProcess $process, string $type, string $text): void
    {
        $actor = Auth::id();
        SignatureProcessEvent::query()->create([
            'event_id' => (string) Str::uuid7(), 'organization_id' => $process->organization_id, 'signature_process_id' => $process->id,
            'occurred_at' => now(), 'event_type' => $type, 'text' => Str::limit($text, 690, '…'), 'actor_id' => is_string($actor) ? $actor : null,
        ]);
    }
}
