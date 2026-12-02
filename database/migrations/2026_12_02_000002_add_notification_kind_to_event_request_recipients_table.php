<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_request_recipients', function (Blueprint $table) {
            $table->string('notification_kind')->nullable()->after('read_at');
        });
    }

    public function down(): void
    {
        Schema::table('event_request_recipients', function (Blueprint $table) {
            $table->dropColumn('notification_kind');
        });
    }
};
