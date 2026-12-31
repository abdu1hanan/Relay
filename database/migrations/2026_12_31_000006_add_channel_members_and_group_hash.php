<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_channel_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('role', 20)->default('member'); // owner | admin | member
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();

            $table->unique(['channel_id', 'user_id']);
            $table->index(['channel_id', 'left_at']);
        });

        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->string('participants_hash', 64)->nullable()->unique()->after('created_by');
        });
    }

    public function down(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->dropUnique(['participants_hash']);
            $table->dropColumn('participants_hash');
        });

        Schema::dropIfExists('chat_channel_members');
    }
};
