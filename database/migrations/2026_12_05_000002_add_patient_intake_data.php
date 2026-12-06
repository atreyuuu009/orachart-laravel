<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pat_health_profiles', function (Blueprint $table) {
            $table->json('intake_data')->nullable();
            $table->json('reported_intake_data')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pat_health_profiles', function (Blueprint $table) {
            $table->dropColumn(['intake_data', 'reported_intake_data']);
        });
    }
};
