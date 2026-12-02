<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planning_office_advisories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('office_advisory_no')->nullable();
            $table->string('series_text')->nullable();
            $table->string('subject');
            $table->text('event_for')->nullable();
            $table->text('attention_to')->nullable();
            $table->string('memo_path')->nullable();
            $table->string('memo_original_name')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planning_office_advisories');
    }
};
