<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AppointmentArrivalTest extends TestCase
{
    use DatabaseTransactions;

    private function makeAppointment(string $status): Appointment
    {
        $start = today()->setTime(10, 0);

        return Appointment::create([
            'patient_id' => Patient::where('email', 'patient@demo.com')->firstOrFail()->patient_id,
            'service_id' => Service::query()->firstOrFail()->service_id,
            'assigned_dentist_id' => Dentist::query()->firstOrFail()->dentist_id,
            'start_at' => $start,
            'end_at' => $start->copy()->addMinutes(30),
            'status' => $status,
        ]);
    }

    public function test_rescheduled_appointments_can_be_marked_arrived_like_confirmed_ones(): void
    {
        $staff = User::where('role_id', 3)->firstOrFail();
        $appointment = $this->makeAppointment('rescheduled');

        $this->assertTrue($appointment->canMarkArrived());
        $this->assertFalse($appointment->isOngoing());

        // Today's rescheduled row gets the same day-of-visit buttons as a confirmed row.
        $this->actingAs($staff)
            ->get(route('appointments.index'))
            ->assertOk()
            ->assertSee('Patient arrived')
            ->assertSee('Mark no-show');

        $this->actingAs($staff)
            ->from(route('appointments.index'))
            ->post(route('appointments.arrive', $appointment))
            ->assertRedirect(route('appointments.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pat_visit_records', [
            'appointment_id' => $appointment->appointment_id,
        ]);

        $appointment->refresh();
        $this->assertSame('rescheduled', $appointment->status);
        $this->assertTrue($appointment->isArrived());
        $this->assertTrue($appointment->isOngoing());
    }

    public function test_rescheduled_appointments_can_be_marked_no_show(): void
    {
        $staff = User::where('role_id', 3)->firstOrFail();
        $appointment = $this->makeAppointment('rescheduled');

        $this->actingAs($staff)
            ->from(route('appointments.index'))
            ->post(route('appointments.noshow', $appointment))
            ->assertRedirect(route('appointments.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('no_show', $appointment->fresh()->status);
    }

    public function test_pending_appointments_still_cannot_be_marked_arrived(): void
    {
        $staff = User::where('role_id', 3)->firstOrFail();
        $appointment = $this->makeAppointment('pending');

        $this->assertFalse($appointment->canMarkArrived());

        $this->actingAs($staff)
            ->from(route('appointments.index'))
            ->post(route('appointments.arrive', $appointment))
            ->assertRedirect(route('appointments.index'))
            ->assertSessionHasErrors('action');

        $this->assertDatabaseMissing('pat_visit_records', [
            'appointment_id' => $appointment->appointment_id,
        ]);
    }
}
