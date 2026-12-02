<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planning_office_advisory_recipients', function (Blueprint $table) {
            $table->foreignId('planning_office_advisory_id');
            $table->foreignId('user_id');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->primary(['planning_office_advisory_id', 'user_id']);
            $table->index('user_id');
            $table->foreign('planning_office_advisory_id', 'poar_advisory_fk')
                ->references('id')
                ->on('planning_office_advisories')
                ->cascadeOnDelete();
            $table->foreign('user_id', 'poar_user_fk')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planning_office_advisory_recipients');
    }
};
