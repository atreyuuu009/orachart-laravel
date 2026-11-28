<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE pay_payments MODIFY payment_method ENUM('cash','gcash','bank_transfer','card','hmo','other') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('pay_payments')->where('payment_method', 'hmo')->update(['payment_method' => 'other']);
            DB::statement("ALTER TABLE pay_payments MODIFY payment_method ENUM('cash','gcash','bank_transfer','card','other') NOT NULL");
        }
    }
};
