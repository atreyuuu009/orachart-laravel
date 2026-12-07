<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('odo_condition_codes')->updateOrInsert(
            ['code' => 'BABY_TOOTH'],
            [
                'label' => 'Baby tooth',
                'category' => 'condition',
                'applies_to' => 'tooth',
                'color_hex' => '#FF1493',
                'is_active' => 1,
            ]
        );
    }

    public function down(): void
    {
        DB::table('odo_condition_codes')->where('code', 'BABY_TOOTH')->delete();
    }
};
