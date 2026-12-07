@extends('layouts.base')
@section('body')
@if (request()->routeIs('login'))
<main class="login-screen">
  <aside class="login-visual" style="--login-photo: url('{{ asset('images/clinic-reception.jpg.jpg') }}')">
    <p class="login-visual-kicker">Dental care made simple — book, manage and track your visits online.</p>
    <div class="login-visual-copy">
      <h1>Compassion Behind<br>Every Smile.</h1>
      <p>Thoughtful care for every smile, from your first visit to your next checkup.</p>
    </div>
    <div class="login-visual-caption"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i><span>Guda &amp; Soriano Dental Clinic</span></div>
  </aside>
  <section class="login-panel" aria-label="Sign in">
    <header class="login-panel-header">
      <a href="{{ route('landing') }}" class="login-brand" aria-label="Guda and Soriano Dental Clinic home">
        <img src="{{ asset('images/logo-removebg-preview.png') }}" alt="" width="34" height="34">
        <span><strong>GUDA &amp; SORIANO</strong><small>Dental Clinic Management System</small></span>
      </a>
      <a class="login-header-signup" href="{{ route('register') }}"><i class="bi bi-person-circle" aria-hidden="true"></i> Sign Up</a>
    </header>
    <div class="login-panel-content">
      @include('partials.flash')
      @yield('content')
    </div>
    <footer class="login-panel-footer"><span>© {{ date('Y') }} Guda &amp; Soriano Dental Clinic</span><a href="mailto:gudasorianodental@gmail.com">Contact Us</a></footer>
  </section>
</main>
@else
<div class="auth-wrap">
  <div class="card auth-card border-0 p-4 p-md-5">
    @if (request()->routeIs('login', 'register'))
      <div class="auth-brand-area">
        <a href="{{ route('landing') }}" class="auth-brand-lockup text-decoration-none" aria-label="Guda and Soriano Dental Clinic home">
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
@endif
@endsection
