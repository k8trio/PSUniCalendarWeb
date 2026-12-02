<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planning_office_advisories', function (Blueprint $table) {
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
        });

        DB::table('planning_office_advisories')
            ->whereNull('start_date')
            ->update([
                'start_date' => DB::raw('DATE(created_at)'),
                'end_date' => DB::raw('DATE(created_at)'),
            ]);
    }

    public function down(): void
    {
        Schema::table('planning_office_advisories', function (Blueprint $table) {
            $table->dropColumn(['start_date', 'end_date']);
        });
    }
};
