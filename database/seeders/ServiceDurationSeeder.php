<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Corrects only the base duration_minutes for the services the clinic
 * confirmed for this task. Idempotent: safe to run repeatedly.
 *
 * The SQL schema file is owned by the PM, so this deliberately does not
 * touch database/schema/orachart_schema_v1.sql.
 */
class ServiceDurationSeeder extends Seeder
{
    public function run(): void
    {
        $durations = [
            'Simple Extraction' => 40,
            'Filling - Posterior (Molars)' => 30,
            'Filling - Anterior' => 30,
        ];

        foreach ($durations as $serviceName => $minutes) {
            Service::where('service_name', $serviceName)->update(['duration_minutes' => $minutes]);
        }
    }
}
