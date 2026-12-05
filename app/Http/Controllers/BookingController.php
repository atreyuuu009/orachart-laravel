<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\HealthReviewService;
use App\Services\Notifier;
use App\Services\PatientService;
use App\Services\SlotUnavailable;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    public function __construct(
        private BookingService $booking,
        private AvailabilityService $availability,
        private HealthReviewService $healthReviews,
    ) {}

    // ------------------------------------------------------------- forms
    public function create(Request $request)
    {
        $patient = $request->user()->patient()->with('healthProfile')->first();
        abort_if(! $patient, 403, 'No patient record is linked to this account.');
        return view('booking.form', $this->formData() + [
            'mode' => 'patient',
            'patient' => $patient,
            'health' => $this->healthState($patient, 'patient'),
        ]);
    }

    public function createForPatient()
    {
        $patients = Patient::orderBy('last_name')->orderBy('first_name')
            ->get(['patient_id', 'patient_code', 'first_name', 'middle_name', 'last_name', 'contact_number']);
        return view('booking.form', $this->formData() + [
            'mode' => 'staff',
            'patients' => $patients,
            'patient' => null,
            'health' => $this->staffHealthState(),
        ]);
    }

    private function healthState(Patient $patient, string $source): array
    {
        $profile = $patient->healthProfile;

        return [
            'values' => $this->healthReviews->latestValues($profile),
            'official' => $this->healthReviews->officialValues($profile),
            'due' => $this->healthReviews->requiresFullReview($patient),
            'date_due' => $this->healthReviews->isDue($patient),
            'due_at' => $this->healthReviews->dueAt($profile),
            'last_reviewed_at' => $profile?->last_reviewed_at,
            'minor' => $this->healthReviews->isMinor($patient),
            'guardian' => [
                'name' => $patient->guardian_name,
                'relationship' => $patient->guardian_relationship,
                'contact_number' => $patient->emergency_contact_number,
                'occupation' => null,
            ],
            'force_full' => $source !== 'patient',
            'source' => $source,
            'pending' => $this->healthReviews->pendingSelfReport($profile),
            'months' => $this->healthReviews->months(),
        ];
    }

    private function staffHealthState(): array
    {
        return [
            'values' => $this->healthReviews->latestValues(null),
            'official' => $this->healthReviews->officialValues(null),
            'due' => true,
            'date_due' => false,
            'due_at' => null,
            'last_reviewed_at' => null,
            'minor' => false,
            'guardian' => ['name' => null, 'relationship' => null, 'contact_number' => null, 'occupation' => null],
            'force_full' => true,
            'source' => 'staff',
            'pending' => null,
            'months' => $this->healthReviews->months(),
        ];
    }

    /** Health values for the staff booking form after a patient is selected. */
    public function patientHealth(Request $request, Patient $patient)
    {
        abort_unless($request->user()->hasRole('admin', 'clinic_staff', 'dentist'), 403);
        $patient->load('healthProfile');

        $state = $this->healthState($patient, 'staff');
        return response()->json([
            'values' => $state['values'],
            'official' => $state['official'],
            'due' => $state['due'],
            'date_due' => $state['date_due'],
            'due_at' => $state['due_at']?->toDateString(),
            'last_reviewed_at' => $state['last_reviewed_at']?->format('M j, Y'),
            'minor' => $state['minor'],
            'guardian' => $state['guardian'],
            'pending' => $state['pending'] ? [
                'reported_at' => $state['pending']['reported_at']->format('M j, Y'),
                'values' => $state['pending']['values'],
            ] : null,
        ]);
    }

    private function formData(): array
    {
        return [
            'categories' => ServiceCategory::with(['services' => fn ($q) => $q->bookable()->orderBy('service_id')])
                ->orderBy('category_id')->get()->filter(fn ($c) => $c->services->isNotEmpty()),
            'dentists' => Dentist::with('user', 'specialties')->where('is_accepting_bookings', 1)
                ->whereHas('user', fn ($q) => $q->where('is_active', 1))->get(),
            'noticeHours' => Settings::int('min_booking_notice_hours'),
            'holdMinutes' => Settings::int('slot_lock_minutes') ?: 5,
        ];
    }

    // -------------------------------------------------------------- JSON
    public function slots(Request $request)
    {
        $v = $request->validate([
            'service_id' => 'required|exists:svc_services,service_id',
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'dentist_id' => 'nullable|exists:usr_dentists,dentist_id',
            'emergency' => 'nullable|boolean',
            'exclude' => 'nullable|integer',
        ]);
        $svc = Service::bookable()->findOrFail($v['service_id']);
        $result = $this->availability->slots(
            $svc, Carbon::parse($v['date']), $v['dentist_id'] ?? null, (bool) ($v['emergency'] ?? false),
            $v['exclude'] ?? null, $request->session()->getId(), false, $this->clinicSide($request)
        );
        $names = Dentist::with('user')->whereIn('dentist_id', collect($result['slots'])->pluck('dentist_id')->filter()->unique())->get()->mapWithKeys(fn ($d) => [$d->dentist_id => $d->name]);
        foreach ($result['slots'] as &$slot) $slot['dentist_name'] = $slot['dentist_id'] ? ($names[$slot['dentist_id']] ?? 'Dentist') : null;
        return response()->json($result);
    }

    public function hold(Request $request)
    {
        $v = $request->validate([
            'service_id' => 'required|exists:svc_services,service_id',
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'time' => 'required|date_format:H:i',
            'dentist_id' => 'nullable|exists:usr_dentists,dentist_id',
            'emergency' => 'nullable|boolean',
            'exclude' => 'nullable|integer',
        ]);
        $svc = Service::bookable()->findOrFail($v['service_id']);
        try {
            $lock = $this->booking->hold(
                $request->session()->getId(), $svc, Carbon::parse($v['date'].' '.$v['time']),
                $v['dentist_id'] ?? null, (bool) ($v['emergency'] ?? false), $v['exclude'] ?? null,
                $this->clinicSide($request)
            );
        } catch (SlotUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }
        return response()->json([
            'dentist_id' => $lock->dentist_id,
            'dentist_name' => Dentist::with('user')->find($lock->dentist_id)->name,
            'seconds' => (int) max(0, now()->diffInSeconds($lock->expires_at, false)),
        ]);
    }

    // ------------------------------------------------------------- store
    private function rules(): array
    {
        return [
            'service_id' => 'required|exists:svc_services,service_id',
            'dentist_id' => 'nullable|exists:usr_dentists,dentist_id',
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'time' => 'required|date_format:H:i',
            'notes' => 'nullable|string|max:500',
            'emergency' => 'nullable|boolean',
            'emergency_details' => 'nullable|required_if:emergency,1|string|max:400',
        ];
    }

    public function store(Request $request)
    {
        $v = $request->validate($this->rules());
        $patient = $request->user()->patient()->with('healthProfile')->first();
        abort_if(! $patient, 403);

        $health = $this->healthReviews->validateBooking($request, $patient, 'patient');
        $status = Settings::bool('auto_confirm_bookings') ? 'confirmed' : 'pending';

        try {
            $a = DB::transaction(function () use ($request, $v, $patient, $health, $status) {
                $appointment = $this->createBooking($request, $v, $patient->patient_id, $status, false, 'online');
                $this->healthReviews->submit($patient, $health, $request->user(), 'patient', $appointment);
                return $appointment;
            });
        } catch (SlotUnavailable $e) {
            return back()->withInput()->withErrors(['time' => $e->getMessage()]);
        }

        $this->notifyBooking($a, $status);
        return redirect()->route('appointments.mine')->with('status', $status === 'confirmed'
            ? 'Your appointment is confirmed. A confirmation e-mail is on its way.'
            : 'Your request was sent. We will e-mail you once the clinic confirms it.');
    }

    public function storeForPatient(Request $request, PatientService $patients)
    {
        $v = $request->validate($this->rules() + [
            'patient_mode' => 'required|in:existing,new',
            'patient_id' => 'required_if:patient_mode,existing|nullable|exists:pat_patients,patient_id',
            'first_name' => 'required_if:patient_mode,new|nullable|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required_if:patient_mode,new|nullable|string|max:100',
            'birth_date' => 'required_if:patient_mode,new|nullable|date|before:today',
            'sex' => 'nullable|in:male,female,other',
            'contact_number' => ['required_if:patient_mode,new', 'nullable', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'email' => 'nullable|email|max:255',
            'booking_mode' => 'nullable|in:online,at_clinic',
        ]);

        $user = $request->user();
        $patient = $v['patient_mode'] === 'existing'
            ? Patient::with('healthProfile')->findOrFail((int) $v['patient_id'])
            : new Patient(['birth_date' => $v['birth_date']]);

        // Staff/walk-in reviews are always full reviews completed with the patient.
        $healthSource = $user->hasRole('dentist') ? 'dentist' : 'staff';
        $health = $this->healthReviews->validateBooking($request, $patient, $healthSource);
        $mode = $request->input('booking_mode') === 'online' ? 'online' : 'at_clinic';

        // For a walk-in the patient record is created in the SAME transaction as the booking,
        // so if the slot was just taken nothing is left behind.
        try {
            $a = DB::transaction(function () use ($request, $v, $patient, $health, $healthSource, $mode, $patients, $user) {
                $patientModel = $v['patient_mode'] === 'existing'
                    ? $patient
                    : $patients->create($v, null, $user);

                $appointment = $this->createBooking($request, $v, $patientModel->patient_id, 'confirmed', true, $mode);
                $this->healthReviews->submit($patientModel, $health, $user, $healthSource, $appointment);
                return $appointment;
            });
        } catch (SlotUnavailable $e) {
            return back()->withInput()->withErrors(['time' => $e->getMessage()]);
        }

        $this->notifyBooking($a, 'confirmed');
        return redirect()->route('appointments.index')->with('status', 'Appointment created and confirmed.');
    }

    /** Clinic-side users may schedule inside the minimum-notice window. */
    private function clinicSide(Request $request): bool
    {
        return $request->user()->hasRole('admin', 'clinic_staff', 'dentist');
    }

    private function createBooking(Request $request, array $v, int $patientId, string $status, bool $ignoreNotice, string $mode): Appointment
    {
        $emergency = $request->boolean('emergency');
        $notes = trim(($emergency ? '[EMERGENCY] '.($v['emergency_details'] ?? '').' ' : '').($v['notes'] ?? ''));

        return $this->booking->book([
            'patient_id' => $patientId, 'service_id' => $v['service_id'],
            'dentist_id' => $v['dentist_id'] ?? null,
            'start' => Carbon::parse($v['date'].' '.$v['time']),
            'emergency' => $emergency, 'notes' => $notes ?: null, 'status' => $status,
            'booked_by' => $request->user()->user_id, 'confirmed_by' => $status === 'confirmed' ? $request->user()->user_id : null,
            'session' => $request->session()->getId(), 'ignore_notice' => $ignoreNotice,
            'booking_mode' => $mode,
        ]);
    }

    private function notifyBooking(Appointment $a, string $status): void
    {
        if ($status === 'confirmed') {
            Notifier::forAppointment('booking_confirmed', $a);
            $this->booking->queueReminder($a);
        } else {
            Notifier::forAppointment('booking_received', $a);
        }
    }
}
