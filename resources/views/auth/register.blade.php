@extends('layouts.auth')
@section('title', 'Create account')
@section('content')
<div class="auth-style-page register-page">
  <nav class="register-tabs" aria-label="Account access">
    <a href="{{ route('login') }}"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Login</a>
    <a class="active" href="{{ route('register') }}" aria-current="page"><i class="bi bi-person-plus" aria-hidden="true"></i> Register</a>
  </nav>
  <h2>Create Patient Account</h2>
  <p class="register-intro">Register for online dental services.</p>
  <form method="POST" action="{{ route('register.store') }}">@csrf
    <div class="row g-3 register-fields">
      <div class="col-6"><label class="form-label" for="first_name">First Name</label><input id="first_name" name="first_name" class="form-control" value="{{ old('first_name') }}" autocomplete="given-name" required></div>
      <div class="col-6"><label class="form-label" for="last_name">Last Name</label><input id="last_name" name="last_name" class="form-control" value="{{ old('last_name') }}" autocomplete="family-name" required></div>
      <div class="col-12"><label class="form-label" for="email">Email</label><input id="email" type="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="email" required></div>
      <div class="col-6"><label class="form-label" for="contact_number">Phone Number</label><input id="contact_number" type="tel" name="contact_number" class="form-control" value="{{ old('contact_number') }}" placeholder="09XX XXX XXXX" autocomplete="tel" required><div class="invalid-hint">Enter your mobile number.</div></div>
      <div class="col-6"><label class="form-label" for="birth_date">Date of Birth</label><input id="birth_date" type="date" name="birth_date" class="form-control" max="{{ now()->subDay()->toDateString() }}" value="{{ old('birth_date') }}" autocomplete="bday" required><div class="invalid-hint">Select your date of birth.</div></div>
      <div class="col-6"><label class="form-label" for="password">Password</label><div class="password-field"><input id="password" type="password" name="password" class="form-control" minlength="8" placeholder="At least 8 characters" autocomplete="new-password" required><button type="button" class="password-toggle" aria-label="Show password" aria-controls="password"><i class="bi bi-eye" aria-hidden="true"></i></button></div><div class="invalid-hint">Create a password.</div></div>
      <div class="col-6"><label class="form-label" for="password_confirmation">Confirm Password</label><div class="password-field"><input id="password_confirmation" type="password" name="password_confirmation" class="form-control" minlength="8" placeholder="Re-enter password" autocomplete="new-password" required><button type="button" class="password-toggle" aria-label="Show confirm password" aria-controls="password_confirmation"><i class="bi bi-eye" aria-hidden="true"></i></button></div><div class="invalid-hint">Confirm your password.</div></div>
    </div>
    <div class="demo-box register-consent">
      <strong>Data Privacy Consent</strong>
      <p>I consent to the collection and processing of my personal information for dental appointment scheduling and clinic-related services.</p>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="privacy_consent" value="1" id="pc" required>
        <label class="form-check-label" for="pc">I have read and agree to the Data Privacy Consent Form.</label></div>
    </div>
    <button class="btn btn-primary w-100 register-submit">Create Account</button>
  </form>
</div>
<script>
  document.querySelectorAll('.register-fields .form-control').forEach((input) => {
    input.addEventListener('blur', () => input.classList.toggle('is-invalid', !input.validity.valid));
    input.addEventListener('input', () => {
      if (input.classList.contains('is-invalid') && input.validity.valid) input.classList.remove('is-invalid');
    });
  });
  document.querySelectorAll('.password-toggle').forEach((button) => button.addEventListener('click', () => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    button.setAttribute('aria-label', `${visible ? 'Hide' : 'Show'} ${input.id === 'password' ? 'password' : 'confirm password'}`);
    button.querySelector('i').className = `bi ${visible ? 'bi-eye-slash' : 'bi-eye'}`;
  }));
</script>
@endsection
