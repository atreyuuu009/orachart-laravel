<?php

namespace App\Http\Controllers;

use App\Models\ClinicHour;
use App\Models\Dentist;
use App\Models\ServiceCategory;
use App\Models\Service;
use Illuminate\Support\Facades\Cache;

class LandingController extends Controller
{
    public function index()
    {
        $catalog = Cache::store('file')->remember(self::CACHE_KEY, 600, function () {
            return [
                'categories' => ServiceCategory::with(['services' => fn ($q) => $q->listed()->with('packageTerm')->orderBy('service_id')])
                    ->orderBy('category_id')->get()->filter(fn ($c) => $c->services->isNotEmpty()),
                'dentists' => Dentist::with('user', 'specialties')->where('is_accepting_bookings', 1)
                    ->whereHas('user', fn ($q) => $q->where('is_active', 1))->get(),
                'serviceCount' => Service::bookable()->count(),
            ];
        });

        return view('landing', [
            'categories' => $catalog['categories'],
            'dentists' => $catalog['dentists'],
            'serviceCount' => $catalog['serviceCount'],
            'hours' => ClinicHour::orderBy('day_of_week')->get(),
        ]);
    }

    public const CACHE_KEY = 'landing.catalog';

    public static function clearCache(): void
    {
        Cache::store('file')->forget(self::CACHE_KEY);
    }
}
