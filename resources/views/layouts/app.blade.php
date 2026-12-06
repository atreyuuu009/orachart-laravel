
@extends('layouts.base')
@php
  $u = auth()->user();
  $role = $u->roleName();
  $patientNotificationTabs = $u->role_id === 4
    ? app(\App\Services\PatientNotifications::class)->forPatient($u)['unread_by_tab']
    : [];

  // Sidebar menu config. Node types:
  //   ['route','label','pattern','icon']                          plain link
  //   ['label' => 'Manage']                                       section label
  //   ['group','icon','items' => [['route','label','pattern'],...]]  accordion group
  //   ['cta_route','cta_label']                                   highlighted action button
  $link = fn (string $route, string $label, string $pattern, string $icon) => [
    'route' => $route,
    'label' => $label,
    'pattern' => $pattern,
    'icon' => $icon
  ];

  $group = fn (string $label, string $icon, array $items) => [
    'group' => $label,
    'icon' => $icon,
    'items' => $items
  ];

  $nav = match ($role) {
    'patient' => [
      $link('dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2'),
      $link('booking.create', 'Book appointment', 'booking.*', 'bi-calendar-plus'),
      $link('appointments.mine', 'My appointments', 'appointments.mine', 'bi-calendar-check'),
      $link('installments.mine', 'My installments', 'installments.*', 'bi-credit-card'),
      $link('patients.own', 'My patient record', 'patients.own', 'bi-file-earmark-medical'),
    ],

    'clinic_staff' => [
      ['cta_route' => 'booking.staff', 'cta_label' => '+ New appointment'],
      $link('dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2'),
      $link('patients.index', 'Patients', 'patients.*', 'bi-people'),
      $link('appointments.index', 'Appointments', 'appointments.index', 'bi-calendar-check'),

      $group('Billing', 'bi-cash-coin', [
        ['route' => 'billing.index', 'label' => 'Bills', 'pattern' => 'billing.*'],
        ['route' => 'payments.index', 'label' => 'Payments', 'pattern' => 'payments.*'],
        ['route' => 'installments.index', 'label' => 'Installments', 'pattern' => 'installments.*'],
      ]),
    ],

    'dentist' => [
      $link('dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2'),
      $link('appointments.index', 'My appointments', 'appointments.index', 'bi-calendar-check'),
      $link('appointments.all', 'View appointments', 'appointments.all', 'bi-calendar2-range'),
      $link('patients.index', 'Patients', 'patients.*', 'bi-people'),
      $link('odontogram', 'Odontogram', 'odontogram*', 'bi-clipboard2-pulse'),
    ],

    'admin' => [
      $link('dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2'),
      $link('appointments.index', 'View Appointments', 'appointments.index', 'bi-calendar-check'),
      $link('patients.index', 'Patients', 'patients.*', 'bi-people'),

      ['label' => 'Manage'],

      $group('Appointments', 'bi-calendar-plus', [
        ['route' => 'booking.staff', 'label' => 'Create Appointment', 'pattern' => 'booking.staff*'],
      ]),

      $group('Clinical', 'bi-clipboard2-pulse', [
        ['route' => 'odontogram', 'label' => 'Digital Odontogram', 'pattern' => 'odontogram*'],
        ['route' => 'admin.services', 'label' => 'Procedures', 'pattern' => 'admin.services*'],
      ]),

      $group('Billing', 'bi-cash-coin', [
        ['route' => 'billing.index', 'label' => 'Bills', 'pattern' => 'billing.*'],
        ['route' => 'installments.index', 'label' => 'Installments', 'pattern' => 'installments.*'],
      ]),

      $group('Reports', 'bi-graph-up-arrow', [
        ['route' => 'admin.revenue', 'label' => 'Revenue', 'pattern' => 'admin.revenue*'],
        ['route' => 'admin.demographics', 'label' => 'Patient Demographics', 'pattern' => 'admin.demographics*'],
      ]),

      $group('Settings', 'bi-gear', [
        ['route' => 'admin.settings', 'label' => 'Clinic Settings', 'pattern' => 'admin.settings*'],
        ['route' => 'admin.users', 'label' => 'User Management', 'pattern' => 'admin.users*'],
        ['route' => 'schedule', 'label' => 'Dentist Schedules', 'pattern' => 'schedule*'],
        ['route' => 'admin.logs', 'label' => 'Audit & E-mail Logs', 'pattern' => 'admin.logs*'],
      ]),
    ],

    default => [
      $link('dashboard', 'Dashboard', 'dashboard', 'bi-speedometer2')
    ],
  };
@endphp

@section('body')
<nav class="app-sidebar offcanvas-lg offcanvas-start d-flex flex-column p-3" tabindex="-1" id="sidebar">
  <div class="d-flex align-items-center gap-2 mb-3 px-1 sidebar-brand-row">
    <span class="sidebar-brand-box">
      <img class="brand-logo" src="{{ asset('images/logo-removebg-preview.png') }}" alt="Logo" width="83" height="84">
    </span>
    <div class="lh-sm">
      <a class="brand-title text-decoration-none" href="{{ route('landing') }}">Guda &amp; Soriano</a>
      <div class="brand-sub">Dental clinic system</div>
    </div>
  </div>

  <ul class="sidebar-menu nav flex-column mb-auto">
    @foreach ($nav as $node)
      @if (isset($node['cta_route']))
        <li class="nav-item">
          <a class="nav-link sidebar-cta {{ request()->routeIs($node['cta_route'].'*') ? 'active' : '' }}" href="{{ route($node['cta_route']) }}">
            <i class="bi bi-plus-lg"></i>
            <span>{{ $node['cta_label'] }}</span>
          </a>
        </li>

      @elseif (isset($node['label']) && ! isset($node['route'], $node['icon']))
        <li class="sidebar-section-label">{{ $node['label'] }}</li>

      @elseif (isset($node['group']))
        @php
          $groupOpen = collect($node['items'])->contains(fn ($item) => request()->routeIs($item['pattern']));
          $groupId = 'sidebar-group-'.$loop->index;
        @endphp

        <li class="nav-item sidebar-group">
          <button type="button" class="nav-link sidebar-group-toggle w-100" aria-expanded="{{ $groupOpen ? 'true' : 'false' }}" aria-controls="{{ $groupId }}">
            <i class="bi {{ $node['icon'] }}"></i>
            <span>{{ $node['group'] }}</span>
            <i class="bi bi-chevron-down sidebar-chevron" aria-hidden="true"></i>
          </button>

          <ul class="sidebar-subnav" id="{{ $groupId }}" @if (! $groupOpen) hidden @endif>
            @foreach ($node['items'] as $item)
              <li>
                <a class="sidebar-subnav-link {{ request()->routeIs($item['pattern']) ? 'active' : '' }}" href="{{ route($item['route']) }}">{{ $item['label'] }}</a>
              </li>
            @endforeach
          </ul>
        </li>

      @else
        @php
          $notificationTab = match ($node['route']) {
            'appointments.mine' => 'appointments',
            'installments.mine' => 'installments',
            'patients.own' => 'patient_record',
            default => null,
          };

          $tabUnread = $notificationTab ? ($patientNotificationTabs[$notificationTab] ?? 0) : 0;
        @endphp

        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs($node['pattern']) ? 'active' : '' }}" href="{{ route($node['route']) }}">
            <i class="bi {{ $node['icon'] }}"></i>
            <span>{{ $node['label'] }}</span>

            @if ($u->role_id === 4 && $notificationTab)
              <span class="nav-notification-count {{ $tabUnread < 1 ? 'd-none' : '' }}" data-notification-tab="{{ $notificationTab }}" aria-label="{{ $tabUnread }} unread notifications">{{ $tabUnread > 9 ? '9+' : $tabUnread }}</span>
            @endif
          </a>
        </li>
      @endif
    @endforeach
  </ul>

  <div class="sidebar-profile">
    <div class="avatar">{{ strtoupper(mb_substr($u->first_name, 0, 1)) }}</div>
    <div class="sidebar-profile-meta">
      <div class="sidebar-profile-name">{{ $u->full_name }}</div>
      <div class="sidebar-profile-role">{{ $u->role_label }}</div>
    </div>

    <div class="dropdown">
      <button type="button" class="sidebar-profile-menu" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
        <i class="bi bi-three-dots-vertical"></i>
      </button>

      <ul class="dropdown-menu dropdown-menu-end sidebar-dropdown">
        @if ($u->hasRole('patient'))
          <li><a class="dropdown-item" href="{{ route('patients.own.edit') }}"><i class="bi bi-gear me-2"></i>Account settings</a></li>
          <li><hr class="dropdown-divider"></li>
        @endif

        <li>
          <form method="POST" action="{{ route('logout') }}">@csrf
            <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Log out</button>
          </form>
        </li>
      </ul>
    </div>
  </div>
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
