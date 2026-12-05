<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pat_health_profiles', function (Blueprint $table) {
            $table->text('reported_allergies')->nullable();
            $table->text('reported_medical_conditions')->nullable();
            $table->text('reported_current_medications')->nullable();
            $table->dateTime('guardian_confirmed_at')->nullable();
            $table->string('guardian_name', 150)->nullable();
            $table->string('guardian_relationship', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pat_health_profiles', function (Blueprint $table) {
            $table->dropColumn(['reported_allergies', 'reported_medical_conditions', 'reported_current_medications', 'guardian_confirmed_at', 'guardian_name', 'guardian_relationship']);
        });
    }
};
