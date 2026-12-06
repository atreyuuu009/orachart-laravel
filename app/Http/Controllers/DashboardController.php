<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\ServiceCategory;
use App\Models\InstallmentPayment;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user()->load('role');
        $base = fn () => Appointment::visibleTo($user);

        $stats = [
            'total' => $base()->count(),
            'pending' => $base()->where('status', 'pending')->count(),
            'confirmed' => $base()->where('status', 'confirmed')->count(),
            'completed' => $base()->where('status', 'completed')->count(),
            'cancelled' => $base()->where('status', 'cancelled')->count(),
        ];

        $with = ['patient', 'service', 'dentist.user', 'visitRecord'];
        $recent = $base()->with($with)->orderByDesc('appointment_id')->limit(6)->get();
        $upcoming = $base()->with($with)->open()->where('start_at', '>=', now())->orderBy('start_at')->limit(6)->get();
        $today = $user->hasRole('patient') ? collect()
            : $base()->with($with)->open()->whereDate('start_at', today())->orderBy('start_at')->get();

        $ongoingArrivals = collect();
        if ($user->hasRole('dentist') && $user->dentist) {
            $ongoingArrivals = Appointment::with(['patient', 'service', 'visitRecord'])
                ->where('assigned_dentist_id', $user->dentist->dentist_id)
                ->whereIn('status', Appointment::ACTIVE_VISIT)
                ->whereDate('start_at', today())
                ->whereHas('visitRecord')
                ->orderBy('start_at')
                ->get();
        }
        $needsReschedule = $user->hasRole('patient') ? 0 : $base()->open()->where('needs_reschedule', 1)->count();
        $patientCount = $user->hasRole('admin', 'clinic_staff') ? Patient::count() : null;

        $needsBillingCount = null;
        $needsBilling = collect();
        if ($user->hasRole('admin', 'clinic_staff')) {
            $needsBillingCount = Appointment::where('status', 'completed')->whereDoesntHave('payments')->count();
            $needsBilling = Appointment::with(['patient', 'service', 'dentist.user', 'visitRecord'])
                ->where('status', 'completed')
                ->whereDoesntHave('payments')
                ->orderByDesc('start_at')
                ->orderByDesc('appointment_id')
                ->limit(6)
                ->get();
        }

        $installmentDue = $user->hasRole('patient') && $user->patient
            ? InstallmentPayment::whereHas('plan', fn ($q) => $q->where('patient_id', $user->patient->patient_id)->where('status', 'active'))
                ->whereIn('status', ['unpaid', 'overdue'])->whereDate('due_date', '<=', today()->addDays(7))->oldest('due_date')->first()
            : null;

        $categories = $user->hasRole('patient')
            ? ServiceCategory::with(['services' => fn ($q) => $q->listed()->with('packageTerm')])->orderBy('category_id')->get()->filter(fn ($c) => $c->services->isNotEmpty())
            : collect();

        return view('dashboard', compact('user', 'stats', 'recent', 'upcoming', 'today', 'needsReschedule', 'patientCount', 'categories', 'installmentDue', 'ongoingArrivals', 'needsBillingCount', 'needsBilling'));
    }
}
