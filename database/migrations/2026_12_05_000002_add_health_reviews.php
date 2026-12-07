<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pat_health_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('pat_health_profiles', 'medical_history')) {
                $table->json('medical_history')->nullable()->after('structured_checklist');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'self_reported_medical_history')) {
                $table->json('self_reported_medical_history')->nullable()->after('medical_history');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'self_reported_allergies')) {
                $table->text('self_reported_allergies')->nullable()->after('current_medications');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'self_reported_medical_conditions')) {
                $table->text('self_reported_medical_conditions')->nullable()->after('self_reported_allergies');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'self_reported_current_medications')) {
                $table->text('self_reported_current_medications')->nullable()->after('self_reported_medical_conditions');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'self_reported_at')) {
                $table->dateTime('self_reported_at')->nullable()->after('self_reported_current_medications');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'self_reported_by_user_id')) {
                $table->unsignedInteger('self_reported_by_user_id')->nullable()->after('self_reported_at');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'blood_pressure')) {
                $table->string('blood_pressure', 20)->nullable()->after('blood_type');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'clinical_reviewed_at')) {
                $table->dateTime('clinical_reviewed_at')->nullable()->after('last_reviewed_at');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'last_review_source')) {
                $table->string('last_review_source', 20)->nullable()->after('clinical_reviewed_at');
            }
        });

        if (! Schema::hasTable('pat_health_reviews')) {
            Schema::create('pat_health_reviews', function (Blueprint $table) {
                $table->increments('health_review_id');
                $table->unsignedInteger('patient_id');
                $table->unsignedInteger('appointment_id')->nullable();
                $table->enum('review_type', ['full', 'no_changes', 'correction']);
                $table->enum('source', ['patient', 'staff', 'dentist']);
                $table->unsignedInteger('user_id')->nullable();
                $table->boolean('is_guardian')->default(false);
                $table->string('guardian_name', 150)->nullable();
                $table->string('guardian_relationship', 100)->nullable();
                $table->string('guardian_contact_number', 20)->nullable();
                $table->string('guardian_occupation', 150)->nullable();
                $table->boolean('guardian_confirmed')->default(false);
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->json('changed_fields')->nullable();
                $table->dateTime('reviewed_at');
                $table->dateTime('created_at')->useCurrent();

                $table->foreign('patient_id')->references('patient_id')->on('pat_patients');
                $table->foreign('appointment_id')->references('appointment_id')->on('apt_appointments');
                $table->foreign('user_id')->references('user_id')->on('usr_users');
                $table->index(['patient_id', 'reviewed_at'], 'idx_pat_health_reviews_patient_date');
            });
        }

        if (! Schema::hasColumn('apt_appointments', 'booking_mode')) {
            Schema::table('apt_appointments', function (Blueprint $table) {
                $table->enum('booking_mode', ['online', 'at_clinic'])
                    ->default('online')
                    ->after('is_emergency');
            });
        }

        DB::table('sys_settings')->updateOrInsert(
            ['setting_key' => 'health_review_months'],
            ['setting_value' => '6', 'description' => 'Months before a patient health review is due again']
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('pat_health_reviews')) {
            Schema::drop('pat_health_reviews');
        }

        Schema::table('pat_health_profiles', function (Blueprint $table) {
            $columns = array_values(array_filter([
                'medical_history', 'self_reported_medical_history', 'self_reported_allergies',
                'self_reported_medical_conditions', 'self_reported_current_medications',
                'self_reported_at', 'self_reported_by_user_id', 'blood_pressure',
                'clinical_reviewed_at', 'last_review_source',
            ], fn ($column) => Schema::hasColumn('pat_health_profiles', $column)));
            if ($columns) {
                $table->dropColumn($columns);
            }
        });

        if (Schema::hasColumn('apt_appointments', 'booking_mode')) {
            Schema::table('apt_appointments', fn (Blueprint $table) => $table->dropColumn('booking_mode'));
        }

        DB::table('sys_settings')->where('setting_key', 'health_review_months')->delete();
    }
};
