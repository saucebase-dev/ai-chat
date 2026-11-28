<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Migrations\AiMigration;

/**
 * When the user named the chat themselves: generated titles leave it alone from then on.
 */
return new class extends AiMigration
{
    public function up(): void
    {
        $table = config('ai.conversations.tables.conversations', 'agent_conversations');

        if (! Schema::hasColumn($table, 'renamed_at')) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->timestamp('renamed_at')->nullable());
        }
    }

    public function down(): void
    {
        $table = config('ai.conversations.tables.conversations', 'agent_conversations');

        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('renamed_at'));
    }
};
