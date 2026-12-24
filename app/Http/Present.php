<?php

namespace App\Http;

use App\Models\Document;
use App\Models\DocumentAnnotation;
use App\Models\Folder;
use App\Models\SignatureProcess;
use App\Models\SignatureProcessField;
use App\Models\SignatureProcessParticipant;
use App\Models\SignatureRequest;
use App\Models\SyncSetting;
use App\Processes\RequestService;
use App\Support\LocalTime;

/** Form der Objekte in der API (openapi/sign-v1.json) und in den Seiten; Bezeichnungen für Personen kommen gleich mit. */
final class Present
{
    /** @return array<string, mixed> */
    public static function folder(Folder $f): array
    {
        return ['id' => $f->id, 'parent_id' => $f->parent_id, 'name' => $f->name, 'system_folder' => $f->system_folder?->value, 'lock_version' => $f->lock_version, 'created_at' => LocalTime::iso($f->created_at), 'updated_at' => LocalTime::iso($f->updated_at)];
    }

    /** @return array<string, mixed> */
    public static function document(Document $d): array
    {
        return [
            'id' => $d->id, 'folder_id' => $d->folder_id, 'name' => $d->name, 'document_type' => $d->document_type->value, 'mime_type' => $d->mime_type, 'size_bytes' => $d->size_bytes,
            'status' => $d->status->value, 'status_label' => $d->status->label(), 'is_locked' => $d->isLocked(), 'derived_from_id' => $d->derived_from_id, 'derivation' => $d->derivation?->value,
            'sync_status' => $d->sync_status->value, 'current_version' => $d->current_version, 'content_changed_at' => LocalTime::iso($d->content_changed_at),
            'lock_version' => $d->lock_version, 'created_at' => LocalTime::iso($d->created_at), 'updated_at' => LocalTime::iso($d->updated_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function annotation(DocumentAnnotation $a): array
    {
        return ['id' => $a->id, 'annotation_type' => $a->annotation_type->value, 'page_index' => $a->page_index, 'x_percent' => $a->x_percent, 'y_percent' => $a->y_percent, 'width_percent' => $a->width_percent, 'height_percent' => $a->height_percent, 'content' => $a->content];
    }

    /** @return array<string, mixed> */
    public static function process(SignatureProcess $p, bool $full = false): array
    {
        $data = [
            'id' => $p->id, 'number' => $p->number, 'title' => $p->title, 'source_name' => $p->source_name, 'document_id' => $p->document_id, 'result_document_id' => $p->result_document_id,
            'status' => $p->status->value, 'status_label' => $p->status->label(), 'signing_order' => $p->signing_order->value, 'signature_level' => $p->signature_level->value,
            'signature_level_label' => $p->signature_level->label(), 'jurisdiction' => $p->jurisdiction->value, 'due_on' => $p->due_on?->toDateString(), 'reminder_days' => $p->reminder_days,
            'message' => $p->message, 'seal_after' => $p->seal_after, 'has_placeholders' => $p->has_placeholders, 'page_count' => $p->work_page_count, 'source_module' => $p->source_module,
            'source_reference' => $p->source_reference, 'result_sha256' => $p->result_sha256, 'failure_code' => $p->failure_code, 'is_test' => $p->provider === 'fake',
            'sent_at' => LocalTime::iso($p->sent_at), 'completed_at' => LocalTime::iso($p->completed_at), 'created_at' => LocalTime::iso($p->created_at), 'lock_version' => $p->lock_version,
            'participants' => $p->participants->map(self::participant(...))->values()->all(),
        ];
        if ($full) {
            $positions = $p->participants->pluck('position', 'id');
            $data['fields'] = $p->fields->map(fn (SignatureProcessField $f): array => self::field($f) + ['participant' => $positions[$f->participant_id]])->values()->all();
            $data['events'] = $p->events->map(fn ($e): array => ['occurred_at' => LocalTime::iso($e->occurred_at), 'event_type' => $e->event_type, 'text' => $e->text])->values()->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private static function participant(SignatureProcessParticipant $p): array
    {
        return ['position' => $p->position, 'user_id' => $p->user_id, 'display_name' => $p->display_name, 'email' => $p->email, 'participant_role' => $p->participant_role->value, 'role_label' => $p->participant_role->label(), 'status' => $p->status->value, 'status_label' => $p->status->label(), 'acted_at' => LocalTime::iso($p->acted_at), 'decline_reason' => $p->decline_reason];
    }

    /** @return array<string, mixed> */
    private static function field(SignatureProcessField $f): array
    {
        return ['id' => $f->id, 'page_index' => $f->page_index, 'x_percent' => $f->x_percent, 'y_percent' => $f->y_percent, 'width_percent' => $f->width_percent, 'height_percent' => $f->height_percent, 'placeholder' => $f->placeholder];
    }

    /** @return array<string, mixed> */
    public static function request(SignatureRequest $r, bool $full = false): array
    {
        $p = $r->process;
        $data = [
            'id' => $r->id, 'process_id' => $p->id, 'title' => $p->title, 'sender' => $p->senderLabel(), 'source_module' => $p->source_module, 'message' => $p->message, 'due_on' => $p->due_on?->toDateString(),
            'participant_role' => $r->participant->participant_role->value, 'status' => $r->status->value, 'status_label' => $r->status->label(), 'received_at' => LocalTime::iso($r->received_at),
            'signature_level' => $p->signature_level->value, 'signature_level_label' => $p->signature_level->label(), 'is_test' => $p->provider === 'fake', 'signs_at_provider' => $p->provider === 'connectors' && $r->participant->participant_role->value === 'signer',
        ];
        if ($full) {
            $data += [
                'page_count' => $p->work_page_count, 'needs_code' => RequestService::needsCode($r), 'is_readable' => RequestService::isReadable($r), 'jurisdiction' => $p->jurisdiction->value,
                'fields' => $p->fields->where('participant_id', $r->participant_id)->map(self::field(...))->values()->all(),
                // andere Beteiligte nur mit Name und Stand, ohne E-Mail
                'participants' => $p->participants->map(fn (SignatureProcessParticipant $x): array => ['display_name' => $x->display_name, 'role_label' => $x->participant_role->label(), 'status' => $x->status->value, 'status_label' => $x->status->label()])->values()->all(),
            ];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function sync(?SyncSetting $s): array
    {
        return ['is_active' => $s->is_active ?? false, 'target_path' => $s->target_path ?? 'EduKSX-Sign', 'direction' => $s->direction->value ?? 'both', 'interval_minutes' => $s->interval_minutes ?? 15, 'conflict_rule' => $s->conflict_rule->value ?? 'keep_both', 'last_synced_at' => LocalTime::iso($s?->last_synced_at)];
    }
}
