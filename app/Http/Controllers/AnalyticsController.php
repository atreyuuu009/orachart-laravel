<?php

namespace App\Http\Controllers;

use App\Models\Dentist;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    private const PERIODS = ['this_month', 'last_3_months', 'last_12_months', 'all_time', 'custom'];
    private const TYPES = ['all', 'online', 'walkin'];
    private const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    private const AGE_BRACKETS = [
        ['label' => '0–17', 'min' => 0, 'max' => 17],
        ['label' => '18–34', 'min' => 18, 'max' => 34],
        ['label' => '35–54', 'min' => 35, 'max' => 54],
        ['label' => '55–64', 'min' => 55, 'max' => 64],
        ['label' => '65+', 'min' => 65, 'max' => 200],
    ];

    public function index(Request $request)
    {
        $error = null;
        $dentists = [];

        try {
            $dentists = $this->dentistOptions();
        } catch (\Throwable $e) {
            report($e);
            $error = 'We could not load the analytics data. Please try again.';
        }

        $filters = $this->resolveFilters($request, $dentists);

        try {
            $report = $this->buildReport($filters);
        } catch (\Throwable $e) {
            report($e);
            $report = $this->emptyReport($filters);
            $error = 'We could not load the analytics data. Please try again.';
        }

        return view('admin.analytics', array_merge($report, [
            'dentists' => $dentists,
            'error' => $error,
        ]));
    }

    public function export(Request $request): StreamedResponse
    {
        $dentists = $this->dentistOptions();
        $filters = $this->resolveFilters($request, $dentists);

        try {
            $report = $this->buildReport($filters);
        } catch (\Throwable $e) {
            report($e);
            abort(500, 'Could not generate the analytics export.');
        }

        $filename = 'patient-demographics-'.$filters['range_end']->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Patient Demographics - aggregate export']);
            fputcsv($out, ['Generated at', $report['generated_at']]);
            fputcsv($out, ['Period', $report['filters']['period_label']]);
            fputcsv($out, ['Dentist', $report['filters']['dentist_label']]);
            fputcsv($out, ['Patient type', $report['filters']['type_label']]);
            fputcsv($out, []);

            fputcsv($out, ['KPI', 'Value', 'Definition']);
            foreach ($report['kpis'] as $kpi) {
                fputcsv($out, [$kpi['label'], $kpi['display'], $kpi['definition']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Age group', 'Online', 'Walk-in', 'Total']);
            foreach ($report['charts']['age']['labels'] as $i => $label) {
                $online = $report['charts']['age']['online'][$i] ?? 0;
                $walkin = $report['charts']['age']['walkin'][$i] ?? 0;
                fputcsv($out, [$label, $online, $walkin, $online + $walkin]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Sex', 'Patients', '% of total']);
            $sexTotal = max(1, $report['charts']['sex']['total']);
            foreach ($report['charts']['sex']['labels'] as $i => $label) {
                $n = $report['charts']['sex']['counts'][$i] ?? 0;
                fputcsv($out, [$label, $n, round($n / $sexTotal * 100, 1).'%']);
            }
            fputcsv($out, []);

            fputcsv($out, ['Month', 'Online', 'Walk-in', 'Total']);
            foreach ($report['charts']['months']['labels'] as $i => $label) {
                $online = $report['charts']['months']['online'][$i] ?? 0;
                $walkin = $report['charts']['months']['walkin'][$i] ?? 0;
                fputcsv($out, [$label, $online, $walkin, $online + $walkin]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Blood type', 'Patients']);
            foreach ($report['charts']['blood']['labels'] as $i => $label) {
                fputcsv($out, [$label, $report['charts']['blood']['counts'][$i] ?? 0]);
            }
            fputcsv($out, ['Coverage', $report['charts']['blood']['known'].' of '.$report['charts']['blood']['total'].' patients recorded']);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ------------------------------------------------------------------ filters

    private function resolveFilters(Request $request, array $dentists): array
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $now = Carbon::now($tz);

        $period = (string) $request->query('period', 'last_12_months');
        if (! in_array($period, self::PERIODS, true)) {
            $period = 'last_12_months';
        }

        $type = (string) $request->query('type', 'all');
        if (! in_array($type, self::TYPES, true)) {
            $type = 'all';
        }

        $dentistId = null;
        $requestedDentist = $request->query('dentist');
        if ($requestedDentist !== null && $requestedDentist !== '' && $requestedDentist !== 'all') {
            $candidate = (int) $requestedDentist;
            foreach ($dentists as $dentist) {
                if ($dentist['id'] === $candidate) {
                    $dentistId = $candidate;
                    break;
                }
            }
        }

        $rangeStart = null;
        $rangeEnd = $now->copy();
        $prevStart = null;
        $prevEnd = null;
        $customFrom = null;
        $customTo = null;

        switch ($period) {
            case 'this_month':
                $rangeStart = $now->copy()->startOfMonth();
                $prevEnd = $rangeStart->copy()->subSecond();
                $prevStart = $prevEnd->copy()->startOfMonth();
                break;

            case 'last_3_months':
                $rangeStart = $now->copy()->subMonths(2)->startOfMonth();
                $prevEnd = $rangeStart->copy()->subSecond();
                $prevStart = $prevEnd->copy()->subMonths(2)->startOfMonth();
                break;

            case 'last_12_months':
                $rangeStart = $now->copy()->subMonths(11)->startOfMonth();
                $prevEnd = $rangeStart->copy()->subSecond();
                $prevStart = $prevEnd->copy()->subMonths(11)->startOfMonth();
                break;

            case 'all_time':
                $rangeStart = null;
                $rangeEnd = $now->copy();
                $prevStart = null;
                $prevEnd = null;
                break;

            case 'custom':
            default:
                $from = $this->parseDate($request->query('from'), $tz);
                $to = $this->parseDate($request->query('to'), $tz);

                if (! $from && ! $to) {
                    $from = $now->copy()->subMonths(11)->startOfMonth();
                    $to = $now->copy();
                } elseif (! $from) {
                    $from = $to->copy()->subMonths(11)->startOfMonth();
                } elseif (! $to) {
                    $to = $now->copy();
                }

                if ($from->gt($to)) {
                    [$from, $to] = [$to, $from];
                }

                $rangeStart = $from->copy()->startOfDay();
                $rangeEnd = $to->copy()->endOfDay();
                $customFrom = $from->toDateString();
                $customTo = $to->toDateString();

                $prevEnd = $rangeStart->copy()->subSecond();
                $prevStart = $prevEnd->copy()->subSeconds($rangeStart->diffInSeconds($rangeEnd));
                break;
        }

        $periodLabel = match ($period) {
            'this_month' => 'This month ('.$now->format('M Y').')',
            'last_3_months' => 'Last 3 months ('.$rangeStart->format('M Y').' – '.$now->format('M Y').')',
            'last_12_months' => 'Last 12 months ('.$rangeStart->format('M Y').' – '.$now->format('M Y').')',
            'all_time' => 'All time',
            default => $rangeStart->format('M j, Y').' – '.$rangeEnd->format('M j, Y'),
        };

        $dentistLabel = 'All dentists';
        foreach ($dentists as $dentist) {
            if ($dentist['id'] === $dentistId) {
                $dentistLabel = $dentist['name'];
                break;
            }
        }

        return [
            'period' => $period,
            'period_label' => $periodLabel,
            'type' => $type,
            'type_label' => match ($type) {
                'online' => 'Online',
                'walkin' => 'Walk-in',
                default => 'All patients',
            },
            'dentist_id' => $dentistId,
            'dentist_label' => $dentistLabel,
            'range_start' => $rangeStart,
            'range_end' => $rangeEnd,
            'prev_start' => $prevStart,
            'prev_end' => $prevEnd,
            'custom_from' => $customFrom,
            'custom_to' => $customTo,
        ];
    }

    private function parseDate($value, string $tz): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));
        if (! checkdate($month, $day, $year) || $year < 1900 || $year > 2200) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value, $tz)->startOfDay();
    }

    // ------------------------------------------------------------------- report

    private function buildReport(array $filters): array
    {
        $cohort = $this->cohort($filters, $filters['range_end']);
        $rows = (clone $cohort)
            ->select('pat_patients.patient_id', 'pat_patients.user_id', 'pat_patients.birth_date', 'pat_patients.sex')
            ->get();

        $total = $rows->count();
        $onlineCount = $rows->filter(fn ($r) => $r->user_id !== null)->count();
        $walkinCount = $total - $onlineCount;

        // Previous cohort "as of" the previous period's end, used for deltas.
        // The dentist filter uses the previous window too, so the comparison is like-for-like.
        $prevRows = collect();
        if ($filters['prev_end']) {
            $prevRows = (clone $this->cohort($filters, $filters['prev_end'], $filters['prev_start'], $filters['prev_end']))
                ->select('pat_patients.patient_id', 'pat_patients.user_id', 'pat_patients.birth_date', 'pat_patients.sex')
                ->get();
        }
        $prevTotal = $filters['prev_end'] ? $prevRows->count() : null;
        $prevOnline = $filters['prev_end'] ? $prevRows->filter(fn ($r) => $r->user_id !== null)->count() : null;
        $prevWalkin = $prevTotal !== null ? $prevTotal - $prevOnline : null;

        $newTotal = $filters['range_start']
            ? $this->newQuery($filters)->count()
            : $total;

        $prevNew = $filters['prev_start']
            ? $this->newQuery($filters, $filters['prev_start'], $filters['prev_end'])->count()
            : null;

        $activeTotal = $this->activeQuery($filters, $filters['range_start'], $filters['range_end'])->count();
        $prevActive = $filters['prev_start']
            ? $this->activeQuery($filters, $filters['prev_start'], $filters['prev_end'])->count()
            : null;

        // Ages (age at the end of the selected period, excluding null birth dates).
        $ages = [];
        foreach ($rows as $row) {
            if (! $row->birth_date) {
                continue;
            }
            $ages[] = $this->ageAt($row->birth_date, $filters['range_end']);
        }
        $ageN = count($ages);
        $avgAge = $ageN ? array_sum($ages) / $ageN : null;
        $medianAge = $ageN ? $this->median($ages) : null;

        $prevAges = [];
        foreach ($prevRows as $row) {
            if (! $row->birth_date) {
                continue;
            }
            $prevAges[] = $this->ageAt($row->birth_date, $filters['prev_end']);
        }
        $prevAvgAge = count($prevAges) ? array_sum($prevAges) / count($prevAges) : null;
        $prevMedianAge = count($prevAges) ? $this->median($prevAges) : null;

        // Age groups, split by patient type.
        $ageOnline = array_fill(0, count(self::AGE_BRACKETS), 0);
        $ageWalkin = array_fill(0, count(self::AGE_BRACKETS), 0);
        foreach ($rows as $row) {
            if (! $row->birth_date) {
                continue;
            }
            $age = $this->ageAt($row->birth_date, $filters['range_end']);
            $index = 0;
            foreach (self::AGE_BRACKETS as $i => $bracket) {
                if ($age >= $bracket['min'] && $age <= $bracket['max']) {
                    $index = $i;
                    break;
                }
            }
            if ($row->user_id !== null) {
                $ageOnline[$index]++;
            } else {
                $ageWalkin[$index]++;
            }
        }

        // Sex.
        $sexCounts = ['male' => 0, 'female' => 0, 'other' => 0, 'not_specified' => 0];
        foreach ($rows as $row) {
            $sex = $row->sex ?: 'not_specified';
            if (! array_key_exists($sex, $sexCounts)) {
                $sex = 'not_specified';
            }
            $sexCounts[$sex]++;
        }

        // Blood type (unknown covers "unknown" and patients with no health row).
        $bloodCounts = array_fill_keys(self::BLOOD_TYPES, 0);
        $bloodCounts['Unknown'] = 0;
        $bloodRows = (clone $cohort)
            ->leftJoin('pat_health_profiles as hp', 'hp.patient_id', '=', 'pat_patients.patient_id')
            ->select('hp.blood_type', DB::raw('COUNT(DISTINCT pat_patients.patient_id) as aggregate'))
            ->groupBy('hp.blood_type')
            ->get();
        foreach ($bloodRows as $bloodRow) {
            $key = in_array($bloodRow->blood_type, self::BLOOD_TYPES, true) ? $bloodRow->blood_type : 'Unknown';
            $bloodCounts[$key] += (int) $bloodRow->aggregate;
        }
        $knownBlood = array_sum(array_intersect_key($bloodCounts, array_flip(self::BLOOD_TYPES)));

        // New patients by month.
        $monthly = $this->monthlySeries($filters, $total);

        $report = [
            'filters' => $filters,
            'generated_at' => Carbon::now(config('app.timezone', 'Asia/Manila'))->format('M j, Y g:i A'),
            'has_cohort' => $total > 0,
            'kpis' => [
                $this->kpi('Total patients', $total === 0 ? null : $total, 'Patients matching the filters (non-deleted), existing at the end of the selected period.', $prevTotal === null ? null : $total - $prevTotal),
                $this->kpi('New patients', $total === 0 ? null : $newTotal, 'Patients whose record was created inside the selected period.', $prevNew === null ? null : $newTotal - $prevNew),
                $this->kpi('Online', $total === 0 ? null : $onlineCount, 'Patients with a linked online account (user_id is set).', $prevOnline === null ? null : $onlineCount - $prevOnline),
                $this->kpi('Walk-in', $total === 0 ? null : $walkinCount, 'Patients without an online account (user_id is NULL).', $prevWalkin === null ? null : $walkinCount - $prevWalkin),
                $this->kpi('Active patients', $total === 0 ? null : $activeTotal, 'Patients with at least one recorded visit in the selected period.', $prevActive === null ? null : $activeTotal - $prevActive),
                $this->kpi('Average age', $avgAge === null ? null : round($avgAge, 1), 'Mean age at the end of the period, from birth date.', $prevAvgAge === null ? null : round($avgAge - $prevAvgAge, 1), 1, 'N = '.$ageN.' patients with a recorded birth date.'),
                $this->kpi('Median age', $medianAge === null ? null : round($medianAge, 1), 'Middle age at the end of the period, from birth date.', $prevMedianAge === null ? null : round($medianAge - $prevMedianAge, 1), 1, 'N = '.$ageN.' patients with a recorded birth date.'),
            ],
            'charts' => [
                'age' => [
                    'labels' => array_column(self::AGE_BRACKETS, 'label'),
                    'online' => $ageOnline,
                    'walkin' => $ageWalkin,
                    'total' => $total,
                ],
                'sex' => [
                    'labels' => ['Male', 'Female', 'Other', 'Not specified'],
                    'counts' => [$sexCounts['male'], $sexCounts['female'], $sexCounts['other'], $sexCounts['not_specified']],
                    'total' => $total,
                ],
                'months' => $monthly,
                'blood' => [
                    'labels' => array_merge(self::BLOOD_TYPES, ['Unknown']),
                    'counts' => array_values($bloodCounts),
                    'known' => $knownBlood,
                    'unknown' => $total - $knownBlood,
                    'total' => $total,
                ],
            ],
        ];

        foreach ($report['kpis'] as &$kpi) {
            $kpi['display'] = $this->displayValue($kpi['value'], $kpi['decimals']);
        }
        unset($kpi);

        return $report;
    }

    private function kpi(string $label, $value, string $definition, $delta, int $decimals = 0, ?string $note = null): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'display' => $this->displayValue($value, $decimals),
            'definition' => $definition,
            'note' => $note,
            'delta' => $value === null ? null : $delta,
            'decimals' => $decimals,
        ];
    }

    private function displayValue($value, int $decimals = 0): string
    {
        if ($value === null) {
            return '—';
        }

        return $decimals > 0 ? number_format((float) $value, $decimals) : number_format((float) $value);
    }

    private function monthlySeries(array $filters, int $cohortTotal): array
    {
        $start = $filters['range_start'];
        $end = $filters['range_end'];

        if ($filters['period'] === 'all_time') {
            $earliest = (clone $this->patientBase($filters['type']))
                ->tap(fn ($q) => $this->applyDentist($q, $filters['dentist_id'], $filters['range_start'], $filters['range_end']))
                ->min('pat_patients.created_at');

            $start = $earliest
                ? Carbon::parse($earliest, config('app.timezone', 'Asia/Manila'))->startOfMonth()
                : $end->copy()->subMonths(11)->startOfMonth();
        }

        if (! $start) {
            $start = $end->copy()->startOfMonth();
        }

        $labels = [];
        $keys = [];
        $cursor = $start->copy()->startOfMonth();
        $last = $end->copy()->startOfMonth();
        $guard = 0;
        while ($cursor->lte($last) && $guard < 600) {
            $labels[] = $cursor->format('M Y');
            $keys[] = $cursor->format('Y-m');
            $cursor->addMonth();
            $guard++;
        }

        $counts = [];
        if ($cohortTotal > 0) {
            $monthlyRows = (clone $this->patientBase($filters['type']))
                ->tap(fn ($q) => $this->applyDentist($q, $filters['dentist_id'], $filters['range_start'], $filters['range_end']))
                ->whereBetween('pat_patients.created_at', [$start, $end])
                ->select('pat_patients.created_at', 'pat_patients.user_id')
                ->get();

            foreach ($monthlyRows as $row) {
                $key = Carbon::parse($row->created_at, config('app.timezone', 'Asia/Manila'))->format('Y-m');
                if (! isset($counts[$key])) {
                    $counts[$key] = ['online' => 0, 'walkin' => 0];
                }
                if ($row->user_id !== null) {
                    $counts[$key]['online']++;
                } else {
                    $counts[$key]['walkin']++;
                }
            }
        }

        $online = [];
        $walkin = [];
        foreach ($keys as $key) {
            $online[] = $counts[$key]['online'] ?? 0;
            $walkin[] = $counts[$key]['walkin'] ?? 0;
        }

        return [
            'labels' => $labels,
            'online' => $online,
            'walkin' => $walkin,
            'total' => array_sum($online) + array_sum($walkin),
        ];
    }

    private function emptyReport(array $filters): array
    {
        $monthly = $this->monthlySeries($filters, 0);
        $empty = array_fill(0, 5, 0);

        return [
            'filters' => $filters,
            'generated_at' => Carbon::now(config('app.timezone', 'Asia/Manila'))->format('M j, Y g:i A'),
            'has_cohort' => false,
            'kpis' => [
                $this->kpi('Total patients', null, 'Patients matching the filters.', null),
                $this->kpi('New patients', null, 'Patients created in the selected period.', null),
                $this->kpi('Online', null, 'Patients with a linked online account.', null),
                $this->kpi('Walk-in', null, 'Patients without an online account.', null),
                $this->kpi('Active patients', null, 'Patients with a recorded visit in the selected period.', null),
                $this->kpi('Average age', null, 'Mean age from birth date.', null, 1),
                $this->kpi('Median age', null, 'Middle age from birth date.', null, 1),
            ],
            'charts' => [
                'age' => ['labels' => array_column(self::AGE_BRACKETS, 'label'), 'online' => $empty, 'walkin' => $empty, 'total' => 0],
                'sex' => ['labels' => ['Male', 'Female', 'Other', 'Not specified'], 'counts' => [0, 0, 0, 0], 'total' => 0],
                'months' => $monthly,
                'blood' => ['labels' => array_merge(self::BLOOD_TYPES, ['Unknown']), 'counts' => array_fill(0, 9, 0), 'known' => 0, 'unknown' => 0, 'total' => 0],
            ],
        ];
    }

    // ------------------------------------------------------------------ queries

    private function patientBase(string $type)
    {
        $query = DB::table('pat_patients')->whereNull('pat_patients.deleted_at');

        if ($type === 'online') {
            $query->whereNotNull('pat_patients.user_id');
        } elseif ($type === 'walkin') {
            $query->whereNull('pat_patients.user_id');
        }

        return $query;
    }

    private function applyDentist($query, ?int $dentistId, ?Carbon $start, ?Carbon $end)
    {
        if (! $dentistId) {
            return $query;
        }

        $startDay = $start ? $start->copy()->startOfDay() : null;
        $endDay = $end ? $end->copy()->endOfDay() : null;

        return $query->where(function ($outer) use ($dentistId, $startDay, $endDay) {
            $outer->whereExists(function ($sub) use ($dentistId, $startDay, $endDay) {
                $sub->selectRaw('1')
                    ->from('apt_appointments')
                    ->whereColumn('apt_appointments.patient_id', 'pat_patients.patient_id')
                    ->where('apt_appointments.assigned_dentist_id', $dentistId)
                    ->whereIn('apt_appointments.status', ['pending', 'confirmed', 'completed'])
                    ->when($startDay && $endDay, fn ($q) => $q->whereBetween('apt_appointments.start_at', [$startDay, $endDay]));
            })->orWhereExists(function ($sub) use ($dentistId, $startDay, $endDay) {
                $sub->selectRaw('1')
                    ->from('pat_visit_records')
                    ->whereColumn('pat_visit_records.patient_id', 'pat_patients.patient_id')
                    ->where('pat_visit_records.dentist_id', $dentistId)
                    ->when($startDay && $endDay, fn ($q) => $q->whereBetween('pat_visit_records.visit_date', [$startDay->toDateString(), $endDay->toDateString()]));
            });
        });
    }

    private function cohort(array $filters, ?Carbon $asOf, ?Carbon $dentistStart = null, ?Carbon $dentistEnd = null)
    {
        $query = $this->patientBase($filters['type']);
        $this->applyDentist(
            $query,
            $filters['dentist_id'],
            $dentistStart ?? $filters['range_start'],
            $dentistEnd ?? $filters['range_end']
        );

        if ($asOf) {
            $query->where('pat_patients.created_at', '<=', $asOf);
        }

        return $query;
    }

    private function newQuery(array $filters, ?Carbon $start = null, ?Carbon $end = null)
    {
        $start = $start ?: $filters['range_start'];
        $end = $end ?: $filters['range_end'];

        $query = $this->patientBase($filters['type']);
        $this->applyDentist($query, $filters['dentist_id'], $start, $end);
        $query->whereBetween('pat_patients.created_at', [$start, $end]);

        return $query;
    }

    private function activeQuery(array $filters, ?Carbon $start, ?Carbon $end)
    {
        $query = $this->patientBase($filters['type']);
        $this->applyDentist($query, $filters['dentist_id'], $start, $end);

        $query->whereExists(function ($sub) use ($start, $end) {
            $sub->selectRaw('1')
                ->from('pat_visit_records')
                ->whereColumn('pat_visit_records.patient_id', 'pat_patients.patient_id')
                ->when($start && $end, fn ($q) => $q->whereBetween('pat_visit_records.visit_date', [$start->toDateString(), $end->toDateString()]));
        });

        return $query;
    }

    private function ageAt($birthDate, Carbon $asOf): int
    {
        return (int) Carbon::parse($birthDate)->diffInYears($asOf);
    }

    private function median(array $values): float
    {
        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 ? (float) $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    private function dentistOptions(): array
    {
        return Dentist::query()
            ->with('user')
            ->get()
            ->map(fn ($dentist) => [
                'id' => (int) $dentist->dentist_id,
                'name' => $dentist->user
                    ? 'Dr. '.trim($dentist->user->first_name.' '.$dentist->user->last_name)
                    : 'Dentist #'.$dentist->dentist_id,
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }
}
