@extends('layouts.base')
@php
  $u = auth()->user();
  $role = $u->roleName();
  $patientNotificationTabs = $u->role_id === 4
    ? app(\App\Services\PatientNotifications::class)->forPatient($u)['unread_by_tab']
    : [];
  $nav = match ($role) {
    'patient' => [
      ['dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2'],
      ['booking.create', 'Book Appointment', 'booking.*', 'bi-calendar-plus'],
      ['appointments.mine', 'My Appointments', 'appointments.mine', 'bi-calendar-check'],
      ['installments.mine', 'My Installments', 'installments.*', 'bi-credit-card'],
      ['patients.own', 'My Patient Record', 'patients.own', 'bi-file-earmark-medical'],
    ],
    'clinic_staff' => [
      ['dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2'],
      ['patients.index', 'Patients', 'patients.*', 'bi-people'],
      ['booking.staff', 'Create Appointment', 'booking.staff*', 'bi-calendar-plus'],
      ['appointments.index', 'Manage Appointments', 'appointments.index', 'bi-calendar-check'],
      ['patients.index', 'Patient', 'patients.*', 'bi-people'],
      ['payments.index', 'Payments', 'payments.*', 'bi-receipt'],
      ['billing.index', 'Billing', 'billing.*', 'bi-cash-coin'],
      ['installments.index', 'Installments', 'installments.*', 'bi-credit-card'],
    ],
    'dentist' => [
      ['dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2'],
      ['appointments.index', 'My Appointments', 'appointments.index', 'bi-calendar-check'],
      ['odontogram', 'Digital Odontogram', 'odontogram*', 'bi-clipboard2-pulse'],
      ['patients.index', 'Patients', 'patients.*', 'bi-people'],
      ['payments.index', 'Payments', 'payments.*', 'bi-receipt'],
      ['installments.index', 'Installments', 'installments.*', 'bi-credit-card'],
    ],
    'admin' => [
      ['dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2'],
      ['appointments.index', 'View Appointments', 'appointments.index', 'bi-calendar-check'],
      ['patients.index', 'Patients', 'patients.*', 'bi-people'],
      ['booking.staff', 'Create Appointment', 'booking.staff*', 'bi-calendar-plus'],
      ['odontogram', 'Digital Odontogram', 'odontogram*', 'bi-clipboard2-pulse'],
      ['schedule', 'Dentist Schedules', 'schedule*', 'bi-clock-history'],
      ['admin.settings', 'Clinic Settings', 'admin.settings*', 'bi-gear'],
      ['admin.users', 'User Management', 'admin.users*', 'bi-person-gear'],
      ['admin.logs', 'Audit & E-mail Logs', 'admin.logs', 'bi-journal-text'],
      ['admin.revenue', 'Revenue', 'admin.revenue*', 'bi-graph-up-arrow'],
      ['admin.demographics', 'Patient Demographics', 'admin.demographics*', 'bi-pie-chart'],
      ['billing.index', 'Billing', 'billing.*', 'bi-cash-coin'],
      ['installments.index', 'Installments', 'installments.*', 'bi-credit-card'],
    ],
    default => [['dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2']],
  };
@endphp
@section('body')
<nav class="app-sidebar offcanvas-lg offcanvas-start d-flex flex-column p-3" tabindex="-1" id="sidebar">
  <a class="sidebar-brand-link d-flex align-items-center gap-2 mb-3 px-1" href="{{ route('landing') }}" aria-label="Go to my account home page">
    <span class="sidebar-brand-box"><img class="brand-logo" src="{{ asset('images/logo-removebg-preview.png') }}" alt=""></span>
    <div class="lh-sm">
      <div class="brand-title">Guda &amp; Soriano</div>
      <div class="brand-sub">Dental Clinic System</div>
    </div>
  </a>
  <div class="user-chip d-flex align-items-center gap-2 mb-3">
    <div class="avatar">{{ strtoupper(mb_substr($u->first_name, 0, 1)) }}</div>
    <div class="lh-sm text-truncate">
      <div class="fw-semibold text-truncate">{{ $u->full_name }}</div>
      <div class="user-role-badge text-truncate">{{ $u->role_label }}</div>
    </div>
  </div>
  <ul class="nav nav-pills flex-column gap-1 mb-auto">
    @foreach ($nav as [$route, $label, $pattern, $icon])
      @php
        $notificationTab = match ($route) {
          'appointments.mine' => 'appointments',
          'installments.mine' => 'installments',
          'patients.own' => 'patient_record',
          default => null,
        };
        $tabUnread = $notificationTab ? ($patientNotificationTabs[$notificationTab] ?? 0) : 0;
      @endphp
      <li class="nav-item">
        <a class="nav-link {{ request()->routeIs($pattern) ? 'active' : '' }}" href="{{ route($route) }}">
          <i class="bi {{ $icon }}"></i>
          <span>{{ $label }}</span>
          @if ($u->role_id === 4 && $notificationTab)
            <span class="nav-notification-count {{ $tabUnread < 1 ? 'd-none' : '' }}" data-notification-tab="{{ $notificationTab }}" aria-label="{{ $tabUnread }} unread notifications">{{ $tabUnread > 9 ? '9+' : $tabUnread }}</span>
          @endif
        </a>
      </li>
    @endforeach
  </ul>
  <form method="POST" action="{{ route('logout') }}" class="mt-3">@csrf
    <button class="btn sidebar-logout-btn w-100">
      <i class="bi bi-box-arrow-right"></i>
      <span>Logout</span>
    </button>
  </form>
</nav>

<div class="app-main">
  <header class="topbar px-3 px-lg-4 py-3 d-flex align-items-center gap-3">
    <button class="btn btn-outline-primary d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="Menu">&#9776;</button>
    <button class="btn sidebar-toggle d-none d-lg-inline-flex" type="button" id="sidebarToggle" aria-controls="sidebar" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar">
      <i class="bi bi-list"></i>
    </button>
    <div>
      <h1 class="h4 mb-0">@yield('page_title')</h1>
      <small class="text-secondary">@yield('page_subtitle')</small>
    </div>
    <div class="ms-auto d-flex align-items-center gap-2">
      @yield('page_actions')
      @if ($u->role_id === 4)
        @include('partials.notification-bell')
      @endif
    </div>
  </header>
  <main class="p-3 p-lg-4">
    @include('partials.flash')
    @yield('content')
  </main>
</div>
@endsection
