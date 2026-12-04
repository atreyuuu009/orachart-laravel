@extends('layouts.base')
@section('title', 'Guda & Soriano Dental Clinic')
@php
  $dayNames = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
  $open = $hours->where('is_closed', false);
  $dailyHours = $open->count() === 7 && $open->every(fn ($h) => $h->open_time === $open->first()->open_time && $h->close_time === $open->first()->close_time);
  $hoursText = $open->isEmpty() ? 'By appointment' : ($dailyHours ? 'Daily '.\Carbon\Carbon::parse($open->first()->open_time)->format('g:i A').'–'.\Carbon\Carbon::parse($open->first()->close_time)->format('g:i A') : $dayNames[$open->first()->day_of_week].'–'.$dayNames[$open->last()->day_of_week]);
@endphp
@section('body')
<nav class="landing-nav navbar navbar-expand-lg sticky-top">
  <div class="landing-nav-frame">
    <div class="landing-nav-inner">
      <div class="container-fluid px-3 px-xl-5">
        <a class="navbar-brand d-flex align-items-center" href="{{ route('landing') }}">
          <span class="brand-name">Guda &amp; Soriano</span>
          <span class="brand-divider" aria-hidden="true"></span>
          <span class="brand-clinic">Dental<br>Clinic</span>
        </a>
        @auth
          <a class="btn btn-primary nav-cta" href="{{ route('dashboard') }}">My Account <i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></a>
        @else
          <div class="landing-auth-actions">
            <a class="landing-login-link" href="{{ route('login') }}"><i class="bi bi-person" aria-hidden="true"></i><span>Login</span></a>
            <a class="btn nav-cta landing-register-link" href="{{ route('register') }}"><span>Register</span><span class="landing-register-arrow"><i class="bi bi-arrow-right" aria-hidden="true"></i></span></a>
          </div>
        @endauth
      </div>
    </div>
  </div>
</nav>

<main class="landing-main">
<header class="landing-hero">
  <div class="container">
    <div class="hero-copy">
    <div class="eyebrow mb-3">Guda &amp; Soriano Dental Clinic</div>
    <h1>Healthy Smiles Start With <span>Trusted<br class="d-none d-md-block"> Dental Care.</span></h1>
    <p class="lead">From cleanings and fillings to braces, extractions, and crowns — clear<br class="d-none d-md-block"> prices, careful treatment, and a calm clinic experience for every<br class="d-none d-md-block"> patient.</p>
    <div class="d-flex flex-wrap justify-content-center gap-2 hero-actions">
      <a class="btn btn-primary btn-lg book-appointment-btn" href="{{ auth()->check() ? route('booking.create') : route('register') }}"><span>Book Appointment</span><i class="bi bi-arrow-right book-appointment-arrow" aria-hidden="true"></i></a>
      <a class="btn btn-outline-primary btn-lg see-services-btn" href="#services"><span>See Services &amp; Prices</span><i class="bi bi-arrow-right see-services-arrow" aria-hidden="true"></i></a>
    </div>
    <div class="popular-treatments">
      <p>Browse our most popular <span class="treatment-heading-text">dental treatments</span></p>
      <div class="treatment-list">
        @foreach ([['Cleaning','cleaning','bi-stars'], ['Braces','braces','bi-braces'], ['Fillings','fillings','bi-shield-plus'], ['Crowns','crowns','bi-award-fill'], ['Whitening','whitening','bi-brightness-high-fill']] as [$treatment, $categoryKey, $icon])
          @php $category = $categories->first(fn ($item) => str_contains(mb_strtolower($item->category_name), $categoryKey)); @endphp
          @if ($category)
            <button type="button" class="treatment-chip" data-service-cat="{{ $category->category_id }}"><span class="treatment-chip-icon" aria-hidden="true"><i class="bi {{ $icon }}"></i></span><span>{{ $treatment }}</span></button>
          @else
            <a class="treatment-chip" href="#services"><span class="treatment-chip-icon" aria-hidden="true"><i class="bi {{ $icon }}"></i></span><span>{{ $treatment }}</span></a>
          @endif
        @endforeach
      </div>
      <a class="treatment-all-link" href="#services">View all treatments <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </div>
    </div>
    <div class="hero-tooth-stage" aria-hidden="true">
      <div class="hero-tooth-glow"></div>
      <svg class="hero-tooth" viewBox="0 0 420 460" role="presentation" focusable="false">
        <defs>
          <linearGradient id="toothShell" x1=".12" y1=".04" x2=".9" y2=".94">
            <stop offset="0" stop-color="#f5ffff"/>
            <stop offset=".42" stop-color="#d8f2ef"/>
            <stop offset=".76" stop-color="#a9d7d4"/>
            <stop offset="1" stop-color="#75b5b2"/>
          </linearGradient>
          <linearGradient id="toothSide" x1="0" y1="0" x2="1" y2="1">
            <stop stop-color="#b7e2df"/>
            <stop offset="1" stop-color="#6ea9a8"/>
          </linearGradient>
          <filter id="toothShadow" x="-40%" y="-30%" width="180%" height="180%">
            <feGaussianBlur in="SourceAlpha" stdDeviation="12"/>
            <feOffset dy="14"/>
            <feComponentTransfer><feFuncA type="linear" slope=".3"/></feComponentTransfer>
            <feMerge><feMergeNode/><feMergeNode in="SourceGraphic"/></feMerge>
          </filter>
        </defs>
        <path class="tooth-depth" d="M210 76c-43-42-111-45-151-5-43 44-27 112-13 165l33 130c8 32 31 45 49 18l38-78c11-22 28-22 39 0l38 78c18 27 41 14 49-18l33-130c14-53 30-121-13-165-40-40-108-37-151 5z" transform="translate(18 8)"/>
        <path class="tooth-shell" filter="url(#toothShadow)" d="M210 76c-43-42-111-45-151-5-43 44-27 112-13 165l33 130c8 32 31 45 49 18l38-78c11-22 28-22 39 0l38 78c18 27 41 14 49-18l33-130c14-53 30-121-13-165-40-40-108-37-151 5z"/>
        <path class="tooth-highlight" d="M207 119c-34-31-86-34-116-4-30 31-17 83-6 126l29 107c4 15 12 18 21 2l34-70c23-47 50-47 73 0l34 70c9 16 17 13 21-2l29-107c11-43 24-95-6-126-30-30-82-27-116 4z"/>
        <path class="tooth-inner" d="M207 151c-26-22-62-23-83-2-22 23-11 62-3 94l23 84c3 10 7 11 13 1l27-54c17-34 37-34 54 0l27 54c6 10 10 9 13-1l23-84c8-32 19-71-3-94-21-21-57-20-83 2z"/>
        <path class="tooth-shine" d="M102 103c27-25 66-27 95-11M83 134c-12 25-6 61 1 88M318 103c-27-25-66-27-95-11"/>
      </svg>
    </div>
  </div>
</header>

<section id="services" class="section-pad"><div class="container">
  <div class="text-center mb-4">
    <div class="eyebrow">OUR TREATMENTS</div>
    <h2>Dental Services &amp; Price Guide</h2>
    <p class="text-secondary">Browse our treatments and indicative prices before creating an account.</p>
  </div>
  @include('partials.landing-services', ['categories' => $categories])
</div></section>

<section id="why" class="section-pad why-section"><div class="container">
  <div class="why-panel">
    <div class="text-center mb-4"><div class="eyebrow">WHY PATIENTS CHOOSE US</div><h2>Dental care that feels clear and comfortable</h2></div>
    <div class="row g-4 why-grid">
      @foreach ([['','', 'Experienced dentists','Thorough exams, restorative care, and treatment plans you can understand.'],
                 ['bi-coin','₱','Transparent pricing','See indicative service prices up front so you can plan with fewer surprises.'],
                 ['bi-calendar-event','', 'Easy online booking','Register, choose your procedure and preferred time, then manage appointments in one place.'],
                 ['bi-heart','', 'Gentle clinic experience','A calm, respectful environment for first-time and anxious patients.']] as [$i, $symbol, $t, $d])
        <div class="col-6 col-lg-3"><article class="why-item h-100">
          <div class="why-icon" aria-hidden="true">@if($symbol)<span class="why-icon-symbol">{{ $symbol }}</span>@elseif($t === 'Experienced dentists')<svg class="why-tooth-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M7.2 3.5c-2.3 0-3.7 1.8-3.7 4.2 0 2.1.8 4.1 1.5 5.8.6 1.5 1.1 3 1.4 4.4.3 1.4.8 2.6 1.8 2.6 1.2 0 1.4-1.8 1.8-3.6.3-1.3.7-2.4 2-2.4s1.7 1.1 2 2.4c.4 1.8.6 3.6 1.8 3.6 1 0 1.5-1.2 1.8-2.6.3-1.4.8-2.9 1.4-4.4.7-1.7 1.5-3.7 1.5-5.8 0-2.4-1.4-4.2-3.7-4.2-1.8 0-2.8 1-4.8 1s-3-1-4.8-1Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>@else<i class="bi {{ $i }}"></i>@endif</div>
          <h3>{{ $t }}</h3><p>{{ $d }}</p>
        </article></div>
      @endforeach
    </div>
  </div>
</div></section>

<section id="dentists" class="section-pad dentist-section"><div class="container">
  <div class="dentist-panel">
    <div class="dentist-heading"><div class="eyebrow">MEET YOUR DENTISTS</div><h2>The doctors behind your smile</h2></div>
    <div class="dentist-grid">
      @foreach ($dentists as $d)
        @php $profile = config('landing.dentist_profiles.'.mb_strtolower($d->user->last_name), []); @endphp
        <article class="dentist-card">
          <div class="dentist-avatar blue-3d-tile" aria-hidden="true"><span>{{ $d->initials }}</span></div>
          <div class="dentist-card-content">
            <h3>{{ $d->name }}</h3>
            <div class="dentist-tags">
              <span class="dentist-tag dentist-tag-specialty">{{ $profile['specialty'] ?? 'General Dentistry' }}</span>
              @if ($profile['licensed'] ?? true)
                <span class="dentist-tag dentist-tag-licensed"><i class="bi bi-shield-check" aria-hidden="true"></i> Licensed</span>
              @endif
            </div>
            <p>{{ $profile['description'] ?? 'Our dental team provides attentive care tailored to each patient.' }}</p>
            <a class="dentist-book-link" href="{{ route('booking.create', ['dentist_id' => $d->dentist_id]) }}">
              <span>{{ $profile['booking_link'] ?? 'Book with this dentist' }}</span><i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
          </div>
        </article>
      @endforeach
    </div>
  </div>
</div></section>

</main>
<footer class="landing-footer">
  <div class="landing-footer-inner">
    <div class="landing-footer-top">
      <div class="landing-footer-brand-wrap">
        <strong class="landing-footer-brand">Guda &amp; Soriano Dental Clinic</strong>
        <p class="landing-footer-quote">Compassion Behind Every Smile.</p>
      </div>
      <div class="landing-footer-actions">
        <a class="footer-email-link" href="mailto:gudasorianodental@gmail.com">
          <span class="footer-email-icon blue-3d-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M4 6h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="m22 8-10 6L2 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </span>
          <span class="footer-email-copy"><span class="footer-email-label">Email us</span><span class="footer-email-address">gudasorianodental@gmail.com</span></span>
        </a>
        <a class="footer-phone-link" href="tel:+639262337542">
          <span class="footer-phone-icon blue-3d-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M7.2 3.8h2.7l1.3 3.4-1.7 1.4c1 2 2.6 3.6 4.6 4.6l1.4-1.7 3.4 1.3v2.7c0 .8-.7 1.5-1.5 1.5-7 0-12.7-5.7-12.7-12.7 0-.8.7-1.5 1.5-1.5Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </span>
          <span class="footer-phone-copy"><span class="footer-phone-label">Call us</span><span class="footer-phone-number">0926 233 7542</span></span>
        </a>
        <a class="footer-facebook-link blue-3d-icon" href="https://www.facebook.com/gudasorianodental" target="_blank" rel="noopener noreferrer" aria-label="Visit our Facebook page">
          <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path fill="currentColor" d="M13.4 21v-8h2.7l.4-3.1h-3.1V8c0-.9.3-1.5 1.6-1.5h1.7V3.7c-.3 0-1.4-.1-2.7-.1-2.7 0-4.5 1.6-4.5 4.6v1.7h-3v3.1h3v8h3.9Z"/></svg>
        </a>
      </div>
    </div>
    <div class="landing-footer-divider" aria-hidden="true"></div>
    <div class="landing-footer-copyright">© {{ date('Y') }} Dental Clinic Management System</div>
  </div>
</footer>
@endsection
