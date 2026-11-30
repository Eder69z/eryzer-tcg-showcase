<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_trigger_instances', function (Blueprint $table): void {
            $table->foreignUlid('effect_definition_id')
                ->nullable()
                ->after('definition_hash')
                ->constrained('card_effect_definitions')
                ->nullOnDelete();
            $table->foreignId('effect_version_id')
                ->nullable()
                ->after('effect_definition_id')
                ->constrained('card_effect_versions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('match_trigger_instances', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('effect_version_id');
            $table->dropConstrainedForeignId('effect_definition_id');
        });
    }
};
