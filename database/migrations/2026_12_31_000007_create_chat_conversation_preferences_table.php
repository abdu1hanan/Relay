<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_conversation_preferences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('channel_id')->nullable()->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('chat_conversations')->cascadeOnDelete();
            $table->string('notification_level', 20)->default('all'); // all | mentions | muted
            $table->timestamp('muted_until')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'channel_id'], 'chat_conv_pref_user_channel_unique');
            $table->unique(['user_id', 'conversation_id'], 'chat_conv_pref_user_dm_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_conversation_preferences');
    }
};
