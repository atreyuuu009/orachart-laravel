<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Discount;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Service;
use App\Services\BillingService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Billing: the single place bills are created — for a completed appointment
 * (auto-filled from the visit) or manually for any patient.
 *
 * PaymentService writes the pay_* rows; cash verifies instantly while other
 * methods wait in /payments for verification. Staff and admins only.
 */
class BillingController extends Controller
{
    private const METHODS = ['cash', 'gcash', 'bank_transfer', 'card', 'hmo', 'other'];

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
            ->orderByDesc('payment_id')
            ->limit(10)
            ->get();

        return view('billing.index', compact('needsBilling', 'recentPayments'));
    }

    /** Manual bill: any patient, no appointment attached. */
    public function create(Request $request, BillingService $billing)
    {
        $this->authorizeBilling($request);

        return view('billing.show', [
            'appointment' => null,
            'patient' => null,
            'patients' => Patient::orderBy('last_name')->orderBy('first_name')->get(),
            'items' => filled(old('items')) ? $billing->presentItems(old('items')) : [],
            'serviceOptions' => $this->serviceOptions(),
            'discounts' => Discount::where('is_active', 1)->orderBy('discount_name')->get(),
        ]);
    }

    public function storeManual(Request $request, PaymentService $payments)
    {
        $this->authorizeBilling($request);

        $payment = $payments->create($this->validateBill($request, true), (int) $request->user()->user_id);

        return redirect()
            ->route('payments.show', $payment)
            ->with('status', $this->storedMessage($payment));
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
            return redirect()
                ->route('payments.show', $existing)
                ->with('status', 'This appointment has already been billed.');
        }

        $items = filled(old('items'))
            ? $billing->presentItems(old('items'))
            : $billing->autofillItems($appointment);

        return view('billing.show', [
            'appointment' => $appointment,
            'patient' => $appointment->patient,
            'patients' => null,
            'items' => $items,
            'serviceOptions' => $this->serviceOptions(),
            'discounts' => Discount::where('is_active', 1)->orderBy('discount_name')->get(),
        ]);
    }

    public function store(Request $request, Appointment $appointment, PaymentService $payments)
    {
        $this->authorizeBilling($request);

        if (Payment::where('appointment_id', $appointment->appointment_id)->exists()) {
            return back()
                ->withInput()
                ->withErrors(['appointment' => 'This appointment has already been billed. Open the bill instead.']);
        }

        $data = $this->validateBill($request, false);
        $data['patient_id'] = $appointment->patient_id;
        $data['appointment_id'] = $appointment->appointment_id;

        $payment = $payments->create($data, (int) $request->user()->user_id);

        return redirect()
            ->route('payments.show', $payment)
            ->with('status', $this->storedMessage($payment));
    }

    /** Backwards-compatible receipt URL: appointment bills resolve to their payment. */
    public function receipt(Request $request, Appointment $appointment)
    {
        $this->authorizeBilling($request);

        $payment = Payment::with(['patient', 'appointment.service', 'discount', 'items.service', 'receipt.issuedBy'])
            ->where('appointment_id', $appointment->appointment_id)
            ->first();

        abort_unless($payment && $payment->receipt, 404, 'No receipt has been issued for this appointment yet.');

        return view('payments.receipt', ['payment' => $payment]);
    }

    // ---------------------------------------------------------------- helpers
    private function authorizeBilling(Request $request): void
    {
        abort_unless($request->user()->hasRole('admin', 'clinic_staff'), 403);
    }

    private function serviceOptions()
    {
        return Service::where('is_active', 1)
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
    }

    /** Payload shared by appointment and manual bills; PaymentService::create() consumes it. */
    private function validateBill(Request $request, bool $manual): array
    {
        return $request->validate([
            'patient_id' => $manual
                ? ['required', 'integer', 'exists:pat_patients,patient_id']
                : ['nullable'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_id' => ['required', 'integer', 'exists:svc_services,service_id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.unit_price_amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'items.*.tooth_number' => ['nullable', 'integer', 'exists:odo_teeth,tooth_number'],
            'discount_type' => ['required', Rule::in(['none', 'preset', 'custom_percent', 'custom_amount'])],
            'discount_id' => ['nullable', 'required_if:discount_type,preset', Rule::exists('pay_discounts', 'discount_id')->where(fn ($query) => $query->where('is_active', 1))],
            'custom_discount_value' => ['nullable', 'required_if:discount_type,custom_percent,custom_amount', 'numeric', 'gt:0', Rule::when($request->input('discount_type') === 'custom_percent', ['lte:100'])],
            'discount_reason' => ['nullable', 'required_if:discount_type,custom_percent,custom_amount', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in(self::METHODS)],
            'payment_date' => ['required', 'date'],
            'amount_paid' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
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
            'amount_paid.gt' => 'Enter an amount greater than zero.',
        ]);
    }

    private function storedMessage(Payment $payment): string
    {
        if ($payment->status === 'verified') {
            return 'Payment recorded and receipt '.($payment->receipt?->receipt_number ?? '').' issued.';
        }

        return 'Bill recorded. The '.str_replace('_', ' ', $payment->payment_method).' payment is awaiting verification.';
    }
}
