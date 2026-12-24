<?php

namespace App\Models;

use App\Enums;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Beteiligte Person eines Signaturprozesses.
 *
 * @property string $signature_process_id
 * @property int $position
 * @property string|null $user_id
 * @property string $display_name
 * @property string $email
 * @property Enums\ParticipantRole $participant_role
 * @property Enums\ParticipantStatus $status
 * @property string|null $provider_reference
 * @property CarbonImmutable|null $acted_at
 * @property string|null $decline_reason
 * @property-read SignatureProcess $process
 * @property-read User|null $user
 */
class SignatureProcessParticipant extends SignModel
{
    protected $table = 'signature_process_participants';

    protected function casts(): array
    {
        return [
            'participant_role' => Enums\ParticipantRole::class,
            'status' => Enums\ParticipantStatus::class,
            'position' => 'integer',
            'acted_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<SignatureProcess, $this> */
    public function process(): BelongsTo
    {
        return $this->belongsTo(SignatureProcess::class, 'signature_process_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Muss noch handeln (unterschreiben oder genehmigen). */
    public function isPending(): bool
    {
        return $this->participant_role !== Enums\ParticipantRole::Copy
            && in_array($this->status, [Enums\ParticipantStatus::Open, Enums\ParticipantStatus::Notified], true);
    }
}
