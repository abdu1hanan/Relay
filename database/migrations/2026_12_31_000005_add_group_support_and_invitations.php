<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->unsignedBigInteger('user_one_id')->nullable()->change();
            $table->unsignedBigInteger('user_two_id')->nullable()->change();
            $table->boolean('is_group')->default(false)->after('user_two_id');
            $table->string('name', 120)->nullable()->after('is_group');
            $table->unsignedBigInteger('created_by')->nullable()->after('name');
        });

        Schema::create('chat_conversation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->timestamp('joined_at')->nullable();

            $table->unique(['conversation_id', 'user_id']);
        });

        Schema::create('chat_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_id', 64)->nullable()->index();
            $table->unsignedBigInteger('invited_by')->index();
            $table->string('email', 255)->index();
            $table->string('role', 40)->default('member');
            $table->json('channel_ids')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('token', 64)->unique();
            $table->string('status', 20)->default('pending'); // pending | accepted | revoked
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_invitations');
        Schema::dropIfExists('chat_conversation_participants');

        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->dropColumn(['is_group', 'name', 'created_by']);
        });
    }
};
