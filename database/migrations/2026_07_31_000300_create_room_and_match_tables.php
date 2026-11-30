<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('rule_set_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('visibility', 24)->default('private')->index();
            $table->string('status', 24)->default('waiting')->index();
            $table->unsignedTinyInteger('capacity')->default(2);
            $table->string('join_code_hash', 64)->nullable()->unique();
            $table->unsignedBigInteger('version')->default(0);
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('room_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('deck_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 24)->default('player');
            $table->string('status', 24)->default('joined');
            $table->boolean('ready')->default(false);
            $table->timestamp('joined_at')->useCurrent();
            $table->timestamp('left_at')->nullable();
            $table->unique(['room_id', 'user_id']);
        });

        Schema::create('matches', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('rule_set_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->string('mode', 32)->default('casual_1v1')->index();
            $table->unsignedBigInteger('state_version')->default(0);
            $table->json('initial_configuration');
            $table->json('result')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('match_players', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('deck_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('seat');
            $table->boolean('winner')->nullable();
            $table->json('deck_snapshot');
            $table->timestamps();
            $table->unique(['match_id', 'user_id']);
            $table->unique(['match_id', 'seat']);
        });

        Schema::create('match_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignUlid('match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('sequence');
            $table->uuid('idempotency_key');
            $table->string('type', 100)->index();
            $table->json('payload');
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at', 6);
            $table->timestamp('created_at', 6)->useCurrent();
            $table->unique(['match_id', 'sequence']);
            $table->unique(['match_id', 'idempotency_key']);
            $table->index(['match_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_events');
        Schema::dropIfExists('match_players');
        Schema::dropIfExists('matches');
        Schema::dropIfExists('room_members');
        Schema::dropIfExists('rooms');
    }
};
