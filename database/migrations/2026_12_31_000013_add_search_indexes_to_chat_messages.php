<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->index(['deleted_at', 'channel_id', 'created_at'], 'chat_messages_search_channel_idx');
            $table->index(['deleted_at', 'conversation_id', 'created_at'], 'chat_messages_search_dm_idx');
            $table->index(['deleted_at', 'sender_id', 'created_at'], 'chat_messages_search_sender_idx');
            $table->index(['deleted_at', 'is_pinned', 'created_at'], 'chat_messages_search_pinned_idx');
            $table->index(['parent_id', 'created_at'], 'chat_messages_thread_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropIndex('chat_messages_search_channel_idx');
            $table->dropIndex('chat_messages_search_dm_idx');
            $table->dropIndex('chat_messages_search_sender_idx');
            $table->dropIndex('chat_messages_search_pinned_idx');
            $table->dropIndex('chat_messages_thread_created_idx');
        });
    }
};
