<?php

use App\Enums;
use App\Support\StandardColumns;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Abgleich der persönlichen Ablage mit OneDrive (SGN-F-15): je Person ein Zielordner, Zuordnung je Objekt, Protokoll. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_settings', function (Blueprint $t) {
            StandardColumns::personal($t);
            $t->boolean('is_active')->default(false);
            $t->string('target_path', 400);
            $t->string('direction', 10)->default('both');
            $t->integer('interval_minutes')->default(15);
            $t->string('conflict_rule', 10)->default('keep_both');
            $t->timestamp('last_synced_at')->nullable();
            StandardColumns::trail($t);
            $t->unique('user_id');
        });
        StrictSchema::harden('sync_settings', [
            'sync_settings_is_active_check' => '"is_active" in (0, 1)',
            'sync_settings_direction_check' => Enums\SyncDirection::check('direction'),
            'sync_settings_conflict_rule_check' => Enums\ConflictRule::check('conflict_rule'),
            'sync_settings_interval_check' => '"interval_minutes" between 5 and 1440',
            'sync_settings_target_check' => 'length("target_path") between 1 and 400',
        ]);

        Schema::create('sync_items', function (Blueprint $t) {
            StandardColumns::personal($t);
            $t->uuid('folder_id')->nullable();
            $t->uuid('document_id')->nullable();
            $t->string('cloud_item_id', 200);
            $t->string('cloud_etag', 200)->nullable();
            $t->string('cloud_path', 1000);
            $t->integer('local_version')->nullable();
            $t->string('status', 10)->default('ok');
            $t->timestamp('synced_at')->nullable();
            StandardColumns::trail($t);
            $t->unique(['user_id', 'cloud_item_id']);
            // ohne Fremdschlüssel: das Fehlen des Objekts zeigt dem Abgleich eine Löschung an
            $t->index('folder_id');
            $t->index('document_id');
        });
        StrictSchema::harden('sync_items', [
            'sync_items_status_check' => Enums\SyncStatus::check('status'),
            'sync_items_target_check' => '("folder_id" is null) <> ("document_id" is null)',
        ]);

        Schema::create('sync_events', function (Blueprint $t) {
            StandardColumns::log($t);
            $t->uuid('user_id');
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $t->index(['user_id', 'occurred_at']);
            $t->string('text', 500);
        });
        StrictSchema::harden('sync_events', ['sync_events_text_check' => 'length("text") >= 1']);
        foreach (['sync_settings', 'sync_items', 'sync_events'] as $table) {
            StrictSchema::comment($table);
        }
    }

    public function down(): void
    {
        foreach (['sync_events', 'sync_items', 'sync_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
