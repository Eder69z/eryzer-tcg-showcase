<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->string('rules_version', 80)->nullable()->after('format_code');
            $table->string('rules_corpus_hash', 64)->nullable()->after('rules_version');
            $table->json('rules_snapshot')->nullable()->after('rules_corpus_hash');
        });

        Schema::table('matches', function (Blueprint $table): void {
            $table->string('rules_corpus_hash', 64)->nullable()->after('rules_version');
            $table->json('rules_snapshot')->nullable()->after('rules_corpus_hash');
        });
    }

    public function down(): void
    {
        Schema::table('matches', fn (Blueprint $table) => $table->dropColumn([
            'rules_corpus_hash',
            'rules_snapshot',
        ]));
        Schema::table('rooms', fn (Blueprint $table) => $table->dropColumn([
            'rules_version',
            'rules_corpus_hash',
            'rules_snapshot',
        ]));
    }
};
