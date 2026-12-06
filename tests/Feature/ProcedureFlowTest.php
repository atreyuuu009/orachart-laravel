<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\EmailLog;
use App\Models\OdoConditionCode;
use App\Models\OdoFinding;
use App\Models\PatVisitRecord;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ProcedureFlowTest extends TestCase
{
    use DatabaseTransactions;

    private function dentistUser(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function makeOngoingAppointment(User $dentistUser): array
    {
        $patient = Patient::where('email', 'patient@demo.com')->firstOrFail();
        $service = Service::query()->firstOrFail();
        $start = today()->setTime(10, 0);

        $appointment = Appointment::create([
            'patient_id' => $patient->patient_id,
            'service_id' => $service->service_id,
            'assigned_dentist_id' => $dentistUser->dentist->dentist_id,
            'start_at' => $start,
            'end_at' => $start->copy()->addMinutes((int) $service->duration_minutes + 10),
            'status' => 'confirmed',
        ]);

        $visit = PatVisitRecord::create([
            'patient_id' => $patient->patient_id,
            'appointment_id' => $appointment->appointment_id,
            'dentist_id' => $dentistUser->dentist->dentist_id,
            'visit_date' => today()->toDateString(),
        ]);

        return [$appointment, $visit];
    }

    public function test_staff_cannot_complete_an_ongoing_procedure(): void
    {
        $dentist = $this->dentistUser('Guda@gmail.com');
        [$appointment] = $this->makeOngoingAppointment($dentist);
        $staff = User::where('role_id', 3)->firstOrFail();

        $this->actingAs($staff)
            ->from(route('appointments.index'))
            ->post(route('appointments.complete', $appointment))
            ->assertRedirect(route('appointments.index'))
            ->assertSessionHasErrors('action');

        $this->assertSame('confirmed', $appointment->fresh()->status);
        $this->assertStringContainsString(
            'still in progress',
            session('errors')->first('action')
        );

        // The row action is replaced by a hint, so staff cannot trigger the request at all.
        $html = view('appointments._actions', [
            'a' => $appointment->fresh()->load('patient', 'service', 'dentist'),
            'patientView' => false,
        ])->render();
        $this->assertStringContainsString('Procedure in progress', $html);
        $this->assertStringNotContainsString('Mark completed', $html);
    }

    public function test_procedure_flow(): void
    {
        $dentist = $this->dentistUser('Guda@gmail.com');
        $otherDentist = $this->dentistUser('Soriano@gmail.com');
        $staff = User::where('role_id', 3)->firstOrFail();
        $patientUser = User::where('role_id', 4)->firstOrFail();

        [$appointment, $visit] = $this->makeOngoingAppointment($dentist);

        // 1. Screen loads for the assigned dentist.
        $this->actingAs($dentist)
            ->get(route('procedure.show', $appointment))
            ->assertOk()
            ->assertSee($appointment->patient->full_name);

        // 2. Notes autosave endpoint persists all three fields.
        $this->actingAs($dentist)
            ->patchJson(route('procedure.notes', $appointment), [
                'chief_complaint' => 'Pain on upper right molar',
                'diagnosis' => 'Dental caries',
                'clinical_notes' => 'Composite restoration planned.',
                'ignored_extra' => 'should not be saved',
            ])
            ->assertOk();

        $visit->refresh();
        $this->assertSame('Pain on upper right molar', $visit->chief_complaint);
        $this->assertSame('Dental caries', $visit->diagnosis);
        $this->assertSame('Composite restoration planned.', $visit->clinical_notes);

        // A page refresh still shows the saved draft.
        $this->actingAs($dentist)
            ->get(route('procedure.show', $appointment))
            ->assertSee('Dental caries')
            ->assertSee('Composite restoration planned.');

        // 3. A finding written from the procedure carries visit_record_id.
        $condition = OdoConditionCode::where('code', 'CARIES')->firstOrFail();
        $response = $this->actingAs($dentist)
            ->postJson(route('odontogram.store', $appointment->patient_id), [
                'tooth_number' => 11,
                'condition_code_id' => $condition->condition_code_id,
                'surface' => 'occlusal',
                'notes' => 'New caries',
                'visit_record_id' => $visit->visit_record_id,
            ])
            ->assertCreated();

        $findingId = $response->json('id');
        $this->assertDatabaseHas('odo_findings', [
            'finding_id' => $findingId,
            'visit_record_id' => $visit->visit_record_id,
        ]);
        $this->assertSame($visit->visit_record_id, $response->json('visit_record_id'));

        $this->actingAs($dentist)
            ->get(route('procedure.show', $appointment))
            ->assertSee('Findings added today')
            ->assertSee('New caries');

        // 4. Prescriptions can be added, listed and removed.
        $prescription = $this->actingAs($dentist)
            ->postJson(route('procedure.prescriptions.store', $appointment), [
                'medication_name' => 'Amoxicillin',
                'dosage' => '500 mg',
                'frequency' => 'TID',
                'duration' => '7 days',
                'instructions' => 'Take after meals.',
            ])
            ->assertCreated()
            ->json('prescription');

        $this->actingAs($dentist)
            ->get(route('procedure.show', $appointment))
            ->assertSee('Amoxicillin');

        $this->actingAs($dentist)
            ->deleteJson(route('procedure.prescriptions.destroy', [$appointment, $prescription['id']]))
            ->assertOk();
        $this->assertDatabaseMissing('pat_prescriptions', ['prescription_id' => $prescription['id']]);

        // Add one back so finish has data around it.
        $this->actingAs($dentist)
            ->postJson(route('procedure.prescriptions.store', $appointment), ['medication_name' => 'Ibuprofen'])
            ->assertCreated();

        // 5. Lab / scan requests are plain free-text notes, not clinic inventory.
        $labRequest = $this->actingAs($dentist)
            ->postJson(route('procedure.lab_requests.store', $appointment), [
                'scan_type' => 'Panoramic X-ray',
                'reason' => 'Needed before the next visit.',
            ])
            ->assertCreated()
            ->json('lab_request');

        $this->assertDatabaseHas('pat_lab_requests', [
            'lab_request_id' => $labRequest['id'],
            'visit_record_id' => $visit->visit_record_id,
            'scan_type' => 'Panoramic X-ray',
            'status' => 'requested',
        ]);

        $this->actingAs($dentist)
            ->get(route('procedure.show', $appointment))
            ->assertSee('Panoramic X-ray')
            ->assertSee('Needed before the next visit.');

        $this->actingAs($dentist)
            ->deleteJson(route('procedure.lab_requests.destroy', [$appointment, $labRequest['id']]))
            ->assertOk();
        $this->assertDatabaseMissing('pat_lab_requests', ['lab_request_id' => $labRequest['id']]);

        // Keep one request so the read-only view after finishing has data.
        $this->actingAs($dentist)
            ->postJson(route('procedure.lab_requests.store', $appointment), [
                'scan_type' => 'CBCT scan',
                'reason' => 'Implant planning.',
            ])
            ->assertCreated();

        // 6. Finish warns, then completes and queues the two e-mails.
        $this->actingAs($dentist)
            ->postJson(route('procedure.finish', $appointment), [
                'diagnosis' => '',
                'clinical_notes' => '',
            ])
            ->assertStatus(422)
            ->assertJson(['requires_confirmation' => true]);

        $this->actingAs($dentist)
            ->postJson(route('procedure.finish', $appointment), [
                'diagnosis' => 'Dental caries',
                'clinical_notes' => 'Restoration completed.',
                'confirm_incomplete' => 1,
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame('completed', $appointment->fresh()->status);
        $this->assertGreaterThanOrEqual(2, EmailLog::where('related_appointment_id', $appointment->appointment_id)->count());

        // 7. Reopening after completion is read-only, and writes are rejected.
        $this->actingAs($dentist)
            ->get(route('procedure.show', $appointment))
            ->assertOk()
            ->assertSee('Read-only')
            ->assertSee('CBCT scan')
            ->assertDontSee('Add lab / scan request');

        $this->actingAs($dentist)
            ->patchJson(route('procedure.notes', $appointment), ['diagnosis' => 'x'])
            ->assertStatus(409);

        $this->actingAs($dentist)
            ->postJson(route('procedure.lab_requests.store', $appointment), ['scan_type' => 'X-ray'])
            ->assertStatus(409);

        // 8. Other dentist / staff / patient get 403.
        $this->actingAs($otherDentist)->get(route('procedure.show', $appointment))->assertForbidden();
        $this->actingAs($staff)->get(route('procedure.show', $appointment))->assertForbidden();
        $this->actingAs($patientUser)->get(route('procedure.show', $appointment))->assertForbidden();
        $this->actingAs($otherDentist)->patchJson(route('procedure.notes', $appointment), ['diagnosis' => 'x'])->assertForbidden();

        // 9. Admin can view but cannot edit.
        $admin = User::where('role_id', 1)->firstOrFail();
        $this->actingAs($admin)->get(route('procedure.show', $appointment))->assertOk();
        $this->actingAs($admin)->patchJson(route('procedure.notes', $appointment), ['diagnosis' => 'x'])->assertForbidden();
    }
}
