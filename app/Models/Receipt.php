<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Receipt extends Model
{
    protected $table = 'pay_receipts';
    protected $primaryKey = 'receipt_id';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['issued_at' => 'datetime'];

    public function payment() { return $this->belongsTo(Payment::class, 'payment_id'); }
    public function issuedBy() { return $this->belongsTo(User::class, 'issued_by_user_id'); }

    /** Next receipt number, e.g. OR-2026-00001. Call inside a transaction. */
    public static function nextNumber(): string
    {
        $year = now()->year;
        $numbers = static::where('receipt_number', 'like', "OR-$year-%")
            ->lockForUpdate()
            ->pluck('receipt_number');

        $n = $numbers->map(function (string $number) use ($year) {
            return preg_match('/^OR-'.$year.'-(\d+)$/', $number, $matches) ? (int) $matches[1] : 0;
        })->max() + 1;

        return sprintf('OR-%d-%05d', $year, $n);
    }
}
