<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('chat_user_presences', 'preferences')) {
            Schema::table('chat_user_presences', function (Blueprint $table) {
                $table->json('preferences')->nullable()->after('notifications_paused_until');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('chat_user_presences', 'preferences')) {
            Schema::table('chat_user_presences', function (Blueprint $table) {
                $table->dropColumn('preferences');
            });
        }
    }
};
