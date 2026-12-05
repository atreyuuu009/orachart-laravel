<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Discount;
use App\Models\OdoFinding;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Service;
use App\Support\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Task 3: turn a completed appointment into a bill + receipt.
 *
 * Only the existing pay_* tables are used. Line totals are always recalculated
 * here; the browser values are treated as suggestions only.
 */
class BillingService
{
    /** First item on the billing screen, auto-filled from the visit's service and findings. */
    public function autofillItems(Appointment $appointment): array
    {
        $service = $appointment->service;
        if (! $service) {
            return [];
        }

        $quantity = 1;
        $tooth = null;
        $findings = $this->matchingFindings($appointment, $service);

        if ($findings->isNotEmpty()) {
            // A filling is priced per surface; each finding is one treated surface.
            // Everything else (RCT, extraction, etc.) is priced per tooth.
            $quantity = $service->pricing_unit === 'per_surface'
                ? $findings->count()
                : max(1, $findings->pluck('tooth_number')->unique()->count());
            $tooth = $findings->first()->tooth_number;
        }

        return [[
            'service_id' => (int) $service->service_id,
            'tooth_number' => $tooth !== null ? (int) $tooth : null,
            'quantity' => max(1, (int) $quantity),
            'unit_price_amount' => $this->unitPrice($service, max(1, (int) $quantity)),
            'needs_actual_price' => $this->needsActualPrice($service),
        ]];
    }

    /** Re-shape submitted items for re-rendering the form after a validation error. */
    public function presentItems(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $service = Service::find((int) ($row['service_id'] ?? 0));
            $out[] = [
                'service_id' => (int) ($row['service_id'] ?? 0),
                'tooth_number' => filled($row['tooth_number'] ?? null) ? (int) $row['tooth_number'] : null,
                'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
                'unit_price_amount' => round((float) ($row['unit_price_amount'] ?? 0), 2),
                'needs_actual_price' => $service ? $this->needsActualPrice($service) : false,
            ];
        }

        return $out;
    }

    /** Create pay_payments + pay_payment_items + pay_receipts atomically. */
    public function create(Appointment $appointment, array $data, int $userId): Payment
    {
        return DB::transaction(function () use ($appointment, $data, $userId) {
            // Serialise billing attempts for the same appointment.
            $locked = Appointment::whereKey($appointment->appointment_id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'completed') {
                throw ValidationException::withMessages([
                    'appointment' => 'Only finished procedures can be billed.',
                ]);
            }

            if (Payment::where('appointment_id', $locked->appointment_id)->exists()) {
                throw ValidationException::withMessages([
                    'appointment' => 'This appointment has already been billed. Open its receipt instead.',
                ]);
            }

            $invoice = filled($data['invoice_number'] ?? null) ? trim((string) $data['invoice_number']) : null;
            if ($invoice !== null && Payment::where('invoice_number', $invoice)->exists()) {
                throw ValidationException::withMessages([
                    'invoice_number' => 'That invoice number is already in use. Please enter a different one.',
                ]);
            }

            $items = $this->buildItems($data['items']);
            $subtotal = round(array_sum(array_column($items, 'line_total_amount')), 2);

            $discount = null;
            $discountAmount = 0.0;
            if (! empty($data['discount_id'])) {
                $discount = Discount::where('is_active', 1)->findOrFail($data['discount_id']);
                $discountAmount = round($subtotal * (float) $discount->discount_percent / 100, 2);
            }

            $total = round(max(0, $subtotal - $discountAmount), 2);
            $paid = round((float) $data['amount_paid'], 2);

            if ($paid < 0 || $paid > $total) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'Amount paid must be between ₱0.00 and the bill total of '.$this->money($total).'.',
                ]);
            }

            $payment = Payment::create([
                'patient_id' => $locked->patient_id,
                'appointment_id' => $locked->appointment_id,
                'invoice_number' => $invoice,
                'subtotal_amount' => $subtotal,
                'discount_id' => $discount?->discount_id,
                'discount_amount' => $discountAmount,
                'total_amount' => $total,
                'amount_paid' => $paid,
                'balance_amount' => round($total - $paid, 2),
                'payment_method' => $data['payment_method'],
                'payment_date' => $data['payment_date'],
                'status' => 'verified',
                'recorded_by_user_id' => $userId,
                'verified_by_user_id' => $userId,
                'verified_at' => now(),
            ]);

            foreach ($items as $item) {
                $payment->items()->create($item);
            }

            $receipt = Receipt::create([
                'payment_id' => $payment->payment_id,
                'receipt_number' => Receipt::nextNumber(),
                'issued_by_user_id' => $userId,
            ]);

            Audit::log(
                'create',
                'pay_payments',
                $payment->payment_id,
                'Billing recorded for appointment #'.$locked->appointment_id,
                null,
                [
                    'appointment_id' => $locked->appointment_id,
                    'subtotal_amount' => $subtotal,
                    'discount_id' => $discount?->discount_id,
                    'discount_amount' => $discountAmount,
                    'total_amount' => $total,
                    'amount_paid' => $paid,
                    'balance_amount' => (float) $payment->balance_amount,
                    'payment_method' => $payment->payment_method,
                    'receipt_number' => $receipt->receipt_number,
                ]
            );

            return $payment->load('patient', 'appointment.service', 'discount', 'items.service', 'receipt.issuedBy');
        });
    }

    private function buildItems(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $service = Service::findOrFail($row['service_id']);
            $quantity = max(1, (int) $row['quantity']);
            $unit = round((float) $row['unit_price_amount'], 2);

            if ($unit < 0) {
                throw ValidationException::withMessages([
                    'items' => 'Unit prices cannot be negative.',
                ]);
            }

            $out[] = [
                'service_id' => $service->service_id,
                'tooth_number' => filled($row['tooth_number'] ?? null) ? (int) $row['tooth_number'] : null,
                'quantity' => $quantity,
                'unit_price_amount' => $unit,
                'line_total_amount' => round($quantity * $unit, 2),
            ];
        }

        return $out;
    }

    /**
     * Findings from THIS visit that clearly correspond to the booked service.
     * Only treatments recorded against the visit are considered, never older chart state.
     */
    private function matchingFindings(Appointment $appointment, Service $service): Collection
    {
        $visitId = $appointment->visitRecord?->visit_record_id;
        if (! $visitId) {
            return collect();
        }

        $text = strtolower($service->service_name.' '.($service->category?->category_name ?? ''));
        $codes = match (true) {
            str_contains($text, 'root canal'), str_contains($text, 'rct') => ['RCT'],
            str_contains($text, 'filling'), str_contains($text, 'restoration'),
            str_contains($text, 'inlay'), str_contains($text, 'onlay'), str_contains($text, 'overlay') => ['FILLING'],
            str_contains($text, 'extraction') => ['EXTRACTED'],
            str_contains($text, 'sealant') => ['SEALANT'],
            str_contains($text, 'crown') => ['CROWN'],
            str_contains($text, 'veneer') => ['VENEER'],
            str_contains($text, 'implant') => ['IMPLANT'],
            str_contains($text, 'brace'), str_contains($text, 'orthodontic') => ['BRACES'],
            default => [],
        };

        if ($codes === []) {
            return collect();
        }

        return OdoFinding::with('condition')
            ->where('visit_record_id', $visitId)
            ->whereHas('condition', fn ($query) => $query->whereIn('code', $codes))
            ->orderBy('finding_id')
            ->get();
    }

    /**
     * Filling prices are "first surface at price_min, every extra surface at
     * additional_unit_price". The line still stores qty x unit, so we store a
     * blended unit price. The screen shows the breakdown as a hint.
     */
    private function unitPrice(Service $service, int $quantity): float
    {
        $min = (float) $service->price_min_amount;
        $extra = (float) ($service->additional_unit_price_amount ?? 0);

        if ($service->pricing_unit === 'per_surface' && $extra > 0) {
            $total = $min + max(0, $quantity - 1) * $extra;

            return round($total / max(1, $quantity), 2);
        }

        return round($min, 2);
    }

    private function needsActualPrice(Service $service): bool
    {
        return $service->price_max_amount !== null || (float) $service->price_min_amount <= 0;
    }

    private function money(float $value): string
    {
        return '₱'.number_format($value, 2);
    }
}
