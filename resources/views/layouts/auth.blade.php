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
@elseif (request()->routeIs('register'))
<main class="register-screen">
  <aside class="login-visual" style="--login-photo: url('{{ asset('images/clinic-reception.jpg.jpg') }}')">
    <p class="login-visual-kicker">Dental care made simple — book, manage and track your visits online.</p>
    <div class="login-visual-copy">
      <h1>Compassion Behind<br>Every Smile.</h1>
      <p>Thoughtful care for every smile, from your first visit to your next checkup.</p>
    </div>
    <div class="login-visual-caption"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i><span>Guda &amp; Soriano Dental Clinic</span></div>
  </aside>
  <section class="register-card">
    <header class="register-panel-header">
      <a href="{{ route('landing') }}" class="register-brand" aria-label="Guda and Soriano Dental Clinic home">
        <span class="register-brand-icon"><img src="{{ asset('images/logo-removebg-preview.png') }}" alt="" width="24" height="24"></span>
        <span><strong>GUDA &amp; SORIANO</strong><small>Dental Clinic Management System</small></span>
      </a>
      <a class="register-login-link" href="{{ route('login') }}"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Log In</a>
    </header>
    <div class="register-panel-content">
      @include('partials.flash')
      @yield('content')
    </div>
    <footer class="register-panel-footer">
      <p>Already have an account? <a href="{{ route('login') }}">Log In</a></p>
      <div><span>© {{ date('Y') }} Guda &amp; Soriano Dental Clinic</span><a href="mailto:gudasorianodental@gmail.com">Contact Us</a></div>
    </footer>
  </section>
</main>
@else
<div class="auth-wrap">
  <div class="card auth-card border-0 p-4 p-md-5">
    <a href="{{ route('landing') }}" class="d-flex align-items-center gap-3 text-decoration-none mb-3">
      <img class="brand-logo" src="{{ asset('images/logo-removebg-preview.png') }}" alt="Guda & Soriano Dental Clinic" width="83" height="84">
      <div><div class="fw-bold text-primary lh-sm">Guda &amp; Soriano Dental Clinic</div><small class="text-secondary">Dental Clinic Management System</small></div>
    </a>
    @include('partials.flash')
    @yield('content')
  </div>
</div>
@endif
@endsection
