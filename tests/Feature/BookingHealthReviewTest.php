<?php

namespace Tests\Feature;

use App\Models\HealthProfile;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BookingHealthReviewTest extends TestCase
{
    use DatabaseTransactions;

    private function patientAccount(): array
    {
        $user = User::where('role_id', 4)->whereHas('patient')->firstOrFail();
        $patient = $user->patient;

        $profile = HealthProfile::firstOrCreate(
            ['patient_id' => $patient->patient_id],
            ['blood_type' => 'unknown']
        );

        return [$user, $patient, $profile];
    }

    public function test_adult_booking_does_not_require_guardian_consent(): void
    {
        [$user, $patient, $profile] = $this->patientAccount();
        $patient->update(['birth_date' => now()->subYears(25)->toDateString()]);
        $profile->update([
            'last_reviewed_at' => now(),
            'reported_allergies' => 'None',
        ]);

        $this->actingAs($user)
            ->get(route('booking.create'))
            ->assertOk()
            ->assertSee('Have your health forms changed?')
            ->assertDontSee('Parent / guardian consent');

        // The missing slot fields fail, but the guardian field must not.
        $this->actingAs($user)
            ->from(route('booking.create'))
            ->post(route('booking.store'), [])
            ->assertSessionHasErrors(['service_id', 'date', 'time'])
            ->assertSessionDoesntHaveErrors(['guardian_confirmed', 'guardian_name', 'guardian_relationship']);
    }

    public function test_minor_booking_requires_parent_guardian_consent(): void
    {
        [$user, $patient, $profile] = $this->patientAccount();
        $patient->update(['birth_date' => now()->subYears(15)->toDateString()]);
        $profile->update(['last_reviewed_at' => now()]);

        $this->actingAs($user)
            ->get(route('booking.create'))
            ->assertOk()
            ->assertSee('Parent / guardian consent');

        $this->actingAs($user)
            ->from(route('booking.create'))
            ->post(route('booking.store'), [])
            ->assertSessionHasErrors(['guardian_confirmed', 'guardian_name', 'guardian_relationship']);
    }

    public function test_health_forms_are_due_after_six_months_and_can_be_confirmed_unchanged(): void
    {
        [$user, $patient, $profile] = $this->patientAccount();
        $patient->update(['birth_date' => now()->subYears(25)->toDateString()]);
        $profile->update([
            'last_reviewed_at' => now()->subMonths(7),
            'reported_allergies' => 'Peanuts',
        ]);

        $this->actingAs($user)
            ->get(route('booking.create'))
            ->assertOk()
            ->assertSee('Have your health forms changed?')
            ->assertSee('I reviewed my health forms and they are up to date.');

        $this->actingAs($user)
            ->from(route('booking.create'))
            ->post(route('booking.store'), [])
            ->assertSessionHasErrors(['health_status', 'service_id', 'date', 'time']);
    }

    public function test_new_account_must_complete_the_health_forms(): void
    {
        [$user, $patient, $profile] = $this->patientAccount();
        $patient->update(['birth_date' => now()->subYears(25)->toDateString()]);
        $profile->update([
            'last_reviewed_at' => null,
            'reported_allergies' => null,
            'reported_medical_conditions' => null,
            'reported_current_medications' => null,
            'reported_intake_data' => null,
            'allergies' => null,
            'medical_conditions' => null,
            'current_medications' => null,
            'intake_data' => null,
        ]);

        $this->actingAs($user)
            ->get(route('booking.create'))
            ->assertOk()
            ->assertSee('Please complete your health review before booking your first appointment.');

        $this->actingAs($user)
            ->from(route('booking.create'))
            ->post(route('booking.store'), ['health_status' => 'changed'])
            ->assertSessionHasErrors(['intake', 'allergies_answer', 'medical_conditions_answer', 'current_medications_answer']);
    }
}
