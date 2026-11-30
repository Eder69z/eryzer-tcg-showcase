<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_deck_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('match_player_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('deck_hash', 64);
            $table->foreignUlid('validation_id')->nullable()->constrained('deck_validations')->nullOnDelete();
            $table->string('rules_version', 80)->nullable();
            $table->json('snapshot_json');
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('match_states', function (Blueprint $table): void {
            $table->foreignUlid('match_id')->primary()->constrained('matches')->cascadeOnDelete();
            $table->unsignedBigInteger('state_version')->default(0);
            $table->string('engine_version', 40);
            $table->json('state_json');
            $table->string('state_hash', 64);
            $table->timestamps();
        });
        Schema::create('match_card_instances', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignId('owner_player_id')->constrained('match_players')->cascadeOnDelete();
            $table->foreignId('controller_player_id')->constrained('match_players')->cascadeOnDelete();
            $table->unsignedInteger('snapshot_card_index');
            $table->string('zone_code', 32)->index();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('face_state', 16)->default('hidden');
            $table->string('orientation_state', 16)->default('ready');
            $table->string('visibility', 16)->default('private');
            $table->json('counters_json')->nullable();
            $table->json('metadata_json');
            $table->timestamps();
            $table->index(['match_id', 'owner_player_id', 'zone_code', 'position'], 'match_cards_zone_order');
        });
        Schema::create('match_actions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignUlid('match_id')->constrained('matches')->cascadeOnDelete();
            $table->unsignedBigInteger('sequence');
            $table->uuid('client_action_id');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action_type', 40)->index();
            $table->json('payload_json');
            $table->json('public_result_json');
            $table->json('private_result_json')->nullable();
            $table->unsignedBigInteger('previous_version');
            $table->unsignedBigInteger('next_version');
            $table->string('status', 20)->default('applied');
            $table->string('rejection_code', 40)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['match_id', 'sequence']);
            $table->unique(['match_id', 'client_action_id']);
        });
        Schema::create('match_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('match_id')->constrained('matches')->cascadeOnDelete();
            $table->unsignedBigInteger('state_version');
            $table->string('engine_version', 40);
            $table->json('state_json');
            $table->string('state_hash', 64);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['match_id', 'state_version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_snapshots');
        Schema::dropIfExists('match_actions');
        Schema::dropIfExists('match_card_instances');
        Schema::dropIfExists('match_states');
        Schema::dropIfExists('match_deck_snapshots');
    }
};
