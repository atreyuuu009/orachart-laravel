<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Specialty;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ServiceAdminController extends Controller
{
    private const UNITS = ['flat', 'per_arch', 'per_tooth', 'per_surface', 'per_canal', 'per_quadrant', 'per_session', 'per_post', 'per_clasp', 'package'];

    public function index(Request $request)
    {
        $query = Service::with(['category', 'requiredSpecialty', 'packageTerm']);
        if (! $request->boolean('archived')) $query->where('is_active', 1);
        if ($request->filled('category')) $query->where('category_id', $request->input('category'));
        if ($request->filled('search')) $query->where('service_name', 'like', addcslashes($request->input('search'), '%_\\').'%');

        $results = [
            'services' => $query->orderBy('service_name')->paginate(25)->withQueryString(),
            'upcomingCounts' => DB::table('apt_appointments')->select('service_id')->selectRaw('COUNT(*) AS upcoming_count')
                ->where('start_at', '>=', now())->whereIn('status', ['pending', 'confirmed'])
                ->groupBy('service_id')->pluck('upcoming_count', 'service_id'),
        ];
        if ($request->ajax()) return view('admin.services._results', $results);

        return view('admin.services.index', $results + ['categories' => ServiceCategory::orderBy('category_name')->get()]);
    }

    public function create()
    {
        return view('admin.services.form', ['service' => new Service(['pricing_unit' => 'flat', 'duration_minutes' => 30, 'is_bookable' => 1]), 'categories' => ServiceCategory::orderBy('category_name')->get(), 'specialties' => Specialty::orderBy('specialty_name')->get(), 'units' => self::UNITS, 'slotInterval' => Settings::int('slot_interval_minutes') ?: 30]);
    }

    public function edit(Service $service)
    {
        $service->load('packageTerm');
        return view('admin.services.form', ['service' => $service, 'categories' => ServiceCategory::orderBy('category_name')->get(), 'specialties' => Specialty::orderBy('specialty_name')->get(), 'units' => self::UNITS, 'slotInterval' => Settings::int('slot_interval_minutes') ?: 30]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $package = $this->packageData($request, $data['pricing_unit']);
        $service = DB::transaction(function () use ($data, $package) {
            $service = Service::create($data + ['is_active' => 1]);
            if ($package !== null) $service->packageTerm()->create($package);
            Audit::log('create', 'svc_services', $service->service_id, 'Procedure created', null, $this->auditValues($service, $package));
            return $service;
        });
        LandingController::clearCache();

        return redirect()->route('admin.services')->with('status', 'Procedure added.');
    }

    public function update(Request $request, Service $service)
    {
        $data = $this->validated($request, $service);
        $package = $this->packageData($request, $data['pricing_unit']);
        DB::transaction(function () use ($service, $data, $package) {
            $old = $service->only(array_keys($data));
            $oldPackage = $service->packageTerm?->only(['downpayment_amount', 'monthly_adjustment_amount', 'terms_note', 'inclusions']);
            $service->update($data);
            if ($package !== null) $service->packageTerm()->updateOrCreate([], $package);

            $changed = [];
            foreach ($data as $key => $value) if ((string) ($old[$key] ?? '') !== (string) ($value ?? '')) $changed[$key] = $value;
            if ($package !== null && $oldPackage !== $package) $changed['package_terms'] = $package;
            if ($changed) Audit::log('update', 'svc_services', $service->service_id, 'Procedure updated', array_intersect_key($old, $changed) + (isset($changed['package_terms']) ? ['package_terms' => $oldPackage] : []), $changed);
        });
        LandingController::clearCache();

        return redirect()->route('admin.services')->with('status', 'Procedure updated.');
    }

    public function archive(Service $service)
    {
        if ($service->is_active) {
            $old = ['is_active' => (int) $service->is_active];
            $service->update(['is_active' => 0]);
            Audit::log('update', 'svc_services', $service->service_id, 'Procedure archived', $old, ['is_active' => 0]);
            LandingController::clearCache();
        }
        return redirect()->route('admin.services')->with('status', 'Procedure archived.');
    }

    public function restore(Service $service)
    {
        if (! $service->is_active) {
            $service->update(['is_active' => 1]);
            Audit::log('update', 'svc_services', $service->service_id, 'Procedure restored', ['is_active' => 0], ['is_active' => 1]);
            LandingController::clearCache();
        }
        return redirect()->route('admin.services', ['archived' => 1])->with('status', 'Procedure restored.');
    }

    private function validated(Request $request, ?Service $service = null): array
    {
        $interval = max(1, Settings::int('slot_interval_minutes') ?: 30);
        $rules = [
            'service_name' => ['required', 'string', 'max:150', Rule::unique('svc_services', 'service_name')->ignore($service?->service_id, 'service_id')],
            'category_id' => ['required', 'exists:svc_categories,category_id'],
            'description' => ['nullable', 'string'],
            'pricing_unit' => ['required', Rule::in(self::UNITS)],
            'price_min_amount' => ['required', 'numeric', 'min:0'],
            'price_max_amount' => ['nullable', 'numeric', 'gte:price_min_amount'],
            'original_price_amount' => ['nullable', 'numeric', 'min:0'],
            'additional_unit_price_amount' => ['nullable', 'numeric', 'min:0'],
            'duration_minutes' => ['required', 'integer', 'min:0', 'max:480'],
            'required_specialty_id' => ['nullable', 'exists:usr_specialties,specialty_id'],
            'is_multi_visit' => ['nullable', 'boolean'], 'is_bookable' => ['nullable', 'boolean'], 'is_addon' => ['nullable', 'boolean'],
            'downpayment_amount' => ['required_if:pricing_unit,package', 'nullable', 'numeric', 'min:0'],
            'monthly_adjustment_amount' => ['required_if:pricing_unit,package', 'nullable', 'numeric', 'min:0'],
            'terms_note' => ['nullable', 'string', 'max:500'], 'inclusions' => ['nullable', 'string'],
        ];
        $data = $request->validate($rules, [
            'service_name.unique' => 'A procedure with this name already exists.',
            'price_max_amount.gte' => 'The maximum price must be at least the minimum price.',
            'duration_minutes.multiple' => "For a bookable procedure, duration must be a multiple of the {$interval}-minute slot interval.",
        ]);

        $isBookable = (bool) ($data['is_bookable'] ?? false);
        $isAddon = (bool) ($data['is_addon'] ?? false);
        $duration = (int) $data['duration_minutes'];
        if ($isBookable && ! $isAddon && ($duration < 5 || $duration > 480 || $duration % $interval !== 0)) {
            return throw \Illuminate\Validation\ValidationException::withMessages(['duration_minutes' => "Bookable procedures must be 5–480 minutes and a multiple of the {$interval}-minute slot interval."]);
        }
        if ((! $isBookable || $isAddon) && $duration !== 0 && ($duration < 5 || $duration > 480)) {
            return throw \Illuminate\Validation\ValidationException::withMessages(['duration_minutes' => 'Non-bookable procedures and add-ons may use 0 minutes; otherwise enter a duration from 5 to 480.']);
        }

        $data['is_multi_visit'] = (int) ($data['is_multi_visit'] ?? 0);
        $data['is_bookable'] = (int) ($isAddon ? false : $isBookable);
        $data['is_addon'] = (int) $isAddon;
        if ($isAddon) $data['duration_minutes'] = 0;
        $data['required_specialty_id'] = $data['required_specialty_id'] ?: null;
        return Arr::only($data, ['service_name','category_id','description','pricing_unit','price_min_amount','price_max_amount','original_price_amount','additional_unit_price_amount','duration_minutes','required_specialty_id','is_multi_visit','is_bookable','is_addon']);
    }

    private function packageData(Request $request, string $unit): ?array
    {
        if ($unit !== 'package') return null;
        $inclusions = preg_split('/\r\n|\r|\n/', (string) $request->input('inclusions'));
        return [
            'downpayment_amount' => $request->input('downpayment_amount'),
            'monthly_adjustment_amount' => $request->input('monthly_adjustment_amount'),
            'terms_note' => $request->input('terms_note') ?: null,
            'inclusions' => array_values(array_filter(array_map('trim', $inclusions), fn ($v) => $v !== '')),
        ];
    }

    private function auditValues(Service $service, ?array $package): array
    {
        $values = $service->only(['service_name','category_id','description','pricing_unit','price_min_amount','price_max_amount','original_price_amount','additional_unit_price_amount','duration_minutes','required_specialty_id','is_multi_visit','is_bookable','is_addon','is_active']);
        if ($package !== null) $values['package_terms'] = $package;
        return $values;
    }
}
