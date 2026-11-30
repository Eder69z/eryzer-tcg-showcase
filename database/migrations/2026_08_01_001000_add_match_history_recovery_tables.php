<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('matches', 'result_type')) {
            Schema::table('matches', function (Blueprint $table): void {
                $table->string('result_type', 32)->nullable()->after('result');
                $table->string('finish_reason', 40)->nullable()->after('result_type');
                $table->foreignId('winner_user_id')->nullable()->after('finish_reason')->constrained('users')->nullOnDelete();
                $table->foreignId('loser_user_id')->nullable()->after('winner_user_id')->constrained('users')->nullOnDelete();
                $table->foreignId('finalized_by_action_id')->nullable()->after('loser_user_id')->constrained('match_actions')->nullOnDelete();
                $table->unsignedBigInteger('final_state_version')->nullable()->after('finalized_by_action_id');
                $table->string('integrity_status', 32)->default('unverifiable')->index()->after('final_state_version');
                $table->string('integrity_error_code', 64)->nullable()->after('integrity_status');
                $table->index(['status', 'finished_at']);
            });
        }

        if (! Schema::hasColumn('match_players', 'last_seen_at')) {
            Schema::table('match_players', function (Blueprint $table): void {
                $table->timestamp('last_seen_at')->nullable()->index()->after('winner');
                $table->string('connection_state', 24)->default('unknown')->after('last_seen_at');
                $table->unsignedInteger('reconnection_count')->default(0)->after('connection_state');
                $table->index(['user_id', 'updated_at']);
            });
        }

        if (! Schema::hasTable('match_snapshots')) {
            Schema::create('match_snapshots', function (Blueprint $table): void {
                $table->id();
                $table->foreignUlid('match_id')->constrained('matches')->cascadeOnDelete();
                $table->unsignedBigInteger('state_version');
                $table->unsignedBigInteger('action_sequence')->default(0);
                $table->string('engine_version', 40);
                $table->json('state_json');
                $table->string('state_hash', 64);
                $table->timestamp('created_at')->useCurrent();
                $table->unique(['match_id', 'state_version']);
                $table->index(['match_id', 'action_sequence']);
            });
        } elseif (! Schema::hasColumn('match_snapshots', 'action_sequence')) {
            Schema::table('match_snapshots', function (Blueprint $table): void {
                $table->unsignedBigInteger('action_sequence')->default(0)->after('state_version');
                $table->index(['match_id', 'action_sequence']);
            });
        }

        if (! Schema::hasIndex('match_actions', ['actor_user_id', 'created_at'])) {
            Schema::table('match_actions', function (Blueprint $table): void {
                $table->index(['actor_user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('technical_abandonment_requests')) {
            Schema::create('technical_abandonment_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignUlid('match_id')->constrained('matches')->cascadeOnDelete();
                $table->foreignId('requester_player_id')->constrained('match_players')->cascadeOnDelete();
                $table->foreignId('absent_player_id')->constrained('match_players')->cascadeOnDelete();
                $table->uuid('client_action_id');
                $table->string('status', 24)->default('pending');
                $table->dateTime('requested_at');
                $table->dateTime('grace_expires_at')->index();
                $table->dateTime('cancelled_at')->nullable();
                $table->dateTime('resolved_at')->nullable();
                $table->timestamps();
                $table->unique(['match_id', 'client_action_id']);
                $table->index(['match_id', 'status']);
            });
        }

        if (! Schema::hasTable('match_connection_events')) {
            Schema::create('match_connection_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignUlid('match_id')->constrained('matches')->cascadeOnDelete();
                $table->foreignId('match_player_id')->constrained()->cascadeOnDelete();
                $table->string('event_type', 40);
                $table->dateTime('occurred_at');
                $table->json('metadata_json')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['match_id', 'occurred_at']);
            });
        }

        if (! Schema::hasTable('match_integrity_checks')) {
            Schema::create('match_integrity_checks', function (Blueprint $table): void {
                $table->id();
                $table->foreignUlid('match_id')->constrained('matches')->cascadeOnDelete();
                $table->dateTime('checked_at');
                $table->string('status', 32)->index();
                $table->unsignedBigInteger('snapshot_version')->nullable();
                $table->unsignedBigInteger('final_version')->nullable();
                $table->string('first_error_code', 64)->nullable();
                $table->json('summary_json');
                $table->timestamp('created_at')->useCurrent();
                $table->index(['match_id', 'checked_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('match_integrity_checks');
        Schema::dropIfExists('match_connection_events');
        Schema::dropIfExists('technical_abandonment_requests');
        if (! Schema::hasIndex('match_actions', ['actor_user_id'])) {
            Schema::table('match_actions', fn (Blueprint $table) => $table->index('actor_user_id', 'match_actions_actor_fk_support'));
        }
        if (Schema::hasIndex('match_actions', ['actor_user_id', 'created_at'])) {
            Schema::table('match_actions', fn (Blueprint $table) => $table->dropIndex(['actor_user_id', 'created_at']));
        }
        if (Schema::hasColumn('match_snapshots', 'action_sequence')) {
            Schema::table('match_snapshots', function (Blueprint $table): void {
                $table->dropIndex(['match_id', 'action_sequence']);
                $table->dropColumn('action_sequence');
            });
        }
        if (! Schema::hasIndex('match_players', ['user_id'])) {
            Schema::table('match_players', fn (Blueprint $table) => $table->index('user_id', 'match_players_user_fk_support'));
        }
        if (Schema::hasColumn('match_players', 'last_seen_at')) {
            Schema::table('match_players', function (Blueprint $table): void {
                $table->dropIndex(['user_id', 'updated_at']);
                $table->dropIndex(['last_seen_at']);
                $table->dropColumn(['last_seen_at', 'connection_state', 'reconnection_count']);
            });
        }
        if (Schema::hasColumn('matches', 'result_type')) {
            Schema::table('matches', function (Blueprint $table): void {
                $table->dropIndex(['status', 'finished_at']);
                $table->dropIndex(['integrity_status']);
                $table->dropConstrainedForeignId('finalized_by_action_id');
                $table->dropConstrainedForeignId('winner_user_id');
                $table->dropConstrainedForeignId('loser_user_id');
                $table->dropColumn(['result_type', 'finish_reason', 'final_state_version', 'integrity_status', 'integrity_error_code']);
            });
        }
    }
};
