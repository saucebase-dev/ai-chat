<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Migrations\AiMigration;

/**
 * When the user pinned the chat: pinned chats lead the sidebar's list.
 */
return new class extends AiMigration
{
    public function up(): void
    {
        $table = config('ai.conversations.tables.conversations', 'agent_conversations');

        if (! Schema::hasColumn($table, 'pinned_at')) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->timestamp('pinned_at')->nullable());
        }
    }

    public function down(): void
    {
        $table = config('ai.conversations.tables.conversations', 'agent_conversations');

        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('pinned_at'));
    }
};
