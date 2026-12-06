<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\ScheduleOverride;
use App\Models\Dentist;
use App\Models\ClinicHour;
use App\Models\TimeOff;
use App\Models\EmergencyBlock;
use App\Models\DentistSchedule;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\SlotUnavailable;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CalendarController extends Controller
{
    public function index(Request $request)
    {
        try {
            $month = Carbon::createFromFormat('Y-m-d', $request->query('month', now()->format('Y-m')).'-01')->startOfDay();
        } catch (\Throwable $e) {
            $month = now()->startOfMonth();
        }
        $selected = $request->query('date');
        try { $selected = $selected ? Carbon::parse($selected)->startOfDay() : null; } catch (\Throwable $e) { $selected = null; }
        if (! $selected || ! $selected->isSameMonth($month)) {
            $selected = now()->isSameMonth($month) ? now()->startOfDay() : $month->copy();
        }

        $gridStart = $month->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $byDay = Appointment::visibleTo($request->user())->with('patient', 'service', 'dentist.user')
            ->whereIn('status', ['pending', 'confirmed', 'completed'])
            ->whereBetween('start_at', [$gridStart, $gridEnd])->orderBy('start_at')->get()
            ->groupBy(fn ($a) => $a->start_at->toDateString());

        $closedDow = ClinicHour::where('is_closed', 1)->pluck('day_of_week')->all();
        $closedDates = ScheduleOverride::whereNull('dentist_id')->where('is_closed', 1)
            ->whereBetween('override_date', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->get()->map(fn ($o) => $o->override_date->toDateString())->all();

        $selectedWindows = app(AvailabilityService::class)->clinicWindows($selected);
        $clinicHours = ClinicHour::where('is_closed', 0)->whereNotNull('open_time')->whereNotNull('close_time')->get();
        $min = $selectedWindows ? min(array_map(fn ($w) => (int) $w[0], $selectedWindows)) : ($clinicHours->isEmpty() ? 8 * 60 : $clinicHours->min(fn ($h) => Carbon::parse($h->open_time)->hour * 60 + Carbon::parse($h->open_time)->minute));
        $max = $selectedWindows ? max(array_map(fn ($w) => (int) $w[1], $selectedWindows)) : ($clinicHours->isEmpty() ? 18 * 60 : $clinicHours->max(fn ($h) => Carbon::parse($h->close_time)->hour * 60 + Carbon::parse($h->close_time)->minute));
        $dentists = Dentist::with('user')->whereHas('user', fn ($q) => $q->where('is_active', 1))
            ->when($request->user()->hasRole('dentist'), fn ($q) => $q->where('dentist_id', $request->user()->dentist?->dentist_id ?? 0))
            ->orderBy('dentist_id')->get();

        return view('calendar', [
            'month' => $month, 'selected' => $selected, 'gridStart' => $gridStart, 'gridEnd' => $gridEnd,
            'byDay' => $byDay, 'closedDow' => $closedDow, 'closedDates' => $closedDates, 'dentists' => $dentists,
            'clinicStart' => $min, 'clinicEnd' => $max, 'slotInterval' => Settings::int('slot_interval_minutes') ?: 30,
        ]);
    }

    public function dayData(Request $request, AvailabilityService $availability)
    {
        $v = $request->validate(['date' => 'required|date_format:Y-m-d']);
        $date = Carbon::parse($v['date']);
        $dentists = Dentist::with('user')->whereHas('user', fn ($q) => $q->where('is_active', 1))
            ->when($request->user()->hasRole('dentist'), fn ($q) => $q->where('dentist_id', $request->user()->dentist?->dentist_id ?? 0))->get();
        $appointments = Appointment::visibleTo($request->user())->with('patient', 'service', 'dentist.user')
            ->whereIn('status', ['pending', 'confirmed', 'completed'])->whereDate('start_at', $date)->orderBy('start_at')->get();
        $hours = $availability->clinicWindows($date);
        $overridesByDentist = ScheduleOverride::whereIn('dentist_id', $dentists->pluck('dentist_id'))
            ->where('override_date', $date->toDateString())->get()->keyBy('dentist_id');
        $schedulesByDentist = DentistSchedule::whereIn('dentist_id', $dentists->pluck('dentist_id'))
            ->where('is_active', 1)->where('day_of_week', $date->dayOfWeek)->get()->groupBy('dentist_id');
        $dentistWindows = $dentists->mapWithKeys(function ($dentist) use ($date, $hours, $overridesByDentist, $schedulesByDentist) {
            $override = $overridesByDentist->get($dentist->dentist_id);
            if ($override) $windows = ($override->is_closed || ! $override->start_time || ! $override->end_time) ? [] : [[self::minutes($override->start_time), self::minutes($override->end_time)]];
            else {
                $schedule = $schedulesByDentist->get($dentist->dentist_id, collect());
                $windows = $schedule->isEmpty() ? $hours : $schedule->map(fn ($row) => [self::minutes($row->start_time), self::minutes($row->end_time)])->all();
            }
            $windows = collect($windows)->flatMap(function ($window) use ($hours) {
                return collect($hours)->map(function ($clinic) use ($window) {
                    $start = max((int) $clinic[0], (int) $window[0]); $end = min((int) $clinic[1], (int) $window[1]);
                    return $start < $end ? ['start' => self::timeLabel($start), 'end' => self::timeLabel($end)] : null;
                });
            })->filter()->values();
            return [$dentist->dentist_id => $windows];
        });
        return response()->json([
            'date' => $date->toDateString(), 'closed' => empty($hours), 'windows' => array_map(fn ($w) => ['start' => self::timeLabel($w[0]), 'end' => self::timeLabel($w[1])], $hours),
            'interval' => Settings::int('slot_interval_minutes') ?: 30,
            'dentists' => $dentists->map(fn ($d) => ['id' => $d->dentist_id, 'name' => $d->name]),
            'dentist_windows' => $dentistWindows,
            'appointments' => $appointments->map(fn ($a) => ['id'=>$a->appointment_id,'date'=>$a->start_at->toDateString(),'time'=>$a->start_at->format('H:i'),'end'=>($a->treatment_end ?? $a->end_at)->format('H:i'),'dentist_id'=>$a->assigned_dentist_id,'status'=>$a->status]),
            'time_offs' => TimeOff::whereIn('dentist_id', $dentists->pluck('dentist_id'))->where('start_at','<',$date->copy()->endOfDay())->where('end_at','>',$date->copy()->startOfDay())->get(['dentist_id','start_at','end_at']),
            'emergency_windows' => EmergencyBlock::where('is_active',1)->where('day_of_week',$date->dayOfWeek)->get(['dentist_id','start_time','end_time']),
        ]);
    }

    public function reschedule(Request $request, Appointment $appointment, BookingService $booking)
    {
        $user = $request->user();
        abort_unless($user->hasRole('admin','clinic_staff') || ($user->hasRole('dentist') && (int)$user->dentist?->dentist_id === (int)$appointment->assigned_dentist_id), 403);
        abort_unless(in_array($appointment->status, ['pending','confirmed'], true) && $appointment->start_at->isFuture(), 422, 'Only future pending or confirmed appointments can be rescheduled.');
        $v = $request->validate(['date'=>'required|date_format:Y-m-d|after_or_equal:today','time'=>'required|date_format:H:i','dentist_id'=>'required|exists:usr_dentists,dentist_id','reason'=>'nullable|string|max:500']);
        try {
            $new = $booking->reschedule($appointment, Carbon::parse($v['date'].' '.$v['time']), (int)$v['dentist_id'], $user->user_id, $request->session()->getId(), $v['reason'] ?? null, true);
        } catch (SlotUnavailable $e) { return response()->json(['message'=>$e->getMessage()], 409); }
        $new->load('patient.user','service','dentist.user');
        $hasEmail = (bool) ($new->patient->email || $new->patient->user?->email);
        return response()->json(['ok'=>true,'manual_notice'=>!$hasEmail,'has_account'=>(bool)$new->patient->user_id,'appointment'=>['id'=>$new->appointment_id,'date'=>$new->start_at->toDateString(),'time'=>$new->start_at->format('H:i'),'end'=>($new->treatment_end ?? $new->end_at)->format('H:i'),'duration'=>$new->treatment_minutes,'dentist_id'=>$new->assigned_dentist_id,'dentist'=>$new->dentist->name,'status'=>$new->status]]);
    }

    private static function minutes(string $time): int
    {
        $parsed = Carbon::parse($time);
        return $parsed->hour * 60 + $parsed->minute;
    }

    private static function timeLabel(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
