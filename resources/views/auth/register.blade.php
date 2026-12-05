@extends('layouts.auth')
@section('title', 'Create account')
@section('content')
<div class="register-page">
  <nav class="register-tabs" aria-label="Account access">
    <a href="{{ route('login') }}"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Login</a>
    <a class="active" href="{{ route('register') }}" aria-current="page"><i class="bi bi-person-plus" aria-hidden="true"></i> Register</a>
  </nav>
  <h2 class="register-title">Create Patient Account</h2>
  <p class="register-intro">Register for online dental services.</p>

  <form class="register-form" method="POST" action="{{ route('register.store') }}" novalidate>
    @csrf
    <div class="row g-3 register-fields">
      <div class="col-6">
        <label class="form-label" for="registerFirstName">First Name</label>
        <input id="registerFirstName" name="first_name" class="form-control" value="{{ old('first_name') }}" autocomplete="given-name" required>
        @error('first_name')<div class="register-error">{{ $message }}</div>@enderror
      </div>
      <div class="col-6">
        <label class="form-label" for="registerLastName">Last Name</label>
        <input id="registerLastName" name="last_name" class="form-control" value="{{ old('last_name') }}" autocomplete="family-name" required>
        @error('last_name')<div class="register-error">{{ $message }}</div>@enderror
      </div>
      <div class="col-12">
        <label class="form-label" for="registerEmail">Email</label>
        <input id="registerEmail" type="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="email" required aria-describedby="registerEmailError">
        <div id="registerEmailError" class="register-error" hidden>Enter a valid email, like name@example.com.</div>
        @error('email')<div class="register-error">{{ $message }}</div>@enderror
      </div>
      <div class="col-6">
        <label class="form-label" for="registerPhone">Phone Number</label>
        <input id="registerPhone" type="tel" name="contact_number" class="form-control" value="{{ old('contact_number') }}" placeholder="09XX XXX XXXX" autocomplete="tel" inputmode="tel" maxlength="18" required aria-describedby="registerPhoneError">
        <div id="registerPhoneError" class="register-error" hidden>Enter a Philippine mobile number: 09XX XXX XXXX or +63 9XX XXX XXXX.</div>
        @error('contact_number')<div class="register-error">{{ $message }}</div>@enderror
      </div>
      <div class="col-6">
        <label class="form-label" for="registerBirthDate">Date of Birth</label>
        <input id="registerBirthDate" type="date" name="birth_date" class="form-control" min="1900-01-01" max="{{ today()->toDateString() }}" value="{{ old('birth_date') }}" autocomplete="bday" required>
        @error('birth_date')<div class="register-error">{{ $message }}</div>@enderror
      </div>
      <div class="col-6">
        <label class="form-label" for="registerPassword">Password</label>
        <div class="register-password-wrap">
          <input id="registerPassword" type="password" name="password" class="form-control" placeholder="At least 8 characters" autocomplete="new-password" minlength="8" required aria-describedby="passwordStrengthLabel">
          <button class="register-password-toggle" type="button" data-password-toggle="registerPassword" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
        <div class="password-strength" aria-live="polite">
          <div class="password-strength-track" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
          <span id="passwordStrengthLabel" class="password-strength-label"></span>
        </div>
      </div>
      <div class="col-6">
        <label class="form-label" for="registerPasswordConfirm">Confirm Password</label>
        <div class="register-password-wrap">
          <input id="registerPasswordConfirm" type="password" name="password_confirmation" class="form-control" placeholder="Re-enter password" autocomplete="new-password" minlength="8" required aria-describedby="passwordMatchMessage">
          <button class="register-password-toggle" type="button" data-password-toggle="registerPasswordConfirm" aria-label="Show confirm password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
        <div id="passwordMatchMessage" class="password-match-message" aria-live="polite"></div>
      </div>
    </div>

    <div class="demo-box register-consent">
      <strong>Data Privacy Consent</strong>
      <p>I consent to the collection and processing of my personal information for dental appointment scheduling and clinic-related services.</p>
      <div class="form-check">
        <input class="form-check-input" type="checkbox" name="privacy_consent" value="1" id="pc" @checked(old('privacy_consent')) required>
        <label class="form-check-label" for="pc">I have read and agree to the <button class="privacy-open-button" type="button" data-privacy-open>Data Privacy Consent Form</button>.</label>
      </div>
      @error('privacy_consent')<div class="register-error">{{ $message }}</div>@enderror
    </div>
    <button class="btn btn-primary register-submit w-100" type="submit">Create Account</button>
  </form>

  <dialog class="privacy-dialog" id="privacyDialog" aria-labelledby="privacyDialogTitle">
    <div class="privacy-dialog-header">
      <h2 id="privacyDialogTitle">Data Privacy Consent Form</h2>
      <button class="privacy-dialog-close" type="button" data-privacy-close aria-label="Close">&times;</button>
    </div>
    <div class="privacy-dialog-body">
      <p>Guda &amp; Soriano Dental Clinic collects the details you provide, including your name, email address, mobile number, date of birth, and account information. Appointment and clinic services may also require relevant dental and health information.</p>
      <p>We use this information to create and secure your patient account, schedule and manage appointments, communicate about clinic services, and maintain records needed for your care.</p>
      <p>Your information is available to authorized clinic personnel and dentists who need it to provide or administer clinic services. It may also be shared with service providers supporting the system, or when disclosure is required by law. We do not make it public.</p>
      <p>Under the Data Privacy Act of 2012 (RA 10173), you may ask to be informed about, access, or correct your personal data; object to or request blocking or erasure where allowed; request a portable copy where applicable; and lodge a complaint with the National Privacy Commission. These rights are subject to applicable legal limits.</p>
      <p>For privacy questions or requests, contact <a href="mailto:gudasorianodental@gmail.com">gudasorianodental@gmail.com</a>.</p>
    </div>
    <div class="privacy-dialog-actions">
      <button class="btn btn-outline-secondary" type="button" data-privacy-close>Close</button>
      <button class="btn btn-primary" type="button" data-privacy-agree>I Agree</button>
    </div>
  </dialog>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/register.js') }}?v={{ filemtime(public_path('js/register.js')) }}"></script>
@endpush
