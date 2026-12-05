<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\OdoFinding;
use App\Models\PatVisitRecord;
use App\Models\Patient;
use Illuminate\Http\Request;

class PatientRecordController extends Controller
{
    /**
     * Focused, read-mostly record screen used when a patient arrives.
     * Dentists may only open their own appointment's patient; admins are read-only.
     */
    public function show(Request $request, Patient $patient)
    {
        $user = $request->user();
        abort_unless($user->hasRole('admin', 'dentist'), 403);

        $appointmentId = (int) $request->query('appointment');
        abort_if($appointmentId === 0, 404, 'Choose an appointment to open the patient record.');

        $appointment = Appointment::with(['service', 'dentist.user', 'treatmentPlan', 'visitRecord'])
            ->where('patient_id', $patient->patient_id)
            ->where('appointment_id', $appointmentId)
            ->firstOrFail();

        if ($user->hasRole('dentist')) {
            abort_unless(
                $user->dentist && (int) $appointment->assigned_dentist_id === (int) $user->dentist->dentist_id,
                403,
                'You can only open records for your own assigned appointments.'
            );
        }

        $patient->load('healthProfile.updatedBy');

        // Past clinical visits, excluding the arrival record for the appointment being opened.
        $pastRecords = PatVisitRecord::with(['dentist.user', 'appointment', 'prescriptions', 'labRequests'])
            ->where('patient_id', $patient->patient_id)
            ->where(function ($q) use ($appointment) {
                $q->whereNull('appointment_id')
                    ->orWhere('appointment_id', '!=', $appointment->appointment_id);
            })
            ->orderByDesc('visit_date')
            ->orderByDesc('visit_record_id')
            ->get();

        $findings = OdoFinding::with('condition')
            ->where('patient_id', $patient->patient_id)
            ->orderBy('tooth_number')
            ->get();

        $canStart = $user->hasRole('dentist')
            && $user->dentist
            && (int) $appointment->assigned_dentist_id === (int) $user->dentist->dentist_id;

        return view('patients.record', [
            'patient' => $patient,
            'appointment' => $appointment,
            'pastRecords' => $pastRecords,
            'findings' => $findings,
            'canStart' => $canStart,
            'canEditHealth' => $user->hasRole('dentist'),
            'isAdmin' => $user->hasRole('admin'),
        ]);
    }
}
