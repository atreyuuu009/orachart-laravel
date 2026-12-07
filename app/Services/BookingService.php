<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\Service;
use App\Models\SlotLock;
use App\Models\TimeOff;
use App\Models\TreatmentPlan;
use App\Support\Audit;
use App\Support\NoteTags;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class BookingService
{
    public function __construct(private AvailabilityService $availability, private DurationResolver $durations) {}

    /** Re-run availability for one exact start time; returns the open slot or throws. */
    public function resolveSlot(Service $svc, Carbon $start, ?int $dentistId, bool $emergency, ?int $exclude = null, ?string $session = null, bool $ignoreNotice = false, array $factors = [], ?int $durationOverride = null): array
    {
        $r = $this->availability->slots($svc, $start->copy()->startOfDay(), $dentistId, $emergency, $exclude, $session, false, $ignoreNotice, $factors, $durationOverride);
        foreach ($r['slots'] as $s) {
            if ($s['time'] === $start->format('H:i')) {
                if ($s['state'] === 'open') return $s;
                break;
            }
        }
        throw new SlotUnavailable('That time is no longer available. Please choose another slot.');
    }

    /** Temporary hold (apt_slot_locks) while the patient fills in the form. One hold per browser session. */
    public function hold(string $session, Service $svc, Carbon $start, ?int $dentistId, bool $emergency, ?int $exclude = null, bool $ignoreNotice = false, array $factors = []): SlotLock
    {
        SlotLock::where('expires_at', '<', now())->delete();
        SlotLock::where('session_id', $session)->delete();

        $slot = $this->resolveSlot($svc, $start, $dentistId, $emergency, $exclude, $session, $ignoreNotice, $factors);

        // A reschedule hold must keep the old appointment's actual length.
        $override = $exclude ? Appointment::find($exclude)?->treatment_minutes : null;
        $dur = ($override !== null && $override > 0)
            ? $override
            : $this->durations->resolve($svc, $factors);
        try {
            return SlotLock::create([
                'dentist_id' => $slot['dentist_id'],
                'start_at' => $start,
                'end_at' => $start->copy()->addMinutes($dur + Settings::int('buffer_after_minutes')),
                'session_id' => $session,
                'expires_at' => now()->addMinutes(Settings::int('slot_lock_minutes') ?: 5),
            ]);
        } catch (QueryException $e) {
            throw new SlotUnavailable('Someone else just took that slot. Please choose another.');
        }
    }

    /**
     * Create an appointment. Concurrency: bookings for the same dentists are serialised with
     * SELECT ... FOR UPDATE on usr_dentists, then availability is re-checked inside the transaction.
     *
     * @param array{patient_id:int,service_id:int,dentist_id?:?int,start:Carbon,emergency?:bool,notes?:?string,status?:string,
     *              booked_by?:?int,confirmed_by?:?int,session?:?string,exclude?:?int,rescheduled_from?:?int,
     *              treatment_plan_id?:?int,visit_number?:?int,ignore_notice?:bool,factors?:array,duration_override?:?int,booking_mode?:?string} $d
     */
    public function book(array $d): Appointment
    {
        $svc = Service::findOrFail($d['service_id']);
        if (! $svc->is_active || ! $svc->is_bookable || $svc->is_addon) {
            if (empty($d['allow_archived_service'])) {
                throw new SlotUnavailable('This procedure is no longer available for new bookings.');
            }
        }
        $dentistId = $d['dentist_id'] ?? null;
        $emergency = (bool) ($d['emergency'] ?? false);
        $ignoreNotice = (bool) ($d['ignore_notice'] ?? false);
        $factors = (array) ($d['factors'] ?? []);
        $durationOverride = $d['duration_override'] ?? null;

        return DB::transaction(function () use ($d, $svc, $dentistId, $emergency, $ignoreNotice, $factors, $durationOverride) {
            $pool = $this->availability->eligibleDentists($svc, $dentistId);
            if ($pool->isNotEmpty()) {
                Dentist::whereIn('dentist_id', $pool->pluck('dentist_id'))->orderBy('dentist_id')->lockForUpdate()->get();
            }

            // The re-check uses the server-recomputed length, not whatever the
            // browser sent or the (possibly shorter) held slot lock. If the
            // factors changed after the hold and the longer appointment no
            // longer fits, this throws the normal "slot just taken" error.
            $slot = $this->resolveSlot($svc, $d['start'], $dentistId, $emergency, $d['exclude'] ?? null, $d['session'] ?? null, $ignoreNotice, $factors, $durationOverride);
            $dur = $durationOverride !== null
                ? max(1, (int) $durationOverride)
                : $this->durations->resolve($svc, $factors);

            $a = Appointment::create([
                'patient_id' => $d['patient_id'],
                'service_id' => $svc->service_id,
                'requested_dentist_id' => $dentistId,
                'assigned_dentist_id' => $slot['dentist_id'],
                'treatment_plan_id' => $d['treatment_plan_id'] ?? null,
                'visit_number' => $d['visit_number'] ?? null,
                'start_at' => $d['start'],
                'end_at' => $d['start']->copy()->addMinutes($dur + Settings::int('buffer_after_minutes')),
                'status' => $d['status'] ?? 'pending',
                'is_emergency' => $emergency,
                'booking_mode' => ($d['booking_mode'] ?? 'online') === 'at_clinic' ? 'at_clinic' : 'online',
                'rescheduled_from_appointment_id' => $d['rescheduled_from'] ?? null,
                'patient_notes' => isset($d['notes']) ? mb_substr($d['notes'], 0, 500) : null,
                'booked_by_user_id' => $d['booked_by'] ?? null,
                'confirmed_by_user_id' => ($d['status'] ?? 'pending') === 'confirmed' ? ($d['confirmed_by'] ?? null) : null,
            ]);

            if (! $dentistId) Settings::set('round_robin_last_dentist_id', $slot['dentist_id']);
            if (! empty($d['session'])) SlotLock::where('session_id', $d['session'])->delete();
            Audit::log('create', 'apt_appointments', $a->appointment_id, "Appointment booked for {$a->start_at}");
            return $a;
        });
    }

    /** Move to a new time: the old row becomes 'rescheduled' (frees the slot), a new linked row is created. */
    public function reschedule(Appointment $old, Carbon $start, ?int $dentistId, ?int $byUserId, ?string $session = null, ?string $reason = null, bool $ignoreNotice = false): Appointment
    {
        $oldDate = $old->start_at->format('l, F j, Y');
        $oldTime = $old->start_at->format('g:i A');
        $new = DB::transaction(function () use ($old, $start, $dentistId, $byUserId, $session, $reason, $ignoreNotice) {
            $old = Appointment::where('appointment_id', $old->appointment_id)->lockForUpdate()->firstOrFail();
            if (! in_array($old->status, ['pending', 'confirmed'], true) || ! $old->start_at->isFuture()) {
                throw new SlotUnavailable('This appointment has already changed and can no longer be rescheduled.');
            }
            // Keep the length the old appointment actually had. Do NOT re-read
            // the service duration: the treatment may have been extended by
            // tooth factors or a manual staff adjustment.
            // Limitation: this derives the length from (end_at - start_at) minus
            // the CURRENT buffer_after_minutes. Changing that setting later
            // shifts old appointments' derived length by the difference.
            $oldDuration = $old->treatment_minutes;
            if ($oldDuration <= 0) {
                // Defensive: never reschedule a corrupt row into a 1-minute slot.
                $oldDuration = $this->durations->resolve($old->service, NoteTags::parse($old->patient_notes));
            }

            $new = $this->book([
                'patient_id' => $old->patient_id, 'service_id' => $old->service_id, 'dentist_id' => $dentistId,
                'start' => $start, 'emergency' => $old->is_emergency, 'notes' => $old->patient_notes,
                'status' => $old->status === 'pending' ? 'pending' : 'confirmed',
                'booked_by' => $byUserId, 'confirmed_by' => $byUserId, 'session' => $session, 'exclude' => $old->appointment_id,
                'rescheduled_from' => $old->appointment_id,
                'treatment_plan_id' => $old->treatment_plan_id, 'visit_number' => $old->visit_number,
                'ignore_notice' => $ignoreNotice,
                'allow_archived_service' => true,
                'factors' => NoteTags::parse($old->patient_notes),
                'duration_override' => $oldDuration,
                'booking_mode' => $old->booking_mode,
            ]);
            $old->update(['status' => 'rescheduled', 'needs_reschedule' => 0]);
            Notifier::cancelQueued($old->appointment_id);
            Audit::log('update', 'apt_appointments', $old->appointment_id, "Rescheduled to appointment #{$new->appointment_id}".($reason ? '; reason: '.mb_substr($reason, 0, 500) : ''));
            return $new;
        });
        Notifier::forAppointment('appointment_rescheduled', $new, ['old_date' => $oldDate, 'old_time' => $oldTime]);
        if ($new->status === 'confirmed') $this->queueReminder($new);
        return $new;
    }

    public function confirm(Appointment $a, int $userId): void
    {
        $a->update(['status' => 'confirmed', 'confirmed_by_user_id' => $userId]);
        Audit::log('update', 'apt_appointments', $a->appointment_id, 'Appointment confirmed');
        Notifier::forAppointment('booking_confirmed', $a);
        $this->queueReminder($a);
    }

    /** Reject a pending request (stored as cancelled + rejection_reason) or cancel a booking. */
    public function cancel(Appointment $a, string $reason, bool $isRejection = false): void
    {
        $a->update(['status' => 'cancelled', $isRejection ? 'rejection_reason' : 'cancel_reason' => mb_substr($reason, 0, 500), 'needs_reschedule' => 0]);
        Notifier::cancelQueued($a->appointment_id);
        Audit::log('update', 'apt_appointments', $a->appointment_id, $isRejection ? 'Appointment rejected' : 'Appointment cancelled');
        Notifier::forAppointment($isRejection ? 'booking_rejected' : 'appointment_cancelled', $a, ['reason' => $reason]);
    }

    public function complete(Appointment $a): void
    {
        $a->update(['status' => 'completed', 'needs_reschedule' => 0]);
        Audit::log('update', 'apt_appointments', $a->appointment_id, 'Appointment completed');
        if (Settings::bool('reminders_enabled')) {
            Notifier::forAppointment('post_treatment_thank_you', $a, [], $a->end_at->copy()->addHours(2));
            Notifier::forAppointment('recall_reminder', $a, [], $a->end_at->copy()->addMonths(max(1, Settings::int('recall_months'))));
        }
    }

    public function noShow(Appointment $a): void
    {
        $a->update(['status' => 'no_show', 'needs_reschedule' => 0]);
        Notifier::cancelQueued($a->appointment_id);
        Audit::log('update', 'apt_appointments', $a->appointment_id, 'Marked no-show');
    }

    /** Linked follow-up visit for multi-visit treatments (creates the treatment plan on first use). */
    public function followUp(Appointment $prev, Carbon $start, int $byUserId, bool $ignoreNotice = false): Appointment
    {
        return DB::transaction(function () use ($prev, $start, $byUserId, $ignoreNotice) {
            $plan = $prev->treatmentPlan;
            if (! $plan) {
                $plan = TreatmentPlan::create([
                    'patient_id' => $prev->patient_id, 'service_id' => $prev->service_id,
                    'assigned_dentist_id' => $prev->assigned_dentist_id, 'planned_visits' => 2,
                ]);
                $prev->update(['treatment_plan_id' => $plan->treatment_plan_id, 'visit_number' => 1]);
            }
            $next = Appointment::where('treatment_plan_id', $plan->treatment_plan_id)->max('visit_number') + 1;
            $plan->update(['planned_visits' => max($plan->planned_visits, $next)]);

            $a = $this->book([
                'patient_id' => $prev->patient_id, 'service_id' => $prev->service_id, 'dentist_id' => $prev->assigned_dentist_id,
                'start' => $start, 'status' => 'confirmed', 'booked_by' => $byUserId, 'confirmed_by' => $byUserId,
                'treatment_plan_id' => $plan->treatment_plan_id, 'visit_number' => $next, 'ignore_notice' => $ignoreNotice,
                'allow_archived_service' => true,
                'factors' => NoteTags::parse($prev->patient_notes),
                'booking_mode' => $prev->booking_mode,
            ]);
            return $a;
        });
    }

    /**
     * Staff/dentist manually changes only the treatment length. The start time
     * never moves, so no patient e-mail is sent. The new end must fit the same
     * dentist's day window and must not overlap appointments or time off.
     */
    public function adjustDuration(Appointment $a, int $minutes, ?int $byUserId = null): Appointment
    {
        return DB::transaction(function () use ($a, $minutes, $byUserId) {
            $a = Appointment::where('appointment_id', $a->appointment_id)->lockForUpdate()->firstOrFail();

            if (! in_array($a->status, Appointment::OPEN, true) || ! $a->start_at->isFuture()) {
                throw new SlotUnavailable('Only future pending or confirmed appointments can have their length adjusted.');
            }
            if ($minutes < 5 || $minutes > 480) {
                throw new SlotUnavailable('Choose a treatment length between 5 and 480 minutes.');
            }

            $start = $a->start_at->copy();
            $before = Settings::int('buffer_before_minutes');
            $after = Settings::int('buffer_after_minutes');
            $newEnd = $start->copy()->addMinutes($minutes + $after);
            $busyStart = $start->copy()->subMinutes($before);
            $busyEnd = $newEnd;
            $day = $start->copy()->startOfDay();
            $startMin = intdiv($start->getTimestamp() - $day->getTimestamp(), 60);
            $endMin = intdiv($newEnd->getTimestamp() - $day->getTimestamp(), 60);

            if ($a->dentist) {
                $windows = $this->availability->windowsForDentist($a->dentist, $start);
                $fits = false;
                foreach ($windows as [$open, $close]) {
                    if ($startMin >= $open && $endMin <= $close) {
                        $fits = true;
                        break;
                    }
                }
                if (! $fits) {
                    throw new SlotUnavailable('The new length would run outside the clinic or dentist schedule for that day.');
                }
            }

            $clash = Appointment::where('assigned_dentist_id', $a->assigned_dentist_id)
                ->whereIn('status', Appointment::BLOCKING)
                ->where('appointment_id', '!=', $a->appointment_id)
                ->where('start_at', '<', $busyEnd)
                ->where('end_at', '>', $busyStart)
                ->exists();
            if ($clash) {
                throw new SlotUnavailable('This length cannot be saved: another appointment is already booked in that time.');
            }

            $timeOff = TimeOff::where('dentist_id', $a->assigned_dentist_id)
                ->where('start_at', '<', $busyEnd)
                ->where('end_at', '>', $busyStart)
                ->exists();
            if ($timeOff) {
                throw new SlotUnavailable('This length cannot be saved: the dentist has time off in that time.');
            }

            $oldEnd = $a->end_at->copy();
            $oldMinutes = $a->treatment_minutes;
            $a->update(['end_at' => $newEnd]);

            Audit::log(
                'update',
                'apt_appointments',
                $a->appointment_id,
                "Duration adjusted from {$oldMinutes} to {$minutes} minutes",
                ['end_at' => $oldEnd->toDateTimeString()],
                ['end_at' => $newEnd->toDateTimeString()],
                $byUserId
            );

            return $a;
        });
    }

    public function queueReminder(Appointment $a): void
    {
        if (! Settings::bool('reminders_enabled')) return;
        $when = $a->start_at->copy()->subHours(max(1, Settings::int('reminder_hours_before')));
        if ($when->lte(now())) return;
        Notifier::forAppointment(($a->visit_number ?? 1) > 1 ? 'treatment_reminder' : 'appointment_reminder', $a, [], $when);
    }
}
