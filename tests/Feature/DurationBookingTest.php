<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DurationBookingTest extends TestCase
{
    use DatabaseTransactions;

    private function openSlot(Service $svc, array $factors = [], ?int $exclude = null, ?Carbon $after = null): array
    {
        $availability = app(AvailabilityService::class);
        $day = ($after ?? now())->copy()->addDay()->startOfDay();

        for ($i = 0; $i < 60; $i++) {
            $result = $availability->slots(
                $svc, $day, null, true, $exclude, null, false, true, $factors
            );

            if (empty($result['closed'])) {
                foreach ($result['slots'] as $slot) {
                    if ($slot['state'] === 'open') {
                        return [$day->copy(), $slot];
                    }
                }
            }

            $day->addDay();
        }

        $this->fail('No open slot found for the test service.');
    }

    private function futureOpenDay(int $minMinutes = 180): Carbon
    {
        $availability = app(AvailabilityService::class);
        $day = now()->copy()->addDays(7)->startOfDay();

        for ($i = 0; $i < 60; $i++) {
            $windows = $availability->clinicWindows($day);
            $length = collect($windows)->sum(fn ($w) => $w[1] - $w[0]);
            if ($windows && $length >= $minMinutes) {
                return $day;
            }
            $day->addDay();
        }

        $this->fail('No sufficiently long clinic day found.');
    }

    public function test_impacted_molar_extraction_gets_the_resolved_length(): void
    {
        $svc = Service::where('service_name', 'Impacted Wisdom Tooth Extraction')->firstOrFail();
        $factors = ['tooth_group' => 'molar', 'condition' => 'bony_impacted'];
        [$day, $slot] = $this->openSlot($svc, $factors);

        $patient = Patient::where('email', 'patient@demo.com')->firstOrFail();
        $staff = User::where('role_id', 3)->firstOrFail();

        $appointment = app(BookingService::class)->book([
            'patient_id' => $patient->patient_id,
            'service_id' => $svc->service_id,
            'dentist_id' => $slot['dentist_id'],
            'start' => $day->copy()->setTimeFromTimeString($slot['time']),
            'emergency' => true,
            'ignore_notice' => true,
            'status' => 'confirmed',
            'booked_by' => $staff->user_id,
            'confirmed_by' => $staff->user_id,
            'factors' => $factors,
        ]);

        $this->assertSame(120, $appointment->treatment_minutes);
        $expected = 120 + Settings::int('buffer_after_minutes');
        $this->assertSame($expected, (int) round(
            ($appointment->end_at->getTimestamp() - $appointment->start_at->getTimestamp()) / 60
        ));
    }

    public function test_reschedule_keeps_the_existing_treatment_length(): void
    {
        $svc = Service::where('service_name', 'Impacted Wisdom Tooth Extraction')->firstOrFail();
        $factors = ['tooth_group' => 'molar', 'condition' => 'bony_impacted'];
        [$day, $slot] = $this->openSlot($svc, $factors);

        $patient = Patient::where('email', 'patient@demo.com')->firstOrFail();
        $staff = User::where('role_id', 3)->firstOrFail();

        $booking = app(BookingService::class);
        $old = $booking->book([
            'patient_id' => $patient->patient_id,
            'service_id' => $svc->service_id,
            'dentist_id' => $slot['dentist_id'],
            'start' => $day->copy()->setTimeFromTimeString($slot['time']),
            'emergency' => true,
            'ignore_notice' => true,
            'status' => 'confirmed',
            'booked_by' => $staff->user_id,
            'confirmed_by' => $staff->user_id,
            'factors' => $factors,
        ]);

        $this->assertSame(120, $old->treatment_minutes);

        [$newDay, $newSlot] = $this->openSlot($svc, [], $old->appointment_id, $old->start_at);

        $new = $booking->reschedule(
            $old,
            $newDay->copy()->setTimeFromTimeString($newSlot['time']),
            $newSlot['dentist_id'],
            $staff->user_id,
            null,
            'test keep length',
            true
        );

        $this->assertSame(120, $new->treatment_minutes);
        $this->assertSame('rescheduled', $old->fresh()->status);
        $this->assertNotSame($old->appointment_id, $new->appointment_id);
    }

    public function test_slots_endpoint_returns_fewer_starts_for_a_longer_duration(): void
    {
        $svc = Service::where('service_name', 'Simple Extraction')->firstOrFail();
        $staff = User::where('role_id', 3)->firstOrFail();
        $day = $this->futureOpenDay(240);

        $short = $this->actingAs($staff)->getJson(route('booking.slots', [
            'service_id' => $svc->service_id,
            'date' => $day->toDateString(),
            'emergency' => 1,
        ]))->assertOk();

        $long = $this->actingAs($staff)->getJson(route('booking.slots', [
            'service_id' => $svc->service_id,
            'date' => $day->toDateString(),
            'emergency' => 1,
            'tooth_group' => 'molar',
            'condition' => 'fractured',
            'teeth' => 2,
        ]))->assertOk();

        $this->assertLessThan(
            count($short->json('slots')),
            count($long->json('slots')),
            'A longer appointment must offer fewer possible start times.'
        );
    }

    public function test_adjust_duration_conflict_is_refused_and_nothing_changes(): void
    {
        $svc = Service::where('service_name', 'Simple Extraction')->firstOrFail();
        $patient = Patient::where('email', 'patient@demo.com')->firstOrFail();
        $dentist = Dentist::doesntHave('schedules')->first() ?: Dentist::firstOrFail();
        $staff = User::where('role_id', 3)->firstOrFail();
        $day = $this->futureOpenDay(240);
        $windows = app(AvailabilityService::class)->clinicWindows($day);
        [$open] = $windows[0];

        $firstStart = $day->copy()->addMinutes($open + 60);
        $secondStart = $firstStart->copy()->addMinutes(70);

        $first = Appointment::create([
            'patient_id' => $patient->patient_id,
            'service_id' => $svc->service_id,
            'assigned_dentist_id' => $dentist->dentist_id,
            'start_at' => $firstStart,
            'end_at' => $firstStart->copy()->addMinutes(20 + Settings::int('buffer_after_minutes')),
            'status' => 'confirmed',
        ]);
        Appointment::create([
            'patient_id' => $patient->patient_id,
            'service_id' => $svc->service_id,
            'assigned_dentist_id' => $dentist->dentist_id,
            'start_at' => $secondStart,
            'end_at' => $secondStart->copy()->addMinutes(20 + Settings::int('buffer_after_minutes')),
            'status' => 'confirmed',
        ]);

        $oldEnd = $first->end_at->copy();

        $this->actingAs($staff)
            ->from(route('appointments.index'))
            ->post(route('appointments.adjust-duration', $first), ['duration_minutes' => 90])
            ->assertRedirect(route('appointments.index'))
            ->assertSessionHasErrors('duration');

        $this->assertTrue($oldEnd->equalTo($first->fresh()->end_at));
    }
}
