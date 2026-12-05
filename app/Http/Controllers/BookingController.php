<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\HealthProfile;
use App\Models\Patient;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\Notifier;
use App\Services\PatientService;
use App\Services\SlotUnavailable;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    public function __construct(private BookingService $booking, private AvailabilityService $availability) {}

    // ------------------------------------------------------------- forms
    public function create(Request $request)
    {
        $patient = $request->user()->patient()->with('healthProfile')->first();
        abort_if(! $patient, 403, 'No patient record is linked to this account.');
        return view('booking.form', $this->formData() + ['mode' => 'patient', 'patient' => $patient]);
    }

    public function createForPatient()
    {
        $patients = Patient::orderBy('last_name')->orderBy('first_name')
            ->get(['patient_id', 'patient_code', 'first_name', 'middle_name', 'last_name', 'contact_number']);
        return view('booking.form', $this->formData() + ['mode' => 'staff', 'patients' => $patients, 'patient' => null]);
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

    private function serviceForSlot(Request $request, int $serviceId, ?int $exclude): Service
    {
        $service = Service::bookable()->find($serviceId);
        if ($service) return $service;

        // Archived procedures remain available only to continue the appointment already using them.
        abort_unless($exclude, 404);
        $appointment = Appointment::visibleTo($request->user())->findOrFail($exclude);
        abort_unless((int) $appointment->service_id === $serviceId && $appointment->isManageable(), 404);
        return Service::findOrFail($serviceId);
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
        $svc = $this->serviceForSlot($request, (int) $v['service_id'], isset($v['exclude']) ? (int) $v['exclude'] : null);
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
        $svc = $this->serviceForSlot($request, (int) $v['service_id'], isset($v['exclude']) ? (int) $v['exclude'] : null);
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

    private function intakeRules(bool $required): array
    {
        $must = $required ? 'required' : 'nullable';
        $rules = ['intake' => $must.'|array'];
        foreach (['good_health','under_treatment','serious_illness','hospitalized','uses_tobacco','uses_alcohol_drugs','allergy_local_anesthesia','allergy_antibiotics','allergy_sulfa','allergy_aspirin','allergy_latex'] as $key) {
            $rules['intake.'.$key] = $must.'|in:yes,no';
        }
        foreach (['pregnant','nursing','birth_control'] as $key) $rules['intake.'.$key] = 'nullable|in:yes,no,na';
        foreach (['religion','nationality','occupation','dental_insurance','home_address','nickname','guardian_occupation','referral_source','consultation_reason','previous_dentist','physician_name','physician_specialty','physician_office_number','physician_office_address','treatment_details','serious_illness_details','hospitalization_details','medication_details','allergy_other','bleeding_time','blood_pressure','condition_other','guardian_confirmation_name','guardian_confirmation_relationship'] as $key) {
            $rules['intake.'.$key] = 'nullable|string|max:2000';
        }
        $rules['intake.treatment_details'] = 'required_if:intake.under_treatment,yes|nullable|string|max:2000';
        $rules['intake.serious_illness_details'] = 'required_if:intake.serious_illness,yes|nullable|string|max:2000';
        $rules['intake.hospitalization_details'] = 'required_if:intake.hospitalized,yes|nullable|string|max:2000';
        $rules['intake.medication_details'] = 'required_if:current_medications_answer,details|nullable|string|max:2000';
        $rules += [
            'intake.last_dental_visit' => 'nullable|date|before_or_equal:today',
            'intake.blood_type' => 'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-,unknown',
            'intake.conditions' => 'nullable|array',
            'intake.conditions.*' => 'string|in:high_blood_pressure,low_blood_pressure,epilepsy,hiv,std,stomach_ulcer,fainting,weight_loss,joint_replacement,heart_surgery,heart_attack,thyroid,heart_disease,heart_murmur,hepatitis,rheumatic_fever,hay_fever,respiratory,jaundice,tuberculosis,kidney_disease,diabetes,chest_pain,stroke,cancer,anemia,angina,asthma,emphysema,bleeding_disorder,blood_disease,head_injuries',
        ];
        return $rules;
    }

    public function store(Request $request)
    {
        $currentProfile = $request->user()->patient?->healthProfile;
        $reviewDue = ! $currentProfile?->last_reviewed_at || $currentProfile->last_reviewed_at->lt(now()->subMonths(6))
            || collect(['allergies','medical_conditions','current_medications'])->contains(fn($f) => blank($currentProfile?->$f));
        $v = $request->validate($this->rules() + $this->intakeRules($reviewDue) + [
            'health_reviewed' => $reviewDue ? 'accepted' : 'nullable',
            'health_no_changes' => $reviewDue ? 'nullable' : 'accepted',
            'allergies_answer' => $reviewDue ? 'required|in:none,details' : 'nullable',
            'medical_conditions_answer' => $reviewDue ? 'required|in:none,details' : 'nullable',
            'current_medications_answer' => $reviewDue ? 'required|in:none,details' : 'nullable',
            'allergies' => 'nullable|string|max:2000',
            'medical_conditions' => 'nullable|string|max:2000',
            'current_medications' => 'nullable|string|max:2000',
            'guardian_confirmed' => 'nullable|accepted', 'guardian_name' => 'required_if:guardian_confirmed,1|nullable|string|max:150',
            'guardian_relationship' => 'required_if:guardian_confirmed,1|nullable|string|max:100',
        ], ['health_reviewed.accepted' => 'Please confirm that you reviewed your health information.']);

        $patient = $request->user()->patient;
        abort_if(! $patient, 403);

        $profile = HealthProfile::firstOrCreate(['patient_id' => $patient->patient_id], ['blood_type' => 'unknown']);
        $due = $reviewDue;
        if ($due) {
            foreach (['allergies','medical_conditions','current_medications'] as $field) {
                if (($v[$field.'_answer'] ?? null) === 'none') $v[$field] = 'None';
                if (($v[$field.'_answer'] ?? null) === 'details' && blank($v[$field] ?? null)) {
                    return back()->withInput()->withErrors([$field => 'Please provide details or select None.']);
                }
            }
        }

        $status = Settings::bool('auto_confirm_bookings') ? 'confirmed' : 'pending';
        $a = $this->place($request, $v, $patient->patient_id, $status);
        if (! $a instanceof Appointment) return $a;          // redirect-back response on failure

        if ($due) {
            $reportedOld = $profile->only(['reported_allergies','reported_medical_conditions','reported_current_medications','reported_intake_data']);
            $profile->update(['reported_allergies'=>$v['allergies'],'reported_medical_conditions'=>$v['medical_conditions'],'reported_current_medications'=>$v['current_medications'],
                'reported_intake_data'=>$v['intake'] ?? [],
                'guardian_name'=>$v['guardian_name'] ?? null,'guardian_relationship'=>$v['guardian_relationship'] ?? null,
                'guardian_confirmed_at'=>isset($v['guardian_confirmed']) ? now() : null,
                'last_reviewed_at'=>now(),'updated_by_user_id'=>$request->user()->user_id]);
            \App\Support\Audit::log('update','pat_health_profiles',$profile->health_profile_id,'Patient self-reported full health review',$reportedOld,$profile->only(['reported_allergies','reported_medical_conditions','reported_current_medications','reported_intake_data']));
        }

        return redirect()->route('appointments.mine')->with('status', $status === 'confirmed'
            ? 'Your appointment is confirmed. A confirmation e-mail is on its way.'
            : 'Your request was sent. We will e-mail you once the clinic confirms it.');
    }

    public function storeForPatient(Request $request, PatientService $patients)
    {
        $v = $request->validate($this->rules() + $this->intakeRules(true) + [
            'patient_mode' => 'required|in:existing,new',
            'patient_id' => 'required_if:patient_mode,existing|nullable|exists:pat_patients,patient_id',
            'first_name' => 'required_if:patient_mode,new|nullable|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required_if:patient_mode,new|nullable|string|max:100',
            'birth_date' => 'required_if:patient_mode,new|nullable|date|before:today',
            'sex' => 'nullable|in:male,female,other',
            'contact_number' => ['required_if:patient_mode,new', 'nullable', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'email' => 'nullable|email|max:255',
            'health_reviewed' => 'accepted',
            'allergies_answer' => 'required|in:none,details', 'medical_conditions_answer' => 'required|in:none,details',
            'current_medications_answer' => 'required|in:none,details',
            'allergies' => 'required_if:allergies_answer,details|nullable|string|max:2000', 'medical_conditions' => 'required_if:medical_conditions_answer,details|nullable|string|max:2000', 'current_medications' => 'required_if:current_medications_answer,details|nullable|string|max:2000',
            'guardian_name' => 'nullable|string|max:150', 'guardian_relationship' => 'nullable|string|max:100', 'guardian_confirmed' => 'nullable|accepted',
        ]);

        $dob = $v['patient_mode'] === 'new' ? $v['birth_date'] : Patient::findOrFail($v['patient_id'])->birth_date;
        if (Carbon::parse($dob)->age < 18 && (empty($v['guardian_name']) || empty($v['guardian_relationship']) || empty($v['guardian_confirmed']))) {
            return back()->withInput()->withErrors(['guardian_confirmed' => 'Parent or guardian confirmation is required for patients under 18.']);
        }

        // For a walk-in the patient record is created in the SAME transaction as the booking,
        // so if the slot was just taken nothing is left behind.
        $patient = $v['patient_mode'] === 'existing'
            ? (int) $v['patient_id']
            : fn () => $patients->create($v, null, $request->user())->patient_id;
        $a = $this->place($request, $v, $patient, 'confirmed', true);
        if (! $a instanceof Appointment) return $a;

        $patientRecord = Patient::with('healthProfile')->findOrFail($a->patient_id);
        foreach (['allergies','medical_conditions','current_medications'] as $field) {
            if (($v[$field.'_answer'] ?? null) === 'none') $v[$field] = 'None';
        }
        abort_if($patientRecord->age < 18 && (empty($v['guardian_name']) || empty($v['guardian_relationship']) || empty($v['guardian_confirmed'])), 422, 'Parent or guardian confirmation is required for patients under 18.');
        $profile = $patientRecord->healthProfile ?: HealthProfile::create(['patient_id'=>$patientRecord->patient_id,'blood_type'=>'unknown']);
        $old = $profile->only(['allergies','medical_conditions','current_medications','intake_data']);
        $profile->update(['allergies'=>$v['allergies'],'medical_conditions'=>$v['medical_conditions'],'current_medications'=>$v['current_medications'],
            'reported_allergies'=>$v['allergies'],'reported_medical_conditions'=>$v['medical_conditions'],'reported_current_medications'=>$v['current_medications'],
            'intake_data'=>$v['intake'] ?? [],
            'guardian_name'=>$v['guardian_name'] ?? null,'guardian_relationship'=>$v['guardian_relationship'] ?? null,'guardian_confirmed_at'=>isset($v['guardian_confirmed']) ? now() : null,
            'last_reviewed_at'=>now(),'updated_by_user_id'=>$request->user()->user_id]);
        \App\Support\Audit::log('update','pat_health_profiles',$profile->health_profile_id,'Staff completed full in-clinic health review',$old,$profile->only(['allergies','medical_conditions','current_medications','intake_data']));

        return redirect()->route('appointments.index', [
            'period' => 'day',
            'date' => $a->start_at->toDateString(),
        ])->with('status', 'Appointment created and confirmed.');
    }

    /** Clinic-side users may schedule inside the minimum-notice window. */
    private function clinicSide(Request $request): bool
    {
        return $request->user()->hasRole('admin', 'clinic_staff', 'dentist');
    }

    /** Shared: parse the slot, book it, send the right e-mail. Returns the Appointment or a redirect. */
    private function place(Request $request, array $v, int|callable $patient, string $status, bool $ignoreNotice = false)
    {
        $emergency = $request->boolean('emergency');
        $notes = trim(($emergency ? '[EMERGENCY] '.($v['emergency_details'] ?? '').' ' : '').($v['notes'] ?? ''));

        try {
            $a = DB::transaction(fn () => $this->booking->book([
                'patient_id' => is_callable($patient) ? $patient() : $patient, 'service_id' => $v['service_id'],
                'dentist_id' => $v['dentist_id'] ?? null,
                'start' => Carbon::parse($v['date'].' '.$v['time']),
                'emergency' => $emergency, 'notes' => $notes ?: null, 'status' => $status,
                'booked_by' => $request->user()->user_id, 'confirmed_by' => $status === 'confirmed' ? $request->user()->user_id : null,
                'session' => $request->session()->getId(), 'ignore_notice' => $ignoreNotice,
            ]));
        } catch (SlotUnavailable $e) {
            return back()->withInput()->withErrors(['time' => $e->getMessage()]);
        }

        if ($status === 'confirmed') {
            Notifier::forAppointment('booking_confirmed', $a);
            $this->booking->queueReminder($a);
        } else {
            Notifier::forAppointment('booking_received', $a);
        }
        return $a;
    }
}
