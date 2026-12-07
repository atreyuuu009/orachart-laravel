<?php

namespace App\Services\Analytics;

use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DemographicsAnalytics
{
    public function data(array $r): array
    {
        $filters = $r['filters'];
        $patients = DB::table('pat_patients')->whereNull('deleted_at');
        if (($filters['type'] ?? 'all') === 'online') $patients->whereNotNull('user_id');
        if (($filters['type'] ?? 'all') === 'walkin') $patients->whereNull('user_id');

        $start = $r['start']->copy()->startOfDay();
        $end = $r['end']->copy()->endOfDay();
        $previousStart = $r['previous_start']->copy()->startOfDay();
        $previousEnd = $r['previous_end']->copy()->endOfDay();

        $appointmentsFor = fn (Carbon $from, Carbon $to) => DB::table('apt_appointments as a')
            ->join('pat_patients as p', 'p.patient_id', '=', 'a.patient_id')
            ->whereNull('p.deleted_at')
            ->whereBetween('a.start_at', [$from, $to])
            ->where('a.status', '!=', 'rescheduled')
            ->where(fn ($q) => $q->where('a.status', '!=', 'cancelled')->orWhereNull('a.rejection_reason'))
            ->when(($filters['type'] ?? 'all') === 'online', fn ($q) => $q->whereNotNull('p.user_id'))
            ->when(($filters['type'] ?? 'all') === 'walkin', fn ($q) => $q->whereNull('p.user_id'));

        $currentRows = $appointmentsFor($start, $end)->selectRaw('a.status, COUNT(*) as total')->groupBy('a.status')->pluck('total', 'status');
        $previousRows = $appointmentsFor($previousStart, $previousEnd)->selectRaw('a.status, COUNT(*) as total')->groupBy('a.status')->pluck('total', 'status');
        $counts = fn ($rows) => [
            'total' => (int) $rows->sum(),
            'completed' => (int) ($rows['completed'] ?? 0),
            'no_show' => (int) ($rows['no_show'] ?? 0),
            'cancelled' => (int) ($rows['cancelled'] ?? 0),
        ];
        $current = $counts($currentRows);
        $previous = $counts($previousRows);

        $weekly = $appointmentsFor($start, $end)
            ->selectRaw("YEARWEEK(a.start_at, 3) as bucket, MIN(DATE(a.start_at)) as first_day, COUNT(*) as total, SUM(a.status = 'completed') as completed")
            ->groupBy('bucket')->orderBy('bucket')->get()
            ->map(fn ($row) => ['label' => Carbon::parse($row->first_day)->format('M j'), 'total' => (int) $row->total, 'completed' => (int) $row->completed]);

        $monthly = $appointmentsFor($start, $end)
            ->selectRaw("DATE_FORMAT(a.start_at, '%Y-%m') as month, SUM(a.status = 'completed') as completed, SUM(a.status = 'no_show') as no_show, SUM(a.status = 'cancelled') as cancelled, SUM(a.status IN ('pending','confirmed')) as upcoming")
            ->groupBy('month')->orderBy('month')->get()
            ->map(fn ($row) => ['label' => $row->month, 'completed' => (int) $row->completed, 'no_show' => (int) $row->no_show, 'cancelled' => (int) $row->cancelled, 'upcoming' => (int) $row->upcoming]);

        $recallCutoff = now()->subMonths(max(1, Settings::int('recall_months')))->toDateString();
        $lastVisits = DB::table('pat_visit_records')->select('patient_id')->selectRaw('MAX(visit_date) as last_visit')->groupBy('patient_id');
        $recallQuery = DB::table('pat_patients as p')->leftJoinSub($lastVisits, 'visits', fn ($join) => $join->on('visits.patient_id', '=', 'p.patient_id'))
            ->whereNull('p.deleted_at')->where(function ($q) use ($recallCutoff) {
                $q->where('visits.last_visit', '<=', $recallCutoff)->orWhereNull('visits.last_visit');
            })
            ->when(($filters['type'] ?? 'all') === 'online', fn ($q) => $q->whereNotNull('p.user_id'))
            ->when(($filters['type'] ?? 'all') === 'walkin', fn ($q) => $q->whereNull('p.user_id'))
            ->select(['p.patient_id', 'p.first_name', 'p.middle_name', 'p.last_name', 'p.contact_number', 'p.email', 'p.user_id', 'visits.last_visit'])
            ->selectRaw("CASE WHEN visits.last_visit IS NULL OR visits.last_visit <= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) THEN '12+ months' WHEN visits.last_visit <= DATE_SUB(CURDATE(), INTERVAL 9 MONTH) THEN '9–12 months' ELSE '6–9 months' END as bracket")
            ->orderByRaw('visits.last_visit IS NOT NULL')
            ->orderBy('visits.last_visit')->limit(100);

        $recallBuckets = (clone $recallQuery)->reorder()->limit(null)->select([])->selectRaw("CASE WHEN visits.last_visit IS NULL OR visits.last_visit <= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) THEN '12+ months' WHEN visits.last_visit <= DATE_SUB(CURDATE(), INTERVAL 9 MONTH) THEN '9–12 months' ELSE '6–9 months' END as bracket");
        $bracketRows = DB::query()->fromSub($recallBuckets, 'recall')->selectRaw('bracket, COUNT(*) as total')->groupBy('bracket')->get();
        $brackets = ['6–9 months' => 0, '9–12 months' => 0, '12+ months' => 0];
        foreach ($bracketRows as $row) $brackets[$row->bracket] = (int) $row->total;
        $recallPatients = $recallQuery->get()->map(fn ($patient) => [
            'id' => $patient->patient_id,
            'name' => trim($patient->first_name.' '.($patient->middle_name ? $patient->middle_name.' ' : '').$patient->last_name),
            'last_visit' => $patient->last_visit,
            'contact' => $patient->contact_number,
            'email' => $patient->email,
            'can_email' => (bool) $patient->email,
        ]);

        $trend = $previous['total'] === 0 ? null : round((($current['total'] - $previous['total']) / $previous['total']) * 100, 1);
        $rate = fn (int $numerator, int $denominator) => $denominator ? round(100 * $numerator / $denominator, 1) : 0;
        $currentResolved = $current['completed'] + $current['no_show'] + $current['cancelled'];
        $previousResolved = $previous['completed'] + $previous['no_show'] + $previous['cancelled'];

        return [
            'appointments' => [
                'total' => $current['total'], 'completed' => $current['completed'],
                'completion_rate' => $rate($current['completed'], $current['total']), 'trend' => $trend,
                'weekly' => $weekly,
            ],
            'outcomes' => [
                'no_show_rate' => $rate($current['no_show'], $currentResolved),
                'cancelled_rate' => $rate($current['cancelled'], $currentResolved),
                'no_show_change' => round($rate($current['no_show'], $currentResolved) - $rate($previous['no_show'], $previousResolved), 1),
                'cancelled_change' => round($rate($current['cancelled'], $currentResolved) - $rate($previous['cancelled'], $previousResolved), 1),
                'monthly' => $monthly,
            ],
            'recall' => ['count' => array_sum($brackets), 'brackets' => $brackets, 'patients' => $recallPatients],
            'kpis' => [
                'total' => (clone $patients)->count(),
                'new' => (clone $patients)->whereBetween('created_at', [$start, $end])->count(),
                'registered' => (clone $patients)->whereNotNull('user_id')->count(),
                'walkin' => (clone $patients)->whereNull('user_id')->count(),
                'active' => DB::table('apt_appointments')->where('status', 'completed')->where('start_at', '>=', now()->subMonths(12))->distinct()->count('patient_id'),
                'age_average' => null, 'age_median' => null,
            ],
            'new_months' => DB::table('pat_patients')->whereNull('deleted_at')->where('created_at', '>=', now()->subMonths(12))->selectRaw("DATE_FORMAT(created_at,'%Y-%m') month,SUM(user_id IS NOT NULL) online,SUM(user_id IS NULL) walkin")->groupBy('month')->orderBy('month')->get(),
        ];
    }
}
