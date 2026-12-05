<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\Service;
use App\Services\BillingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Task 3: billing for a finished procedure.
 *
 * Staff and admins bill completed appointments. Dentists and patients have no
 * access to this screen.
 */
class BillingController extends Controller
{
    private const METHODS = ['cash', 'gcash', 'bank_transfer', 'card', 'other'];

    public function index(Request $request)
    {
        $this->authorizeBilling($request);

        $needsBilling = Appointment::with(['patient', 'service', 'dentist.user', 'visitRecord'])
            ->where('status', 'completed')
            ->whereDoesntHave('payments')
            ->orderByDesc('start_at')
            ->orderByDesc('appointment_id')
            ->paginate(20);

        $recentPayments = Payment::with(['patient', 'appointment.service', 'receipt'])
            ->whereNotNull('appointment_id')
            ->orderByDesc('payment_id')
            ->limit(10)
            ->get();

        return view('billing.index', compact('needsBilling', 'recentPayments'));
    }

    public function show(Request $request, Appointment $appointment, BillingService $billing)
    {
        $this->authorizeBilling($request);

        $appointment->load(['patient', 'service.category', 'dentist.user', 'visitRecord']);
        abort_unless(
            $appointment->status === 'completed',
            404,
            'Only finished procedures can be billed.'
        );

        $existing = Payment::where('appointment_id', $appointment->appointment_id)->first();
        if ($existing) {
            if ($existing->receipt()->exists()) {
                return redirect()
                    ->route('billing.receipt', $appointment)
                    ->with('status', 'This appointment is already billed. Its receipt is shown below.');
            }

            return redirect()
                ->route('billing.index')
                ->withErrors(['appointment' => 'This appointment has already been billed.']);
        }

        $items = filled(old('items'))
            ? $billing->presentItems(old('items'))
            : $billing->autofillItems($appointment);

        $serviceOptions = Service::where('is_active', 1)
            ->orderBy('service_name')
            ->get()
            ->map(fn (Service $service) => [
                'id' => (int) $service->service_id,
                'name' => $service->service_name,
                'price' => (float) $service->price_min_amount,
                'max' => $service->price_max_amount !== null ? (float) $service->price_max_amount : null,
                'extra' => (float) ($service->additional_unit_price_amount ?? 0),
                'unit' => $service->pricing_unit,
                'is_addon' => (bool) $service->is_addon,
            ])
            ->values();

        $discounts = Discount::where('is_active', 1)->orderBy('discount_name')->get();

        return view('billing.show', [
            'appointment' => $appointment,
            'patient' => $appointment->patient,
            'items' => $items,
            'serviceOptions' => $serviceOptions,
            'discounts' => $discounts,
        ]);
    }

    public function store(Request $request, Appointment $appointment, BillingService $billing)
    {
        $this->authorizeBilling($request);

        if (Payment::where('appointment_id', $appointment->appointment_id)->exists()) {
            return back()
                ->withInput()
                ->withErrors(['appointment' => 'This appointment has already been billed. Open its receipt instead.']);
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_id' => ['required', 'integer', 'exists:svc_services,service_id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.unit_price_amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'items.*.tooth_number' => ['nullable', 'integer', 'exists:odo_teeth,tooth_number'],
            'discount_id' => ['nullable', 'integer', Rule::exists('pay_discounts', 'discount_id')->where(fn ($query) => $query->where('is_active', 1))],
            'payment_method' => ['required', Rule::in(self::METHODS)],
            'payment_date' => ['required', 'date'],
            'amount_paid' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'invoice_number' => ['nullable', 'string', 'max:50', 'unique:pay_payments,invoice_number'],
        ], [
            'items.required' => 'Add at least one service line before saving.',
            'items.min' => 'Add at least one service line before saving.',
            'items.*.service_id.required' => 'Choose a service for every line.',
            'items.*.service_id.exists' => 'One of the selected services no longer exists.',
            'items.*.quantity.min' => 'Quantity must be at least 1.',
            'items.*.tooth_number.exists' => 'That tooth number is not in the odontogram.',
            'invoice_number.unique' => 'That invoice number is already in use. Please enter a different one.',
            'amount_paid.required' => 'Enter the amount received.',
            'amount_paid.numeric' => 'Enter a valid amount received.',
        ]);

        $payment = $billing->create($appointment, $data, (int) $request->user()->user_id);

        return redirect()
            ->route('billing.receipt', $appointment)
            ->with('status', 'Payment recorded and receipt '.$payment->receipt->receipt_number.' issued.');
    }

    public function receipt(Request $request, Appointment $appointment)
    {
        $this->authorizeBilling($request);

        $payment = Payment::with(['patient', 'appointment.service', 'discount', 'items.service', 'receipt.issuedBy'])
            ->where('appointment_id', $appointment->appointment_id)
            ->first();

        abort_unless($payment && $payment->receipt, 404, 'No receipt has been issued for this appointment yet.');

        return view('billing.receipt', ['payment' => $payment, 'appointment' => $appointment]);
    }

    private function authorizeBilling(Request $request): void
    {
        abort_unless($request->user()->hasRole('admin', 'clinic_staff'), 403);
    }
}
