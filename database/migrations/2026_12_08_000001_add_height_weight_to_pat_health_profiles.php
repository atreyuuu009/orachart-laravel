<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pat_health_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('pat_health_profiles', 'height_cm')) {
                $table->decimal('height_cm', 5, 2)->nullable()->after('oral_history');
            }
            if (! Schema::hasColumn('pat_health_profiles', 'weight_kg')) {
                $table->decimal('weight_kg', 5, 2)->nullable()->after('height_cm');
            }
        });
    }

    public function down(): void
    {
        $columns = array_filter(
            ['height_cm', 'weight_kg'],
            fn (string $column) => Schema::hasColumn('pat_health_profiles', $column)
        );

        if ($columns !== []) {
            Schema::table('pat_health_profiles', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
