<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Discount;
use App\Models\OdoConditionCode;
use App\Models\OdoFinding;
use App\Models\PatVisitRecord;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Service;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BillingFlowTest extends TestCase
{
    use DatabaseTransactions;

    private function makeCompletedAppointment(string $serviceName): array
    {
        $patient = Patient::where('email', 'patient@demo.com')->firstOrFail();
        $service = Service::where('service_name', $serviceName)->firstOrFail();
        $dentist = User::where('email', 'Guda@gmail.com')->firstOrFail()->dentist;
        $start = today()->setTime(14, 0);

        $appointment = Appointment::create([
            'patient_id' => $patient->patient_id,
            'service_id' => $service->service_id,
            'assigned_dentist_id' => $dentist->dentist_id,
            'start_at' => $start,
            'end_at' => $start->copy()->addMinutes((int) $service->duration_minutes + 10),
            'status' => 'completed',
        ]);

        $visit = PatVisitRecord::create([
            'patient_id' => $patient->patient_id,
            'appointment_id' => $appointment->appointment_id,
            'dentist_id' => $dentist->dentist_id,
            'visit_date' => today()->toDateString(),
        ]);

        return [$appointment, $visit, $service, $dentist];
    }

    public function test_autofill_uses_this_visits_filling_findings(): void
    {
        [$appointment, $visit, $service] = $this->makeCompletedAppointment('Filling - Posterior (Molars)');
        $condition = OdoConditionCode::where('code', 'FILLING')->firstOrFail();
        $dentist = User::where('email', 'Guda@gmail.com')->firstOrFail()->dentist;

        foreach (['occlusal', 'mesial'] as $surface) {
            OdoFinding::create([
                'patient_id' => $visit->patient_id,
                'tooth_number' => 36,
                'surface' => $surface,
                'condition_code_id' => $condition->condition_code_id,
                'visit_record_id' => $visit->visit_record_id,
                'recorded_by_dentist_id' => $dentist->dentist_id,
            ]);
        }

        $items = app(BillingService::class)->autofillItems($appointment);

        $this->assertCount(1, $items);
        $this->assertSame((int) $service->service_id, $items[0]['service_id']);
        $this->assertSame(36, $items[0]['tooth_number']);
        $this->assertSame(2, $items[0]['quantity']);
        // First surface ₱800 + second surface ₱600 = ₱1,400 ÷ 2 surfaces = ₱700 each.
        $this->assertEquals(700.0, $items[0]['unit_price_amount']);
    }

    public function test_staff_can_bill_once_and_print_the_receipt(): void
    {
        [$appointment, , $service] = $this->makeCompletedAppointment('Filling - Posterior (Molars)');
        $staff = User::where('role_id', 3)->firstOrFail();
        $patient = Patient::where('email', 'patient@demo.com')->firstOrFail();
        $senior = Discount::where('discount_name', 'Senior Citizen')->firstOrFail();
        $invoice = 'INV-BILL-'.uniqid();

        $this->actingAs($staff)
            ->get(route('billing.show', $appointment))
            ->assertOk()
            ->assertSee($patient->full_name)
            ->assertSee('Filling - Posterior (Molars)')
            ->assertSee('Senior Citizen');

        $payload = [
            'items' => [[
                'service_id' => $service->service_id,
                'tooth_number' => 36,
                'quantity' => 2,
                'unit_price_amount' => 700,
            ]],
            'discount_type' => 'preset',
            'discount_id' => $senior->discount_id,
            'payment_method' => 'cash',
            'payment_date' => today()->toDateString(),
            'amount_paid' => 500,
            'invoice_number' => $invoice,
        ];

        $response = $this->actingAs($staff)
            ->post(route('billing.store', $appointment), $payload);

        $payment = Payment::where('appointment_id', $appointment->appointment_id)->firstOrFail();
        $response->assertRedirect(route('payments.show', $payment))
            ->assertSessionHasNoErrors();

        $this->assertSame('verified', $payment->status);
        $this->assertSame((int) $staff->user_id, (int) $payment->recorded_by_user_id);
        $this->assertEquals(1400.0, (float) $payment->subtotal_amount);
        $this->assertEquals(280.0, (float) $payment->discount_amount);
        $this->assertEquals(1120.0, (float) $payment->total_amount);
        $this->assertEquals(500.0, (float) $payment->amount_paid);
        $this->assertEquals(620.0, (float) $payment->balance_amount);
        $this->assertSame($invoice, $payment->invoice_number);

        $this->assertDatabaseHas('pay_payment_items', [
            'payment_id' => $payment->payment_id,
            'service_id' => $service->service_id,
            'quantity' => 2,
            'line_total_amount' => 1400.00,
        ]);

        $receipt = Receipt::where('payment_id', $payment->payment_id)->firstOrFail();
        $this->assertMatchesRegularExpression('/^OR-\d{4}-\d{5}$/', $receipt->receipt_number);

        $this->assertDatabaseHas('sys_audit_logs', [
            'action_type' => 'create',
            'table_affected' => 'pay_payments',
            'record_id' => (string) $payment->payment_id,
        ]);

        $this->actingAs($staff)
            ->get(route('billing.receipt', $appointment))
            ->assertOk()
            ->assertSee($receipt->receipt_number)
            ->assertSee('1,120.00')
            ->assertSee('Cash')
            ->assertSee($staff->full_name);

        // A second bill for the same appointment is blocked.
        $this->actingAs($staff)
            ->from(route('billing.show', $appointment))
            ->post(route('billing.store', $appointment), $payload)
            ->assertRedirect(route('billing.show', $appointment))
            ->assertSessionHasErrors('appointment');

        $this->assertSame(1, Payment::where('appointment_id', $appointment->appointment_id)->count());

        $this->actingAs($staff)
            ->get(route('billing.show', $appointment))
            ->assertRedirect(route('payments.show', $payment));
    }

    public function test_non_cash_bill_waits_for_verification(): void
    {
        [$appointment, , $service] = $this->makeCompletedAppointment('Simple Extraction');
        $staff = User::where('role_id', 3)->firstOrFail();

        $this->actingAs($staff)
            ->post(route('billing.store', $appointment), [
                'items' => [[
                    'service_id' => $service->service_id,
                    'quantity' => 1,
                    'unit_price_amount' => 1500,
                ]],
                'discount_type' => 'none',
                'payment_method' => 'gcash',
                'payment_date' => today()->toDateString(),
                'amount_paid' => 1500,
            ])
            ->assertSessionHasNoErrors();

        $payment = Payment::where('appointment_id', $appointment->appointment_id)->firstOrFail();

        $this->assertSame('pending_verification', $payment->status);
        $this->assertFalse($payment->receipt()->exists());

        $this->actingAs($staff)
            ->post(route('payments.verify', $payment))
            ->assertRedirect();

        $payment->refresh();
        $this->assertSame('verified', $payment->status);
        $this->assertTrue($payment->receipt()->exists());
    }

    public function test_staff_can_record_a_manual_bill_for_any_patient(): void
    {
        $staff = User::where('role_id', 3)->firstOrFail();
        $patient = Patient::where('email', 'patient@demo.com')->firstOrFail();
        $service = Service::where('is_active', 1)->where('price_min_amount', '>', 0)->firstOrFail();

        $this->actingAs($staff)->get(route('billing.create'))->assertOk()->assertSee('Choose patient');

        $this->actingAs($staff)
            ->post(route('billing.store-manual'), [
                'patient_id' => $patient->patient_id,
                'items' => [[
                    'service_id' => $service->service_id,
                    'quantity' => 1,
                    'unit_price_amount' => 800,
                ]],
                'discount_type' => 'custom_percent',
                'custom_discount_value' => 10,
                'discount_reason' => 'Goodwill adjustment',
                'payment_method' => 'cash',
                'payment_date' => today()->toDateString(),
                'amount_paid' => 720,
            ])
            ->assertSessionHasNoErrors();

        $payment = Payment::where('patient_id', $patient->patient_id)->whereNull('appointment_id')->latest('payment_id')->firstOrFail();

        $this->assertNull($payment->appointment_id);
        $this->assertSame('verified', $payment->status);
        $this->assertEquals(800.0, (float) $payment->subtotal_amount);
        $this->assertEquals(80.0, (float) $payment->discount_amount);
        $this->assertEquals(720.0, (float) $payment->total_amount);
        $this->assertTrue($payment->receipt()->exists());
    }

    public function test_dentists_cannot_access_the_payments_ledger(): void
    {
        $dentist = User::where('email', 'Guda@gmail.com')->firstOrFail();

        $this->actingAs($dentist)->get(route('payments.index'))->assertForbidden();
    }

    public function test_duplicate_invoice_gets_a_friendly_error(): void
    {
        [$first] = $this->makeCompletedAppointment('Simple Extraction');
        [$second, , $secondService] = $this->makeCompletedAppointment('Simple Extraction');
        $staff = User::where('role_id', 3)->firstOrFail();
        $invoice = 'INV-DUP-'.uniqid();

        $payload = [
            'items' => [[
                'service_id' => $secondService->service_id,
                'quantity' => 1,
                'unit_price_amount' => 1000,
            ]],
            'discount_type' => 'none',
            'payment_method' => 'cash',
            'payment_date' => today()->toDateString(),
            'amount_paid' => 1000,
            'invoice_number' => $invoice,
        ];

        $this->actingAs($staff)->post(route('billing.store', $first), $payload)->assertSessionHasNoErrors();

        $this->actingAs($staff)
            ->from(route('billing.show', $second))
            ->post(route('billing.store', $second), $payload)
            ->assertRedirect(route('billing.show', $second))
            ->assertSessionHasErrors('invoice_number');

        $this->assertStringContainsString(
            'already in use',
            session('errors')->first('invoice_number')
        );
    }

    public function test_dentists_and_patients_cannot_access_billing(): void
    {
        [$appointment] = $this->makeCompletedAppointment('Simple Extraction');
        $dentist = User::where('email', 'Guda@gmail.com')->firstOrFail();
        $patient = User::where('role_id', 4)->firstOrFail();

        $this->actingAs($dentist)->get(route('billing.index'))->assertForbidden();
        $this->actingAs($dentist)->get(route('billing.show', $appointment))->assertForbidden();
        $this->actingAs($patient)->get(route('billing.index'))->assertForbidden();
        $this->actingAs($patient)->get(route('billing.show', $appointment))->assertForbidden();
    }

    public function test_staff_dashboard_and_billing_list_show_bill_buttons(): void
    {
        [$appointment] = $this->makeCompletedAppointment('Simple Extraction');
        $staff = User::where('role_id', 3)->firstOrFail();

        $this->actingAs($staff)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Needs Billing')
            ->assertSee(route('billing.show', $appointment), false);

        $this->actingAs($staff)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertSee('Needs billing')
            ->assertSee(route('billing.show', $appointment), false);
    }
}
