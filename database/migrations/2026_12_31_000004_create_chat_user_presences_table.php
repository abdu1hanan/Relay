<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_user_presences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('availability', 20)->default('active'); // active | away | dnd
            $table->boolean('is_manual_away')->default(false);
            $table->string('display_name', 120)->nullable();
            $table->string('avatar_path', 255)->nullable();
            $table->string('status_text', 120)->nullable();
            $table->string('status_emoji', 32)->nullable();
            $table->timestamp('status_expires_at')->nullable();
            $table->timestamp('notifications_paused_until')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_user_presences');
    }
};
