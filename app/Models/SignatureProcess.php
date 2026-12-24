<?php

namespace App\Models;

use App\Enums;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Signaturprozess aus dem Assistenten oder als Anfrage eines Moduls.
 *
 * @property string $number
 * @property string|null $initiator_id
 * @property string|null $document_id
 * @property string $source_name
 * @property string $title
 * @property Enums\ProcessStatus $status
 * @property bool $has_placeholders
 * @property Enums\SigningOrder $signing_order
 * @property Enums\SignatureLevel $signature_level
 * @property Enums\Jurisdiction $jurisdiction
 * @property string|null $message
 * @property CarbonImmutable|null $due_on
 * @property int|null $reminder_days
 * @property CarbonImmutable|null $reminded_at
 * @property bool $seal_after
 * @property string|null $work_storage_key
 * @property string|null $work_sha256
 * @property int|null $work_page_count
 * @property int|null $source_lock_version
 * @property string|null $result_storage_key
 * @property string|null $result_sha256
 * @property string|null $result_document_id
 * @property string|null $provider
 * @property string|null $provider_reference
 * @property CarbonImmutable|null $provider_checked_at
 * @property string|null $webhook_token_hash
 * @property string|null $failure_code
 * @property string|null $source_module
 * @property string|null $source_reference
 * @property string|null $sender_label
 * @property string|null $idempotency_key
 * @property string|null $request_fingerprint
 * @property string|null $callback_url
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $completed_at
 * @property-read Collection<int, SignatureProcessParticipant> $participants
 * @property-read Collection<int, SignatureProcessField> $fields
 * @property-read Collection<int, SignatureProcessEvent> $events
 * @property-read Collection<int, Signature> $signatures
 * @property-read Document|null $document
 * @property-read User|null $initiator
 */
class SignatureProcess extends SignModel
{
    protected $table = 'signature_processes';

    protected function casts(): array
    {
        return [
            'status' => Enums\ProcessStatus::class,
            'signing_order' => Enums\SigningOrder::class,
            'signature_level' => Enums\SignatureLevel::class,
            'jurisdiction' => Enums\Jurisdiction::class,
            'has_placeholders' => 'boolean',
            'seal_after' => 'boolean',
            'due_on' => 'immutable_date:Y-m-d',
            'reminded_at' => 'immutable_datetime',
            'provider_checked_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'reminder_days' => 'integer',
            'work_page_count' => 'integer',
            'source_lock_version' => 'integer',
        ];
    }

    /** @return HasMany<SignatureProcessParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(SignatureProcessParticipant::class)->orderBy('position');
    }

    /** @return HasMany<SignatureProcessField, $this> */
    public function fields(): HasMany
    {
        return $this->hasMany(SignatureProcessField::class)->orderBy('page_index')->orderBy('y_percent');
    }

    /** @return HasMany<SignatureProcessEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(SignatureProcessEvent::class)->orderBy('id');
    }

    /** @return HasMany<Signature, $this> */
    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class)->orderBy('signed_at');
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiator_id');
    }

    public function isRunning(): bool
    {
        return $this->status === Enums\ProcessStatus::Running;
    }

    /** Absender für Eingang und E-Mail: startende Person oder Angabe des Moduls. */
    public function senderLabel(): string
    {
        return $this->sender_label ?? $this->initiator->name ?? 'EduKSX-Sign';
    }
}
