<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_trigger_instances', function (Blueprint $table): void {
            $table->char('id', 64)->primary();
            $table->foreignUlid('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignUlid('source_card_instance_id')->nullable()->constrained('match_card_instances')->nullOnDelete();
            $table->string('source_instance_reference', 64);
            $table->foreignId('controller_player_id')->constrained('match_players')->cascadeOnDelete();
            $table->string('definition_id', 160);
            $table->char('definition_hash', 64);
            $table->string('rules_revision', 80);
            $table->string('event_type', 64)->index();
            $table->unsignedBigInteger('source_state_version');
            $table->boolean('optional');
            $table->string('status', 32)->default('pending_order')->index();
            $table->unsignedSmallInteger('controller_group')->nullable();
            $table->unsignedSmallInteger('resolution_position')->nullable();
            $table->json('event_public_json');
            $table->text('event_private_encrypted')->nullable();
            $table->char('record_hash', 64);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['match_id', 'status', 'controller_group'], 'match_triggers_pending_order');
            $table->unique(['match_id', 'controller_group', 'resolution_position'], 'match_triggers_resolution_position');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_trigger_instances');
    }
};
