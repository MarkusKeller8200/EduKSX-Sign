<?php

use App\Enums;
use App\Support\StandardColumns;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Signaturprozesse, Nachweise, Siegel und Eingang. Verweise auf Dokumente der persönlichen Ablage werden leer, wenn die
| Person das Dokument löscht: Der Nachweis (Protokoll, Prüfsumme) bleibt, der Inhalt nicht (kein Archiv).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signature_processes', function (Blueprint $t) {
            StandardColumns::organization($t);
            $t->string('number', 20);
            $t->uuid('initiator_id')->nullable();
            $t->foreign('initiator_id')->references('id')->on('users')->nullOnDelete();
            $t->index('initiator_id');
            $t->uuid('document_id')->nullable();
            $t->foreign('document_id')->references('id')->on('documents')->nullOnDelete();
            $t->index('document_id');
            $t->string('source_name', 200);
            $t->string('title', 200);
            $t->string('status', 12)->default('draft');
            $t->boolean('has_placeholders')->default(false);
            $t->string('signing_order', 12)->default('sequential');
            $t->string('signature_level', 12)->default('advanced');
            $t->string('jurisdiction', 10)->default('zertes');
            $t->text('message')->nullable();
            $t->date('due_on')->nullable();
            $t->integer('reminder_days')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->boolean('seal_after')->default(false);
            // Arbeitsfassung (PDF/A mit eingebrannten Anmerkungen) und Ergebnis im Objektspeicher
            $t->string('work_storage_key', 200)->nullable();
            $t->string('work_sha256', 64)->nullable();
            $t->integer('work_page_count')->nullable();
            $t->integer('source_lock_version')->nullable();
            $t->string('result_storage_key', 200)->nullable();
            $t->string('result_sha256', 64)->nullable();
            $t->uuid('result_document_id')->nullable();
            $t->foreign('result_document_id')->references('id')->on('documents')->nullOnDelete();
            $t->index('result_document_id');
            $t->string('provider', 20)->nullable();
            $t->string('provider_reference', 100)->nullable()->index();
            $t->timestamp('provider_checked_at')->nullable();
            $t->string('webhook_token_hash', 64)->nullable()->unique();
            $t->string('failure_code', 40)->nullable();
            $t->string('source_module', 40)->nullable();
            $t->string('source_reference', 200)->nullable();
            $t->string('sender_label', 120)->nullable();
            $t->string('idempotency_key', 200)->nullable();
            $t->string('request_fingerprint', 64)->nullable();
            $t->string('callback_url', 500)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            StandardColumns::trail($t);
            $t->unique(['organization_id', 'number']);
            $t->unique(['organization_id', 'source_module', 'idempotency_key'], 'signature_processes_idempotency_unique');
        });
        StrictSchema::harden('signature_processes', [
            'signature_processes_status_check' => Enums\ProcessStatus::check('status'),
            'signature_processes_order_check' => Enums\SigningOrder::check('signing_order'),
            'signature_processes_level_check' => Enums\SignatureLevel::check('signature_level'),
            'signature_processes_jurisdiction_check' => Enums\Jurisdiction::check('jurisdiction'),
            'signature_processes_has_placeholders_check' => '"has_placeholders" in (0, 1)',
            'signature_processes_seal_after_check' => '"seal_after" in (0, 1)',
            'signature_processes_reminder_check' => '"reminder_days" is null or "reminder_days" between 1 and 30',
        ]);

        Schema::create('signature_process_participants', function (Blueprint $t) {
            StandardColumns::organization($t);
            $t->uuid('signature_process_id');
            $t->foreign('signature_process_id')->references('id')->on('signature_processes')->cascadeOnDelete();
            $t->integer('position');
            $t->uuid('user_id')->nullable();
            $t->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $t->index('user_id');
            $t->string('display_name', 120);
            $t->string('email', 254);
            $t->string('participant_role', 10);
            $t->string('status', 10)->default('open');
            $t->string('provider_reference', 100)->nullable();
            $t->timestamp('acted_at')->nullable();
            $t->string('decline_reason', 500)->nullable();
            StandardColumns::trail($t);
            $t->unique(['signature_process_id', 'position'], 'signature_process_participants_position_unique');
        });
        StrictSchema::harden('signature_process_participants', [
            'signature_process_participants_role_check' => Enums\ParticipantRole::check('participant_role'),
            'signature_process_participants_status_check' => Enums\ParticipantStatus::check('status'),
            'signature_process_participants_position_check' => '"position" >= 1',
        ]);

        Schema::create('signature_process_fields', function (Blueprint $t) {
            StandardColumns::organization($t);
            $t->uuid('signature_process_id');
            $t->foreign('signature_process_id')->references('id')->on('signature_processes')->cascadeOnDelete();
            $t->index('signature_process_id');
            $t->uuid('participant_id');
            $t->foreign('participant_id')->references('id')->on('signature_process_participants')->cascadeOnDelete();
            $t->index('participant_id');
            $t->integer('page_index');
            $t->double('x_percent');
            $t->double('y_percent');
            $t->double('width_percent');
            $t->double('height_percent');
            $t->string('placeholder', 40)->nullable();
            StandardColumns::trail($t);
        });
        StrictSchema::harden('signature_process_fields', [
            'signature_process_fields_page_check' => '"page_index" >= 0',
            'signature_process_fields_position_check' => '"x_percent" between 0 and 100 and "y_percent" between 0 and 100 and "width_percent" > 0 and "x_percent" + "width_percent" <= 100.5 and "height_percent" > 0 and "y_percent" + "height_percent" <= 100.5',
        ]);

        Schema::create('signature_process_events', function (Blueprint $t) {
            StandardColumns::log($t);
            $t->uuid('signature_process_id');
            $t->foreign('signature_process_id')->references('id')->on('signature_processes')->cascadeOnDelete();
            $t->index('signature_process_id');
            $t->string('event_type', 30);
            $t->string('text', 700);
            $t->uuid('actor_id')->nullable();
        });
        StrictSchema::harden('signature_process_events', ['signature_process_events_text_check' => 'length("text") >= 1']);

        Schema::create('signatures', function (Blueprint $t) {
            StandardColumns::organization($t);
            $t->uuid('signature_process_id');
            $t->foreign('signature_process_id')->references('id')->on('signature_processes')->cascadeOnDelete();
            $t->uuid('participant_id');
            $t->foreign('participant_id')->references('id')->on('signature_process_participants')->cascadeOnDelete();
            $t->index('participant_id');
            $t->string('signer_name', 120);
            $t->string('signature_level', 12);
            $t->string('jurisdiction', 10);
            $t->string('provider', 20);
            $t->boolean('is_test')->default(false);
            $t->timestamp('signed_at');
            $t->string('content_sha256', 64);
            StandardColumns::trail($t, immutable: true);
            $t->unique(['signature_process_id', 'participant_id']);
        });
        StrictSchema::harden('signatures', [
            'signatures_level_check' => Enums\SignatureLevel::check('signature_level'),
            'signatures_jurisdiction_check' => Enums\Jurisdiction::check('jurisdiction'),
            'signatures_is_test_check' => '"is_test" in (0, 1)',
        ]);

        Schema::create('seals', function (Blueprint $t) {
            StandardColumns::organization($t);
            $t->uuid('document_id')->nullable();
            $t->foreign('document_id')->references('id')->on('documents')->nullOnDelete();
            $t->index('document_id');
            $t->string('document_name', 200);
            $t->string('seal_holder', 200);
            $t->string('seal_level', 12);
            $t->string('jurisdiction', 10);
            $t->boolean('is_visible')->default(true);
            $t->string('provider', 20);
            $t->boolean('is_test')->default(false);
            $t->string('source_module', 40)->nullable();
            $t->string('content_sha256', 64);
            $t->string('result_sha256', 64)->index();
            $t->timestamp('sealed_at');
            $t->uuid('sealed_by_id')->nullable();
            StandardColumns::trail($t, immutable: true);
        });
        StrictSchema::harden('seals', [
            'seals_level_check' => Enums\SealLevel::check('seal_level'),
            'seals_jurisdiction_check' => Enums\Jurisdiction::check('jurisdiction'),
            'seals_is_visible_check' => '"is_visible" in (0, 1)',
            'seals_is_test_check' => '"is_test" in (0, 1)',
        ]);

        Schema::create('signing_preferences', function (Blueprint $t) {
            StandardColumns::personal($t);
            $t->string('signature_level', 12)->default('advanced');
            $t->string('jurisdiction', 10)->default('zertes');
            StandardColumns::trail($t);
            $t->unique('user_id');
        });
        StrictSchema::harden('signing_preferences', [
            'signing_preferences_level_check' => Enums\SignatureLevel::check('signature_level'),
            'signing_preferences_jurisdiction_check' => Enums\Jurisdiction::check('jurisdiction'),
        ]);

        // Eingang «Zu unterschreiben»: je Person und Prozess eine Anfrage
        Schema::create('signature_requests', function (Blueprint $t) {
            StandardColumns::personal($t);
            $t->uuid('signature_process_id');
            $t->foreign('signature_process_id')->references('id')->on('signature_processes')->cascadeOnDelete();
            $t->uuid('participant_id');
            $t->foreign('participant_id')->references('id')->on('signature_process_participants')->cascadeOnDelete();
            $t->index('participant_id');
            $t->string('status', 10)->default('open');
            $t->timestamp('received_at');
            $t->timestamp('viewed_at')->nullable();
            $t->string('code_hash', 64)->nullable();
            $t->timestamp('code_expires_at')->nullable();
            $t->integer('code_attempts')->default(0);
            StandardColumns::trail($t);
            $t->unique(['signature_process_id', 'participant_id']);
        });
        StrictSchema::harden('signature_requests', ['signature_requests_status_check' => Enums\RequestStatus::check('status')]);

        // Rückmeldungen an Module: Warteschlange mit Wiederholung (SGN-NF-06)
        Schema::create('signature_callbacks', function (Blueprint $t) {
            StandardColumns::organization($t);
            $t->uuid('signature_process_id');
            $t->foreign('signature_process_id')->references('id')->on('signature_processes')->cascadeOnDelete();
            $t->index('signature_process_id');
            $t->string('event_type', 60);
            $t->text('body');
            $t->string('status', 10)->default('pending');
            $t->integer('attempts')->default(0);
            $t->timestamp('next_attempt_at')->nullable()->index();
            $t->integer('last_status_code')->nullable();
            $t->timestamp('delivered_at')->nullable();
            StandardColumns::trail($t);
        });
        StrictSchema::harden('signature_callbacks', ['signature_callbacks_status_check' => Enums\CallbackStatus::check('status')]);

        foreach (self::TABLES as $table) {
            StrictSchema::comment($table);
        }
    }

    private const TABLES = ['signature_processes', 'signature_process_participants', 'signature_process_fields', 'signature_process_events', 'signatures', 'seals', 'signing_preferences', 'signature_requests', 'signature_callbacks'];

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
