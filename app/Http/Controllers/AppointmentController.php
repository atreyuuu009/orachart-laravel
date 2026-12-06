<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\PatVisitRecord;
use App\Models\Service;
use App\Services\BookingService;
use App\Services\Notifier;
use App\Services\SlotUnavailable;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AppointmentController extends Controller
{
    public function __construct(private BookingService $booking) {}

    // ------------------------------------------------------------ lists
    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:pending,confirmed,rescheduled,cancelled,completed,no_show,needs_reschedule',
            'from' => 'nullable|date', 'to' => 'nullable|date', 'q' => 'nullable|string|max:100',
            'dentist' => 'nullable|exists:usr_dentists,dentist_id', 'procedure' => 'nullable|exists:svc_services,service_id',
            'period' => 'nullable|in:day,week,month,year', 'date' => 'nullable|date', 'sort' => 'nullable|in:asc,desc',
        ]);

        $isNeedsReschedule = $request->query('status') === 'needs_reschedule';
        $sort = $request->query('sort', 'desc'); // retained but not used for custom ordering
        $date = Carbon::parse($request->query('date', today()->toDateString()));
        $period = $request->query('period', 'week');
        $start = $date->copy()->{'startOf'.ucfirst($period)}();
        $end = $date->copy()->{'endOf'.ucfirst($period)}();

        // Dentists get a read-only "view all" list on /appointments/all; everywhere else
        // visibleTo() keeps them scoped to their own chair.
        $viewAll = $request->routeIs('appointments.all');
        $user = $request->user();
        if ($viewAll && ! $user->hasRole('dentist')) {
            return redirect()->route('appointments.index');
        }
        $scoped = fn () => $viewAll ? Appointment::query() : Appointment::visibleTo($user);

        $base = $scoped()->whereBetween('start_at', [$start, $end]);
        if ($dentist = $request->query('dentist')) $base->where('assigned_dentist_id', $dentist);
        if ($procedure = $request->query('procedure')) $base->where('service_id', $procedure);
        if ($f = $request->query('from')) $base->where('start_at', '>=', Carbon::parse($f)->startOfDay());
        if ($t = $request->query('to')) $base->where('start_at', '<=', Carbon::parse($t)->endOfDay());
        if ($term = trim((string) $request->query('q'))) {
            $base->whereHas('patient', fn ($p) => $p->where(fn ($w) =>
                $w
                    ->where('first_name', 'like', "%$term%")
                    ->orWhere('last_name', 'like', "%$term%")
                    ->orWhere('patient_code', 'like', "%$term%")
                    ->orWhere('contact_number', 'like', "%$term%")));
        }

        $groupedStatusCounts = (clone $base)->selectRaw('status, COUNT(*) as cnt')->groupBy('status')->pluck('cnt', 'status');
        $statusCounts = [
            'all' => (int) $groupedStatusCounts->sum(),
            'needs_reschedule' => (clone $base)->open()->where('needs_reschedule', 1)->count(),
            'pending' => (int) ($groupedStatusCounts['pending'] ?? 0),
            'confirmed' => (int) ($groupedStatusCounts['confirmed'] ?? 0),
            'rescheduled' => (int) ($groupedStatusCounts['rescheduled'] ?? 0),
            'completed' => (int) ($groupedStatusCounts['completed'] ?? 0),
            'cancelled' => (int) ($groupedStatusCounts['cancelled'] ?? 0),
            'no_show' => (int) ($groupedStatusCounts['no_show'] ?? 0),
        ];

        $q = (clone $base)->with(['patient', 'service', 'dentist.user', 'emailLogs', 'visitRecord']);

        if ($isNeedsReschedule) {
            $todayStr = today()->toDateString();
            $q->open()->where('apt_appointments.needs_reschedule', 1)
                ->leftJoin('svc_services', 'apt_appointments.service_id', '=', 'svc_services.service_id')
                ->select('apt_appointments.*')
                ->orderByRaw(
                    "CASE \n                        WHEN DATE(apt_appointments.start_at) = '{$todayStr}' THEN 1\n                        WHEN apt_appointments.is_emergency = 1 THEN 2\n                        WHEN apt_appointments.treatment_plan_id IS NOT NULL OR svc_services.is_multi_visit = 1 THEN 3\n                        ELSE 4\n                    END ASC"
                )
                ->orderBy('apt_appointments.start_at', 'ASC');
        } else {
            if ($s = $request->query('status')) {
                $q->where('status', $s);
            }

            // Always chronological (earliest→latest) within each date.
            // Date-group ordering (today+upcoming first) is handled in the view.
            $q->orderBy('start_at', 'asc');
        }

        // Call list for same-day and emergency appointments
        $emergencyCallList = collect();
        if ($isNeedsReschedule && $request->user()->hasRole('admin', 'clinic_staff', 'dentist')) {
            $emergencyCallList = $scoped()
                ->open()
                ->where('needs_reschedule', 1)
                ->where(fn ($w) => $w->whereDate('start_at', today())->orWhere('is_emergency', 1))
                ->with(['patient', 'service', 'dentist.user'])
                ->orderBy('start_at')
                ->get();
        }

        $needsRescheduleCount = $scoped()->open()->where('needs_reschedule', 1)->count();

        return view('appointments.index', [
            'appointments' => $q->paginate(15)->withQueryString(),
            'dentists' => Dentist::with('user')->get(),
            'services' => Service::listed()->orderBy('service_name')->get(),
            'isNeedsReschedule' => $isNeedsReschedule,
            'emergencyCallList' => $emergencyCallList,
            'needsRescheduleCount' => $needsRescheduleCount,
            'statusCounts' => $statusCounts,
            'filterPeriod' => $period,
            'filterDate' => $date,
            'sort' => $sort,
        ]);
    }

    // ------------------------------------------------------------ other actions
    public function mine(Request $request)
    {
        $patient = $request->user()->patient;
        abort_if(! $patient, 403);
        $all = $patient->appointments()->with('service', 'dentist.user', 'visitRecord')->orderByDesc('start_at')->get();

        return view('appointments.mine', [
            'upcoming' => $all->filter(fn ($a) => $a->isOpen() && ($a->start_at->isFuture() || $a->needs_reschedule))->sortBy('start_at')->values(),
            'history' => $all->reject(fn ($a) => $a->isOpen() && ($a->start_at->isFuture() || $a->needs_reschedule))->values(),
        ]);
    }

    // ---------------------------------------------------------- actions
    public function confirm(Request $request, Appointment $appointment)
    {
        $this->authorizeManage($request, $appointment);
        if ($appointment->status !== 'pending') return back()->withErrors(['action' => 'Only pending requests can be confirmed.']);
        $this->booking->confirm($appointment, $request->user()->user_id);
        return back()->with('status', 'Appointment confirmed. The patient was notified by e-mail.');
    }

    /**
     * Staff marks a patient as arrived. A pat_visit_records row is the arrival marker;
     * locking the appointment row makes a double-click create only one visit record.
     */
    public function arrive(Request $request, Appointment $appointment)
    {
        abort_unless($request->user()->hasRole('admin', 'clinic_staff'), 403);
        if (! $appointment->start_at->isToday()) {
            return back()->withErrors(['action' => 'Only today\'s appointments can be marked as arrived.']);
        }
        if (! in_array($appointment->status, Appointment::ACTIVE_VISIT, true)) {
            return back()->withErrors(['action' => 'Only confirmed or rescheduled appointments can be marked as arrived.']);
        }

        $visit = DB::transaction(function () use ($appointment) {
            $locked = Appointment::where('appointment_id', $appointment->appointment_id)->lockForUpdate()->firstOrFail();

            if (PatVisitRecord::where('appointment_id', $locked->appointment_id)->lockForUpdate()->exists()) {
                return null;
            }

            return PatVisitRecord::create([
                'patient_id' => $locked->patient_id,
                'appointment_id' => $locked->appointment_id,
                'dentist_id' => $locked->assigned_dentist_id,
                'visit_date' => today()->toDateString(),
            ]);
        });

        if (! $visit) {
            return back()->with('status', $appointment->patient->full_name.' is already marked as arrived.');
        }

        Audit::log('create', 'pat_visit_records', $visit->visit_record_id, "Patient arrived for appointment #{$appointment->appointment_id}");

        return back()->with('status', $appointment->patient->full_name.' has arrived. The record is now on going.');
    }

    /** Dentist starts (or reopens) the procedure screen for an on-going appointment. */
    public function start(Request $request, Appointment $appointment)
    {
        $user = $request->user();
        abort_unless(
            $user->hasRole('dentist')
                && $user->dentist
                && (int) $appointment->assigned_dentist_id === (int) $user->dentist->dentist_id,
            403
        );

        if (! $appointment->isOngoing()) {
            return back()->withErrors([
                'action' => 'The procedure screen opens after staff marks the patient as arrived.',
            ]);
        }

        Audit::log('update', 'apt_appointments', $appointment->appointment_id, 'Procedure opened');

        return redirect()->route('procedure.show', ['appointment' => $appointment->appointment_id]);
    }

    public function reject(Request $request, Appointment $appointment)
    {
        $this->authorizeManage($request, $appointment);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        if ($appointment->status !== 'pending') return back()->withErrors(['action' => 'Only pending requests can be rejected.']);
        $this->booking->cancel($appointment, $data['reason'], true);
        return back()->with('status', 'Request rejected and the patient was notified.');
    }

    public function cancel(Request $request, Appointment $appointment)
    {
        $this->authorizeManage($request, $appointment, true);
        $data = $request->validate(['reason' => 'nullable|string|max:500']);
        if (! $appointment->isManageable()) return back()->withErrors(['action' => 'This appointment can no longer be cancelled.']);

        $isPatient = $request->user()->hasRole('patient');
        if ($isPatient && ! $appointment->start_at->isFuture() && ! $appointment->needs_reschedule) {
            return back()->withErrors(['action' => 'Past appointments cannot be cancelled.']);
        }

        $reason = $data['reason'] ?? ($isPatient ? ($appointment->needs_reschedule ? 'Cancelled by patient due to clinic closure' : 'Cancelled by patient') : 'Cancelled by clinic');
        $this->booking->cancel($appointment, $reason);
        return back()->with('status', 'Appointment cancelled.');
    }

    public function complete(Request $request, Appointment $appointment)
    {
        $this->authorizeManage($request, $appointment);
        if (! in_array($appointment->status, ['confirmed', 'rescheduled'], true)) return back()->withErrors(['action' => 'Only confirmed or rescheduled appointments can be marked completed.']);
        if ($appointment->start_at->copy()->startOfDay()->gt(today())) {
            return back()->withErrors(['action' => 'This appointment is in the future.']);
        }

        if ($appointment->isOngoing()) {
            return back()->withErrors([
                'action' => 'This procedure is still in progress. The assigned dentist must finish it from the procedure screen before it can be completed.',
            ]);
        }

        $this->booking->complete($appointment);
        return back()->with('status', 'Appointment marked as completed.');
    }

    public function noShow(Request $request, Appointment $appointment)
    {
        $this->authorizeManage($request, $appointment);
        if (! in_array($appointment->status, ['confirmed', 'rescheduled'], true) || $appointment->start_at->copy()->startOfDay()->gt(today())) {
            return back()->withErrors(['action' => 'Only today\'s or past confirmed or rescheduled appointments can be marked as no-show.']);
        }
        if ($appointment->isOngoing()) {
            return back()->withErrors(['action' => 'This procedure is already in progress and cannot be marked as no-show.']);
        }

        $this->booking->noShow($appointment);
        return back()->with('status', 'Marked as no-show.');
    }

    /** Staff/dentist changes the treatment length without moving the start time. */
    public function adjustDuration(Request $request, Appointment $appointment)
    {
        $this->authorizeManage($request, $appointment);

        if (! in_array($appointment->status, ['pending', 'confirmed'], true) || ! $appointment->start_at->isFuture()) {
            return back()->withErrors(['duration' => 'Only future pending or confirmed appointments can have their length adjusted.']);
        }

        $data = $request->validate([
            'duration_minutes' => 'required|integer|min:5|max:480',
        ]);

        try {
            $this->booking->adjustDuration($appointment, (int) $data['duration_minutes'], $request->user()->user_id);
        } catch (SlotUnavailable $e) {
            return back()->withErrors(['duration' => $e->getMessage()]);
        }

        return back()->with('status', 'Appointment length updated to '.$data['duration_minutes'].' minutes.');
    }

    public function followUp(Request $request, Appointment $appointment)
    {
        $this->authorizeManage($request, $appointment);
        $data = $request->validate(['date' => 'required|date_format:Y-m-d|after_or_equal:today', 'time' => 'required|date_format:H:i']);
        $appointment->load('service');
        if ($appointment->status !== 'completed' || ! $appointment->service->is_multi_visit) {
            return back()->withErrors(['action' => 'Follow-up visits are for completed multi-visit treatments.']);
        }

        try {
            $next = $this->booking->followUp($appointment, Carbon::parse($data['date'].' '.$data['time']), $request->user()->user_id, true);
        } catch (SlotUnavailable $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        Notifier::forAppointment('booking_confirmed', $next);
        $this->booking->queueReminder($next);
        return back()->with('status', "Follow-up visit #{$next->visit_number} booked.");
    }

    // ------------------------------------------------------- reschedule
    public function rescheduleForm(Request $request, Appointment $appointment)
    {
        $this->authorizeManage($request, $appointment, true);
        abort_unless($appointment->isManageable(), 403, 'Only active appointments can be rescheduled.');
        return view('booking.reschedule', [
            'appointment' => $appointment->load('patient', 'service', 'dentist.user'),
            'dentists' => Dentist::with('user')->where('is_accepting_bookings', 1)->get(),
        ]);
    }

    public function reschedule(Request $request, Appointment $appointment)
    {
        $this->authorizeManage($request, $appointment, true);
        abort_unless($appointment->isManageable(), 403);
        $v = $request->validate([
            'dentist_id' => 'nullable|exists:usr_dentists,dentist_id',
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'time' => 'required|date_format:H:i',
        ]);

        try {
            $new = $this->booking->reschedule(
                $appointment, Carbon::parse($v['date'].' '.$v['time']), $v['dentist_id'] ?? null,
                $request->user()->user_id, $request->session()->getId(), null,
                $request->user()->hasRole('admin', 'clinic_staff', 'dentist')
            );
        } catch (SlotUnavailable $e) {
            return back()->withInput()->withErrors(['time' => $e->getMessage()]);
        }

        return redirect()->route($request->user()->hasRole('patient') ? 'appointments.mine' : 'appointments.index')
            ->with('status', 'Appointment rescheduled.');
    }

    public function suggestedSlots(Request $request, Appointment $appointment, \App\Services\ScheduleService $schedule)
    {
        $this->authorizeManage($request, $appointment, false);
        return response()->json([
            'appointment_id' => $appointment->appointment_id,
            'patient_name' => $appointment->patient->full_name,
            'service_name' => $appointment->service->service_name,
            'dentist_name' => $appointment->dentist->name,
            'dentist_id' => $appointment->assigned_dentist_id,
            'slots' => $schedule->suggestSlots($appointment, 3),
        ]);
    }

    // ------------------------------------------------------------ guard
    private function authorizeManage(Request $request, Appointment $a, bool $patientAllowed = false): void
    {
        $u = $request->user();
        if ($u->hasRole('admin', 'clinic_staff')) return;
        if ($u->hasRole('dentist') && (int) optional($u->dentist)->dentist_id === (int) $a->assigned_dentist_id) return;
        if ($patientAllowed && $u->hasRole('patient') && (int) optional($u->patient)->patient_id === (int) $a->patient_id) return;
        abort(403);
    }
}
