<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('conversation_id')->constrained('chat_messages')->cascadeOnDelete();
            $table->unsignedBigInteger('forwarded_from_message_id')->nullable()->after('parent_id')->index();
            $table->json('forward_metadata')->nullable()->after('mentions');

            $table->index(['parent_id', 'id'], 'chat_messages_parent_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropIndex('chat_messages_parent_id_idx');
            $table->dropIndex(['forwarded_from_message_id']);
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['forwarded_from_message_id', 'forward_metadata']);
        });
    }
};
