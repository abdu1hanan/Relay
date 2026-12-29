<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_channels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('visibility', 20)->default('public'); // public | private
            $table->string('post_policy', 20)->default('all_members'); // all_members | admins_only | selected
            $table->unsignedBigInteger('created_by')->index();
            $table->boolean('is_archived')->default(false);
            $table->timestamps();
        });

        Schema::create('chat_channel_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->string('target_type', 20); // role | department | user
            $table->unsignedBigInteger('target_id');
            $table->boolean('can_view')->default(true);
            $table->boolean('can_post')->default(true);

            $table->unique(['channel_id', 'target_type', 'target_id'], 'chat_channel_perm_unique');
            $table->index(['target_type', 'target_id'], 'chat_channel_perm_target_idx');
        });

        Schema::create('chat_channel_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->timestamp('last_read_at')->nullable();

            $table->unique(['channel_id', 'user_id']);
        });

        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_one_id');
            $table->unsignedBigInteger('user_two_id');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['user_one_id', 'user_two_id']);
            $table->index('user_two_id');
        });

        Schema::create('chat_dm_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->timestamp('last_read_at')->nullable();

            $table->unique(['conversation_id', 'user_id']);
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->nullable()->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('chat_conversations')->cascadeOnDelete();
            $table->unsignedBigInteger('sender_id')->index();
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['channel_id', 'created_at']);
            $table->index(['conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_dm_reads');
        Schema::dropIfExists('chat_conversations');
        Schema::dropIfExists('chat_channel_reads');
        Schema::dropIfExists('chat_channel_permissions');
        Schema::dropIfExists('chat_channels');
    }
};
