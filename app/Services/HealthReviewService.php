<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Consent;
use App\Models\HealthProfile;
use App\Models\HealthReview;
use App\Models\Patient;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Health & medication review, based on the clinic's Patient Record Information form.
 *
 * - A full review (patient, staff or dentist) restarts the 6-month clock.
 * - A quick "no changes" answer never restarts it.
 * - Patient answers are stored as self-reported values; only a staff/dentist
 *   review writes the clinician-verified record. Every change is logged.
 */
class HealthReviewService
{
    /** The three questions that must always be answered (or explicitly "None"). */
    public const CORE_FIELDS = [
        'allergies' => 'Allergies',
        'medical_conditions' => 'Medical conditions',
        'current_medications' => 'Current medications',
    ];

    /** Allergens from the clinic form. */
    public const ALLERGENS = [
        'local_anesthesia' => 'Local anesthesia (e.g. Lidocaine)',
        'penicillin' => 'Penicillin',
        'antibiotics' => 'Antibiotics',
        'sulfa' => 'Sulfa drugs',
        'aspirin' => 'Aspirin',
        'latex' => 'Latex',
        'other' => 'Other',
    ];

    /** Conditions checklist from the clinic form. */
    public const CONDITIONS = [
        'high_blood_pressure' => 'High blood pressure',
        'low_blood_pressure' => 'Low blood pressure',
        'epilepsy_convulsion' => 'Epilepsy / convulsion',
        'hiv_aids' => 'AIDS or HIV infection',
        'std' => 'Sexually transmitted disease',
        'stomach_ulcer' => 'Stomach trouble / ulcer',
        'fainting_seizure' => 'Fainting seizure',
        'rapid_weight_loss' => 'Rapid weight loss',
        'joint_replacement' => 'Joint replacement / implants',
        'heart_surgery' => 'Heart surgery',
        'heart_attack' => 'Heart attack',
        'thyroid_problem' => 'Thyroid problem',
        'heart_disease' => 'Heart disease',
        'heart_murmur' => 'Heart murmur',
        'hepatitis_liver' => 'Hepatitis / liver disease',
        'rheumatic_fever' => 'Rheumatic fever',
        'hay_fever_allergy' => 'Hay fever / allergy',
        'respiratory_problems' => 'Respiratory problems',
        'jaundice' => 'Jaundice',
        'tuberculosis' => 'Tuberculosis',
        'kidney_disease' => 'Kidney disease',
        'diabetes' => 'Diabetes',
        'chest_pain' => 'Chest pain',
        'stroke' => 'Stroke',
        'cancer' => 'Cancer',
        'anemia' => 'Anemia',
        'angina' => 'Angina',
        'asthma' => 'Asthma',
        'emphysema' => 'Emphysema',
        'bleeding' => 'Bleeding',
        'blood_disease' => 'Blood disease',
        'head_injuries' => 'Head injuries',
        'other' => 'Other',
    ];

    /** Detailed medical-history fields stored in the medical_history JSON column. */
    public const HISTORY_FIELDS = [
        'previous_dentist' => 'Previous dentist',
        'last_dental_visit' => 'Last dental visit',
        'physician_name' => 'Name of physician',
        'physician_specialty' => 'Physician specialty',
        'physician_office_address' => 'Physician office address',
        'physician_office_number' => 'Physician office number',
        'good_health' => 'Are you in good health?',
        'under_treatment' => 'Under medical treatment now?',
        'treatment_condition' => 'Condition being treated',
        'serious_illness' => 'Serious illness or surgical condition?',
        'serious_illness_details' => 'Illness or operation',
        'hospitalized' => 'Ever been hospitalized?',
        'hospitalization_details' => 'When and why hospitalized',
        'taking_medications' => 'Taking prescription / non-prescription medication?',
        'tobacco_use' => 'Uses tobacco products?',
        'alcohol_drug_use' => 'Uses alcohol, cocaine or other dangerous drugs?',
        'allergy_checklist' => 'Allergy checklist',
        'allergy_other' => 'Other allergy details',
        'bleeding_time' => 'Bleeding time',
        'blood_type' => 'Blood type',
        'blood_pressure' => 'Blood pressure',
        'pregnant' => 'Pregnant?',
        'nursing' => 'Nursing?',
        'birth_control' => 'Taking birth control pills?',
        'condition_checklist' => 'Medical conditions checklist',
        'condition_other' => 'Other condition details',
        'reason_for_consultation' => 'Reason for dental consultation',
    ];

    /** Yes/No history questions. */
    public const YES_NO_FIELDS = [
        'good_health', 'under_treatment', 'serious_illness', 'hospitalized',
        'taking_medications', 'tobacco_use', 'alcohol_drug_use',
        'pregnant', 'nursing', 'birth_control',
    ];

    public const GUARDIAN_RELATIONSHIPS = [
        'mother' => 'Mother',
        'father' => 'Father',
        'legal_guardian' => 'Legal guardian',
        'grandparent' => 'Grandparent',
        'sibling' => 'Sibling',
        'other' => 'Other',
    ];

    /** Fields shown in the old-versus-new diff (raw checklist arrays are summarised). */
    public const DIFF_FIELDS = [
        'allergies' => 'Allergies',
        'medical_conditions' => 'Medical conditions',
        'current_medications' => 'Current medications',
        'previous_dentist' => 'Previous dentist',
        'last_dental_visit' => 'Last dental visit',
        'physician_name' => 'Name of physician',
        'physician_specialty' => 'Physician specialty',
        'physician_office_address' => 'Physician office address',
        'physician_office_number' => 'Physician office number',
        'good_health' => 'Are you in good health?',
        'under_treatment' => 'Under medical treatment now?',
        'treatment_condition' => 'Condition being treated',
        'serious_illness' => 'Serious illness or surgical condition?',
        'serious_illness_details' => 'Illness or operation',
        'hospitalized' => 'Ever been hospitalized?',
        'hospitalization_details' => 'When and why hospitalized',
        'taking_medications' => 'Taking prescription / non-prescription medication?',
        'tobacco_use' => 'Uses tobacco products?',
        'alcohol_drug_use' => 'Uses alcohol, cocaine or other dangerous drugs?',
        'bleeding_time' => 'Bleeding time',
        'blood_type' => 'Blood type',
        'blood_pressure' => 'Blood pressure',
        'pregnant' => 'Pregnant?',
        'nursing' => 'Nursing?',
        'birth_control' => 'Taking birth control pills?',
        'reason_for_consultation' => 'Reason for dental consultation',
    ];

    public function months(): int
    {
        return max(1, Settings::int('health_review_months') ?: 6);
    }

    public function isDue(Patient $patient): bool
    {
        $profile = $patient->healthProfile;
        if (! $profile || ! $profile->last_reviewed_at) {
            return true;
        }

        return $profile->last_reviewed_at->lte(now()->subMonths($this->months()));
    }

    public function dueAt(?HealthProfile $profile): ?Carbon
    {
        return $profile?->last_reviewed_at?->copy()->addMonths($this->months());
    }

    /** True when any of the three required questions has never had an explicit answer. */
    public function hasUnanswered(Patient $patient): bool
    {
        $values = $this->latestValues($patient->healthProfile);
        foreach (array_keys(self::CORE_FIELDS) as $field) {
            if (trim((string) ($values[$field] ?? '')) === '') {
                return true;
            }
        }

        return false;
    }

    /** Due by date, or still missing an explicit answer for a required question. */
    public function requiresFullReview(Patient $patient): bool
    {
        return $this->isDue($patient) || $this->hasUnanswered($patient);
    }

    public function isMinor(Patient $patient): bool
    {
        if (! $patient->birth_date) {
            return false;
        }

        return Carbon::parse($patient->birth_date)->age < 18;
    }

    public function officialValues(?HealthProfile $profile): array
    {
        $values = [];
        foreach (array_keys(self::CORE_FIELDS) as $field) {
            $values[$field] = $profile?->{$field};
        }

        $history = $profile?->medical_history ?? [];
        foreach (array_keys(self::HISTORY_FIELDS) as $field) {
            $values[$field] = $history[$field] ?? (in_array($field, ['allergy_checklist', 'condition_checklist'], true) ? [] : null);
        }

        return $values;
    }

    /** Values the patient last told us, falling back to the verified record. */
    public function latestValues(?HealthProfile $profile): array
    {
        $values = $this->officialValues($profile);
        if (! $profile || ! $profile->self_reported_at) {
            return $values;
        }

        foreach (array_keys(self::CORE_FIELDS) as $field) {
            $reported = $profile->{'self_reported_'.$field};
            if (trim((string) $reported) !== '') {
                $values[$field] = $reported;
            }
        }

        $history = $profile->self_reported_medical_history ?? [];
        foreach (array_keys(self::HISTORY_FIELDS) as $field) {
            if (array_key_exists($field, $history) && $history[$field] !== null && $history[$field] !== '') {
                $values[$field] = $history[$field];
            }
        }

        return $values;
    }

    public function pendingSelfReport(?HealthProfile $profile): ?array
    {
        if (! $profile || ! $profile->self_reported_at) {
            return null;
        }

        return [
            'reported_at' => $profile->self_reported_at,
            'values' => $this->latestValues($profile),
        ];
    }

    /**
     * Validate a booking health-review submission.
     *
     * @return array{mode:string, core:array<string,string>, history:array<string,mixed>, guardian:?array, is_minor:bool, due:bool}
     */
    public function validateBooking(Request $request, Patient $patient, string $source): array
    {
        $due = $this->requiresFullReview($patient);
        $forceFull = $source !== 'patient';
        $minor = $this->isMinor($patient);

        $requestedMode = (string) $request->input('health_review_type', 'full');
        $mode = (! $due && ! $forceFull && $requestedMode === 'no_changes') ? 'no_changes' : 'full';

        $rules = [
            'health_review_type' => ['nullable', Rule::in(['full', 'no_changes'])],
            'health_reviewed' => ['accepted'],
        ];
        $messages = [
            'health_reviewed.accepted' => 'Please confirm that you reviewed the health information.',
        ];

        if ($mode === 'full') {
            $rules += [
                'allergy_checklist' => ['nullable', 'array'],
                'allergy_checklist.*' => ['string', Rule::in(array_keys(self::ALLERGENS))],
                'allergy_other' => ['nullable', 'string', 'max:1000'],
                'allergies_none' => ['nullable', 'boolean'],
                'condition_checklist' => ['nullable', 'array'],
                'condition_checklist.*' => ['string', Rule::in(array_keys(self::CONDITIONS))],
                'condition_other' => ['nullable', 'string', 'max:2000'],
                'medical_conditions_none' => ['nullable', 'boolean'],
                'current_medications' => ['nullable', 'string', 'max:2000'],
                'medications_none' => ['nullable', 'boolean'],
                'previous_dentist' => ['nullable', 'string', 'max:150'],
                'last_dental_visit' => ['nullable', 'date'],
                'physician_name' => ['nullable', 'string', 'max:150'],
                'physician_specialty' => ['nullable', 'string', 'max:150'],
                'physician_office_address' => ['nullable', 'string', 'max:500'],
                'physician_office_number' => ['nullable', 'string', 'max:20'],
                'good_health' => ['nullable', Rule::in(['yes', 'no'])],
                'under_treatment' => ['nullable', Rule::in(['yes', 'no'])],
                'treatment_condition' => ['nullable', 'string', 'max:1000'],
                'serious_illness' => ['nullable', Rule::in(['yes', 'no'])],
                'serious_illness_details' => ['nullable', 'string', 'max:1000'],
                'hospitalized' => ['nullable', Rule::in(['yes', 'no'])],
                'hospitalization_details' => ['nullable', 'string', 'max:1000'],
                'taking_medications' => ['nullable', Rule::in(['yes', 'no'])],
                'tobacco_use' => ['nullable', Rule::in(['yes', 'no'])],
                'alcohol_drug_use' => ['nullable', Rule::in(['yes', 'no'])],
                'bleeding_time' => ['nullable', 'string', 'max:20'],
                'blood_type' => ['nullable', Rule::in(['A+','A-','B+','B-','AB+','AB-','O+','O-','unknown'])],
                'blood_pressure' => ['nullable', 'string', 'max:20'],
                'pregnant' => ['nullable', Rule::in(['yes', 'no'])],
                'nursing' => ['nullable', Rule::in(['yes', 'no'])],
                'birth_control' => ['nullable', Rule::in(['yes', 'no'])],
                'reason_for_consultation' => ['nullable', 'string', 'max:1000'],
            ];
        }

        if ($minor) {
            $rules['guardian_name'] = ['required', 'string', 'max:150'];
            $rules['guardian_relationship'] = ['required', Rule::in(array_keys(self::GUARDIAN_RELATIONSHIPS))];
            $rules['guardian_contact_number'] = ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'];
            $rules['guardian_occupation'] = ['nullable', 'string', 'max:150'];
            $rules['guardian_confirmed'] = ['accepted'];
            $messages += [
                'guardian_name.required' => 'Please enter the parent or guardian name.',
                'guardian_relationship.required' => 'Please choose the guardian relationship.',
                'guardian_contact_number.required' => 'Please enter the guardian contact number.',
                'guardian_confirmed.accepted' => 'A parent or legal guardian must confirm this health review.',
            ];
        }

        $validator = Validator::make($request->all(), $rules, $messages);

        if ($mode === 'full') {
            $validator->after(function ($validator) use ($request) {
                $allergyList = array_values(array_unique((array) $request->input('allergy_checklist', [])));
                $allergyOther = trim((string) $request->input('allergy_other', ''));
                if (! $request->boolean('allergies_none') && empty($allergyList) && $allergyOther === '') {
                    $validator->errors()->add('allergies', 'Select the allergies or tick "None".');
                }
                if (in_array('other', $allergyList, true) && $allergyOther === '') {
                    $validator->errors()->add('allergy_other', 'Please describe the other allergy.');
                }

                $conditionList = array_values(array_unique((array) $request->input('condition_checklist', [])));
                $conditionOther = trim((string) $request->input('condition_other', ''));
                if (! $request->boolean('medical_conditions_none') && empty($conditionList) && $conditionOther === '') {
                    $validator->errors()->add('medical_conditions', 'Select the conditions or tick "None".');
                }
                if (in_array('other', $conditionList, true) && $conditionOther === '') {
                    $validator->errors()->add('condition_other', 'Please describe the other condition.');
                }

                $medsNone = $request->boolean('medications_none') || $request->input('taking_medications') === 'no';
                if (! $medsNone && trim((string) $request->input('current_medications', '')) === '') {
                    $validator->errors()->add('current_medications', 'Enter the medications or tick "None".');
                }
            });
        }

        $validated = $validator->validate();

        $core = [];
        $history = [];
        if ($mode === 'full') {
            $allergyList = array_values(array_unique((array) $request->input('allergy_checklist', [])));
            $conditionList = array_values(array_unique((array) $request->input('condition_checklist', [])));
            $allergyOther = trim((string) $request->input('allergy_other', ''));
            $conditionOther = trim((string) $request->input('condition_other', ''));
            $medsNone = $request->boolean('medications_none') || $request->input('taking_medications') === 'no';

            $core = [
                'allergies' => $request->boolean('allergies_none')
                    ? 'None'
                    : $this->composeList(self::ALLERGENS, $allergyList, $allergyOther),
                'medical_conditions' => $request->boolean('medical_conditions_none')
                    ? 'None'
                    : $this->composeList(self::CONDITIONS, $conditionList, $conditionOther),
                'current_medications' => $medsNone
                    ? 'None'
                    : trim((string) $request->input('current_medications', '')),
            ];

            foreach (array_keys(self::HISTORY_FIELDS) as $field) {
                $history[$field] = match ($field) {
                    'allergy_checklist' => $allergyList,
                    'condition_checklist' => $conditionList,
                    'allergy_other' => $allergyOther ?: null,
                    'condition_other' => $conditionOther ?: null,
                    default => $validated[$field] ?? null,
                };
            }
        } else {
            $values = $this->latestValues($patient->healthProfile);
            foreach (array_keys(self::CORE_FIELDS) as $field) {
                $core[$field] = $values[$field] ?? null;
            }
            foreach (array_keys(self::HISTORY_FIELDS) as $field) {
                $history[$field] = $values[$field] ?? null;
            }
        }

        $guardian = null;
        if ($minor) {
            $guardian = [
                'name' => trim((string) $validated['guardian_name']),
                'relationship' => $validated['guardian_relationship'],
                'contact_number' => trim((string) $validated['guardian_contact_number']),
                'occupation' => trim((string) ($validated['guardian_occupation'] ?? '')) ?: null,
                'confirmed' => true,
            ];
        }

        return [
            'mode' => $mode,
            'core' => $core,
            'history' => $history,
            'guardian' => $guardian,
            'is_minor' => $minor,
            'due' => $due,
        ];
    }

    /**
     * Persist a booking review. Patient submissions only update the
     * self-reported fields; staff/dentist submissions verify the record.
     */
    public function submit(Patient $patient, array $data, ?User $user, string $source, ?Appointment $appointment = null): HealthReview
    {
        $patient->loadMissing('healthProfile');
        $profile = $patient->healthProfile ?: HealthProfile::create([
            'patient_id' => $patient->patient_id,
            'blood_type' => 'unknown',
        ]);
        $patient->setRelation('healthProfile', $profile);

        $mode = $data['mode'] === 'no_changes' ? 'no_changes' : 'full';
        $old = $source === 'patient' ? $this->latestValues($profile) : $this->officialValues($profile);
        $new = $mode === 'full'
            ? array_merge($data['core'] ?? [], $data['history'] ?? [])
            : $this->latestValues($profile);
        $changed = $mode === 'full' ? $this->changedFields($old, $new) : [];

        $review = $this->createReview($patient, $appointment, $mode === 'no_changes' ? 'no_changes' : 'full', $source, $user, $data, $old, $new, $changed);

        if ($mode === 'full') {
            if ($source === 'patient') {
                $profile->fill([
                    'self_reported_allergies' => $new['allergies'] ?? null,
                    'self_reported_medical_conditions' => $new['medical_conditions'] ?? null,
                    'self_reported_current_medications' => $new['current_medications'] ?? null,
                    'self_reported_medical_history' => $data['history'] ?? [],
                    'self_reported_at' => now(),
                    'self_reported_by_user_id' => $user?->user_id,
                    'last_reviewed_at' => now(),
                    'last_review_source' => 'patient',
                    'updated_by_user_id' => $user?->user_id,
                ])->save();
            } else {
                $this->writeVerified($profile, $data, $source, $user);
            }
        }

        $this->recordGuardian($patient, $data['guardian'] ?? null);

        return $review;
    }

    /**
     * A dentist/staff correction or full clinical review. Writes the verified
     * values, restarts the clock, and logs the old versus new values.
     */
    public function recordClinicalReview(Patient $patient, array $core, User $user, array $profileAttributes = [], ?array $history = null): HealthReview
    {
        $patient->loadMissing('healthProfile');
        $profile = $patient->healthProfile ?: HealthProfile::create([
            'patient_id' => $patient->patient_id,
            'blood_type' => 'unknown',
        ]);
        $patient->setRelation('healthProfile', $profile);

        $source = $user->hasRole('dentist') ? 'dentist' : 'staff';
        $old = $this->officialValues($profile);
        $mergedHistory = array_merge($profile->medical_history ?? [], $history ?? []);
        $new = array_merge($old, $core, $mergedHistory);
        $changed = $this->changedFields($old, $new);

        $review = $this->createReview($patient, null, 'correction', $source, $user, ['guardian' => null], $old, $new, $changed);

        $profile->fill([
            'allergies' => $core['allergies'] ?? null,
            'medical_conditions' => $core['medical_conditions'] ?? null,
            'current_medications' => $core['current_medications'] ?? null,
            'medical_history' => $mergedHistory,
            'blood_type' => $mergedHistory['blood_type'] ?? $profile->blood_type ?? 'unknown',
            'blood_pressure' => $mergedHistory['blood_pressure'] ?? $profile->blood_pressure,
            'clinical_reviewed_at' => now(),
            'last_reviewed_at' => now(),
            'last_review_source' => $source,
            'updated_by_user_id' => $user->user_id,
            'self_reported_allergies' => null,
            'self_reported_medical_conditions' => null,
            'self_reported_current_medications' => null,
            'self_reported_medical_history' => null,
            'self_reported_at' => null,
            'self_reported_by_user_id' => null,
        ] + $profileAttributes)->save();

        return $review;
    }

    public function changedFields(array $old, array $new): array
    {
        $changed = [];
        foreach (self::DIFF_FIELDS as $field => $label) {
            $before = $this->normaliseForComparison($old[$field] ?? null);
            $after = $this->normaliseForComparison($new[$field] ?? null);
            if ($before !== $after) {
                $changed[$field] = ['old' => $old[$field] ?? null, 'new' => $new[$field] ?? null];
            }
        }

        return $changed;
    }

    private function composeList(array $labels, array $selected, string $other): string
    {
        $parts = [];
        foreach ($selected as $key) {
            if (isset($labels[$key])) {
                $parts[] = $labels[$key];
            }
        }

        if ($other !== '') {
            $parts[] = 'Other: '.$other;
        }

        return implode(', ', array_values(array_unique($parts)));
    }

    private function normaliseForComparison(mixed $value): string
    {
        if (is_array($value)) {
            $value = array_values(array_unique(array_map('strval', $value)));
            sort($value);

            return implode('|', $value);
        }

        return mb_strtolower(trim((string) $value));
    }

    private function writeVerified(HealthProfile $profile, array $data, string $source, ?User $user): void
    {
        $history = $data['history'] ?? [];
        $conditions = (array) ($history['condition_checklist'] ?? []);

        $profile->fill([
            'allergies' => $data['core']['allergies'] ?? null,
            'medical_conditions' => $data['core']['medical_conditions'] ?? null,
            'current_medications' => $data['core']['current_medications'] ?? null,
            'medical_history' => $history,
            'structured_checklist' => [
                'items' => $conditions,
                'other_details' => $history['condition_other'] ?? null,
            ],
            'blood_type' => $history['blood_type'] ?? 'unknown',
            'blood_pressure' => $history['blood_pressure'] ?? null,
            'clinical_reviewed_at' => now(),
            'last_reviewed_at' => now(),
            'last_review_source' => $source,
            'updated_by_user_id' => $user?->user_id,
            'self_reported_allergies' => null,
            'self_reported_medical_conditions' => null,
            'self_reported_current_medications' => null,
            'self_reported_medical_history' => null,
            'self_reported_at' => null,
            'self_reported_by_user_id' => null,
        ])->save();
    }

    private function createReview(Patient $patient, ?Appointment $appointment, string $type, string $source, ?User $user, array $data, array $old, array $new, array $changed): HealthReview
    {
        $guardian = $data['guardian'] ?? null;

        $review = HealthReview::create([
            'patient_id' => $patient->patient_id,
            'appointment_id' => $appointment?->appointment_id,
            'review_type' => $type,
            'source' => $source,
            'user_id' => $user?->user_id,
            'is_guardian' => $guardian !== null,
            'guardian_name' => $guardian['name'] ?? null,
            'guardian_relationship' => $guardian['relationship'] ?? null,
            'guardian_contact_number' => $guardian['contact_number'] ?? null,
            'guardian_occupation' => $guardian['occupation'] ?? null,
            'guardian_confirmed' => (bool) ($guardian['confirmed'] ?? false),
            'old_values' => $old,
            'new_values' => $new,
            'changed_fields' => $changed ?: null,
            'reviewed_at' => now(),
        ]);

        Audit::log(
            'create',
            'pat_health_reviews',
            $review->health_review_id,
            'Health review recorded ('.$type.', '.$source.')',
            $old,
            $new,
            $user?->user_id
        );

        return $review;
    }

    private function recordGuardian(Patient $patient, ?array $guardian): void
    {
        if (! $guardian || empty($guardian['confirmed'])) {
            return;
        }

        Consent::create([
            'user_id' => $patient->user_id,
            'patient_id' => $patient->patient_id,
            'consent_type' => 'parental_treatment',
            'policy_version' => Settings::get('privacy_policy_version'),
            'is_accepted' => 1,
            'accepted_at' => now(),
            'ip_address' => request()?->ip(),
        ]);

        $patient->guardian_name = $guardian['name'];
        $patient->guardian_relationship = self::GUARDIAN_RELATIONSHIPS[$guardian['relationship']] ?? $guardian['relationship'];
        if ($patient->isDirty()) {
            $patient->save();
        }
    }
}
