@extends('layouts.base')
@section('body')
<div class="auth-wrap">
  <div class="card auth-card border-0 p-4 p-md-5">
    @if (request()->routeIs('login', 'register'))
      <div class="auth-brand-area">
        <a href="{{ route('landing') }}" class="auth-brand-lockup text-decoration-none" aria-label="Guda and Soriano Dental Clinic home">
          <span class="auth-brand-icon" aria-hidden="true"><i class="bi bi-tooth"></i></span>
          <span class="auth-brand-name">GUDA &amp; SORIANO</span>
          <span class="auth-brand-divider" aria-hidden="true"></span>
          <span class="auth-brand-department">DENTAL<br>CLINIC</span>
        </a>
        <p class="auth-brand-subtitle">Dental Clinic Management System</p>
      </div>
    @else
      <a href="{{ route('landing') }}" class="d-flex align-items-center gap-3 text-decoration-none mb-3">
        <img class="brand-logo" src="{{ asset('images/logo-removebg-preview.png') }}" alt="Guda & Soriano Dental Clinic" width="83" height="84">
        <div>
          <div class="fw-bold text-primary lh-sm">Guda &amp; Soriano Dental Clinic</div>
          <small class="text-secondary">Dental Clinic Management System</small>
        </div>
      </a>
    @endif
    @include('partials.flash')
    @yield('content')
  </div>
</div>
@endsection
