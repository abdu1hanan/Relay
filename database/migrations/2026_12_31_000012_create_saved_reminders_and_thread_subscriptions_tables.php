<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('chat_channel_reads', 'unread_from_message_id')) {
            Schema::table('chat_channel_reads', function (Blueprint $table) {
                $table->unsignedBigInteger('unread_from_message_id')->nullable()->after('last_read_at');
            });
        }

        if (! Schema::hasColumn('chat_dm_reads', 'unread_from_message_id')) {
            Schema::table('chat_dm_reads', function (Blueprint $table) {
                $table->unsignedBigInteger('unread_from_message_id')->nullable()->after('last_read_at');
            });
        }

        if (! Schema::hasTable('chat_saved_messages')) {
            Schema::create('chat_saved_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->foreignId('message_id')->constrained('chat_messages')->cascadeOnDelete();
                $table->timestamp('created_at')->nullable();

                $table->unique(['user_id', 'message_id'], 'chat_saved_msg_unique');
            });
        }

        if (! Schema::hasTable('chat_message_reminders')) {
            Schema::create('chat_message_reminders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->foreignId('message_id')->constrained('chat_messages')->cascadeOnDelete();
                $table->timestamp('remind_at');
                $table->timestamp('notified_at')->nullable();
                $table->timestamp('dismissed_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'notified_at', 'remind_at'], 'chat_msg_reminders_due_idx');
            });
        }

        if (! Schema::hasTable('chat_thread_subscriptions')) {
            Schema::create('chat_thread_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('message_id')->constrained('chat_messages')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id')->index();
                $table->boolean('is_subscribed')->default(true);
                $table->timestamps();

                $table->unique(['message_id', 'user_id'], 'chat_thread_sub_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_thread_subscriptions');
        Schema::dropIfExists('chat_message_reminders');
        Schema::dropIfExists('chat_saved_messages');

        if (Schema::hasColumn('chat_dm_reads', 'unread_from_message_id')) {
            Schema::table('chat_dm_reads', function (Blueprint $table) {
                $table->dropColumn('unread_from_message_id');
            });
        }

        if (Schema::hasColumn('chat_channel_reads', 'unread_from_message_id')) {
            Schema::table('chat_channel_reads', function (Blueprint $table) {
                $table->dropColumn('unread_from_message_id');
            });
        }
    }
};
