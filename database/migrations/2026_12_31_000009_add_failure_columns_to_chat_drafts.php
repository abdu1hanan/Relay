<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_drafts', function (Blueprint $table) {
            $table->timestamp('failed_at')->nullable()->after('scheduled_at');
            $table->string('failure_reason', 255)->nullable()->after('failed_at');
        });
    }

    public function down(): void
    {
        Schema::table('chat_drafts', function (Blueprint $table) {
            $table->dropColumn(['failed_at', 'failure_reason']);
        });
    }
};
