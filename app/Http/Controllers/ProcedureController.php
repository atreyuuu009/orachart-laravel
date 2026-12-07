<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\HealthProfile;
use App\Models\LabRequest;
use App\Models\OdoConditionCode;
use App\Models\OdoFinding;
use App\Models\PatVisitRecord;
use App\Models\Prescription;
use App\Services\BookingService;
use App\Support\Audit;
use Illuminate\Http\Request;

/**
 * Task 2: the dentist's procedure screen.
 *
 * On-going = confirmed or rescheduled appointment + a pat_visit_records row (created at arrival).
 * Dentists may only open/edit their own on-going appointment; admins are read-only.
 * After BookingService::complete() the same screen can be reopened read-only.
 */
class ProcedureController extends Controller
{
    public function __construct(private BookingService $booking) {}

    public function show(Request $request, Appointment $appointment)
    {
        $user = $request->user();
        abort_unless($user->hasRole('admin', 'dentist'), 403);

        $appointment->load(['patient.healthProfile', 'service', 'dentist.user', 'treatmentPlan', 'visitRecord']);
        $this->authorizeView($user, $appointment);

        $visit = $appointment->visitRecord;
        abort_if(! $visit, 404, 'This appointment has not been marked as arrived yet.');
        abort_unless(
            in_array($appointment->status, ['confirmed', 'rescheduled', 'completed'], true),
            404,
            'This appointment is not on going.'
        );

        $readOnly = $user->hasRole('admin') || $appointment->status === 'completed';

        $lastVisit = PatVisitRecord::with('dentist.user')
            ->where('patient_id', $appointment->patient_id)
            ->where('visit_record_id', '!=', $visit->visit_record_id)
            ->orderByDesc('visit_date')
            ->orderByDesc('visit_record_id')
            ->first();

        $findings = OdoFinding::with('condition')
            ->where('patient_id', $appointment->patient_id)
            ->orderBy('tooth_number')
            ->get();

        $todayFindings = OdoFinding::with('condition')
            ->where('visit_record_id', $visit->visit_record_id)
            ->orderByDesc('updated_at')
            ->orderByDesc('finding_id')
            ->get();

        $prescriptions = Prescription::where('visit_record_id', $visit->visit_record_id)
            ->orderBy('prescription_id')
            ->get();

        $labRequests = LabRequest::where('visit_record_id', $visit->visit_record_id)
            ->orderBy('lab_request_id')
            ->get();

        // "Visit X of Y": use the treatment plan when present, otherwise the
        // patient's visit count up to and including this one.
        $visitCountToDate = PatVisitRecord::where('patient_id', $appointment->patient_id)
            ->where('visit_record_id', '<=', $visit->visit_record_id)
            ->count();
        $visitNumber = (int) ($appointment->visit_number ?: $visitCountToDate ?: 1);
        $totalVisits = (int) ($appointment->treatmentPlan?->planned_visits ?: $visitCountToDate ?: 1);
        $totalVisits = max($visitNumber, $totalVisits);

        return view('procedure.show', [
            'patient' => $appointment->patient,
            'appointment' => $appointment,
            'visit' => $visit,
            'lastVisit' => $lastVisit,
            'findings' => $findings,
            'todayFindings' => $todayFindings,
            'prescriptions' => $prescriptions,
            'labRequests' => $labRequests,
            'conditions' => OdoConditionCode::where('is_active', 1)->orderBy('category')->orderBy('label')->get(),
            'visitNumber' => $visitNumber,
            'totalVisits' => $totalVisits,
            'readOnly' => $readOnly,
            'canEdit' => ! $readOnly,
        ]);
    }

    /** Autosave / Save draft: clinical notes plus the patient's height and weight. */
    public function updateNotes(Request $request, Appointment $appointment)
    {
        $visit = $this->writable($request, $appointment);

        $data = $request->validate([
            'chief_complaint' => 'nullable|string|max:65535',
            'diagnosis' => 'nullable|string|max:65535',
            'clinical_notes' => 'nullable|string|max:65535',
            'height_cm' => 'nullable|numeric|min:0|max:999.99',
            'weight_kg' => 'nullable|numeric|min:0|max:999.99',
        ]);

        $vitals = $this->pullVitals($data);
        $visit->update($data);
        $this->saveVitals($visit, $vitals);
        Audit::log('update', 'pat_visit_records', $visit->visit_record_id, 'Procedure notes saved as draft');

        return response()->json([
            'ok' => true,
            'saved_at' => now()->format('g:i A'),
            'notes' => [
                'chief_complaint' => $visit->chief_complaint,
                'diagnosis' => $visit->diagnosis,
                'clinical_notes' => $visit->clinical_notes,
            ],
        ]);
    }

    public function storePrescription(Request $request, Appointment $appointment)
    {
        $visit = $this->writable($request, $appointment);

        $data = $request->validate([
            'medication_name' => 'required|string|max:150',
            'dosage' => 'nullable|string|max:100',
            'frequency' => 'nullable|string|max:100',
            'duration' => 'nullable|string|max:100',
            'instructions' => 'nullable|string|max:500',
        ]);

        $prescription = Prescription::create([
            'visit_record_id' => $visit->visit_record_id,
            'patient_id' => $visit->patient_id,
            'dentist_id' => $request->user()->dentist->dentist_id,
            'medication_name' => $data['medication_name'],
            'dosage' => $data['dosage'] ?? null,
            'frequency' => $data['frequency'] ?? null,
            'duration' => $data['duration'] ?? null,
            'instructions' => $data['instructions'] ?? null,
        ]);

        Audit::log('create', 'pat_prescriptions', $prescription->prescription_id, 'Prescription added: '.$prescription->medication_name);

        return response()->json([
            'ok' => true,
            'prescription' => $this->presentPrescription($prescription),
        ], 201);
    }

    public function destroyPrescription(Request $request, Appointment $appointment, Prescription $prescription)
    {
        $visit = $this->writable($request, $appointment);
        abort_unless((int) $prescription->visit_record_id === (int) $visit->visit_record_id, 404);

        $name = $prescription->medication_name;
        $prescription->delete();
        Audit::log('delete', 'pat_prescriptions', $prescription->prescription_id, 'Prescription removed: '.$name);

        return response()->json(['ok' => true]);
    }

    public function storeLabRequest(Request $request, Appointment $appointment)
    {
        $visit = $this->writable($request, $appointment);

        $data = $request->validate([
            'scan_type' => 'required|string|max:100',
            'reason' => 'nullable|string|max:500',
        ]);

        $lab = LabRequest::create([
            'patient_id' => $visit->patient_id,
            'visit_record_id' => $visit->visit_record_id,
            'dentist_id' => $request->user()->dentist->dentist_id,
            'scan_type' => $data['scan_type'],
            'reason' => $data['reason'] ?? null,
            'status' => 'requested',
        ]);

        Audit::log('create', 'pat_lab_requests', $lab->lab_request_id, 'Lab/scan request added: '.$lab->scan_type);

        return response()->json([
            'ok' => true,
            'lab_request' => $this->presentLabRequest($lab),
        ], 201);
    }

    public function destroyLabRequest(Request $request, Appointment $appointment, LabRequest $labRequest)
    {
        $visit = $this->writable($request, $appointment);
        abort_unless((int) $labRequest->visit_record_id === (int) $visit->visit_record_id, 404);

        $scanType = $labRequest->scan_type;
        $id = $labRequest->lab_request_id;
        $labRequest->delete();
        Audit::log('delete', 'pat_lab_requests', $id, 'Lab/scan request removed: '.$scanType);

        return response()->json(['ok' => true]);
    }

    public function finish(Request $request, Appointment $appointment)
    {
        $visit = $this->writable($request, $appointment);

        $data = $request->validate([
            'chief_complaint' => 'nullable|string|max:65535',
            'diagnosis' => 'nullable|string|max:65535',
            'clinical_notes' => 'nullable|string|max:65535',
            'height_cm' => 'nullable|numeric|min:0|max:999.99',
            'weight_kg' => 'nullable|numeric|min:0|max:999.99',
            'confirm_incomplete' => 'nullable|boolean',
        ]);

        // Persist whatever is currently on screen before checking completeness.
        $vitals = $this->pullVitals($data);
        $notes = [];
        foreach (['chief_complaint', 'diagnosis', 'clinical_notes'] as $field) {
            if (array_key_exists($field, $data)) {
                $notes[$field] = $data[$field];
            }
        }
        if ($notes !== []) {
            $visit->update($notes);
            $visit->refresh();
        }
        $this->saveVitals($visit, $vitals);

        $missing = [];
        if (blank($visit->diagnosis)) {
            $missing[] = 'Diagnosis';
        }
        if (blank($visit->clinical_notes)) {
            $missing[] = 'Clinical notes';
        }

        if ($missing !== [] && ! $request->boolean('confirm_incomplete')) {
            return response()->json([
                'message' => implode(' and ', $missing).' should not be empty.',
                'requires_confirmation' => true,
                'missing' => $missing,
            ], 422);
        }

        // The existing service queues the thank-you and recall e-mails.
        $this->booking->complete($appointment);
        Audit::log(
            'update',
            'pat_visit_records',
            $visit->visit_record_id,
            'Procedure finished for appointment #'.$appointment->appointment_id
        );

        return response()->json([
            'ok' => true,
            'message' => 'Procedure finished. Billing is now ready for staff.',
            'redirect' => route('procedure.finished', $appointment),
        ]);
    }

    public function finished(Request $request, Appointment $appointment)
    {
        $user = $request->user();
        abort_unless($user->hasRole('admin', 'dentist'), 403);

        $appointment->load(['patient', 'service', 'dentist.user']);
        $this->authorizeView($user, $appointment);
        abort_unless($appointment->status === 'completed', 404, 'This procedure is not finished yet.');

        return view('procedure.finished', ['appointment' => $appointment]);
    }

    // ---------------------------------------------------------------- helpers
    /** Remove height/weight from the validated payload so they are not written to the visit row. */
    private function pullVitals(array &$data): array
    {
        $vitals = [];
        foreach (['height_cm', 'weight_kg'] as $field) {
            if (array_key_exists($field, $data)) {
                $vitals[$field] = $data[$field];
                unset($data[$field]);
            }
        }

        return $vitals;
    }

    /** Height and weight live on the patient's health profile, not on the visit. */
    private function saveVitals(PatVisitRecord $visit, array $vitals): void
    {
        if ($vitals === []) {
            return;
        }

        HealthProfile::firstOrNew(['patient_id' => $visit->patient_id])
            ->fill($vitals)
            ->save();
    }

    private function authorizeView($user, Appointment $appointment): void
    {
        if ($user->hasRole('admin')) {
            return;
        }

        abort_unless(
            $user->hasRole('dentist')
                && $user->dentist
                && (int) $appointment->assigned_dentist_id === (int) $user->dentist->dentist_id,
            403,
            'You can only open procedures for your own appointments.'
        );
    }

    /** A writable procedure must belong to the signed-in dentist and still be on going. */
    private function writable(Request $request, Appointment $appointment): PatVisitRecord
    {
        $user = $request->user();
        abort_unless(
            $user->hasRole('dentist')
                && $user->dentist
                && (int) $appointment->assigned_dentist_id === (int) $user->dentist->dentist_id,
            403,
            'Only the assigned dentist can edit this procedure.'
        );

        $visit = $appointment->visitRecord;
        abort_if(! $visit, 404, 'This appointment has not been marked as arrived yet.');
        abort_unless(in_array($appointment->status, Appointment::ACTIVE_VISIT, true), 409, 'This procedure is no longer editable.');

        return $visit;
    }

    private function presentPrescription(Prescription $p): array
    {
        return [
            'id' => $p->prescription_id,
            'medication_name' => $p->medication_name,
            'dosage' => $p->dosage,
            'frequency' => $p->frequency,
            'duration' => $p->duration,
            'instructions' => $p->instructions,
        ];
    }

    private function presentLabRequest(LabRequest $lab): array
    {
        return [
            'id' => $lab->lab_request_id,
            'scan_type' => $lab->scan_type,
            'reason' => $lab->reason,
            'status' => ucfirst((string) ($lab->status ?: 'requested')),
        ];
    }
}
