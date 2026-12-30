<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->boolean('is_pinned')->default(false)->after('body');
            $table->unsignedBigInteger('pinned_by')->nullable()->after('is_pinned');
            $table->timestamp('pinned_at')->nullable()->after('pinned_by');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn(['is_pinned', 'pinned_by', 'pinned_at']);
        });
    }
};
