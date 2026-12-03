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

  <form method="POST" action="{{ route('register.store') }}" class="patient-register-form" novalidate>
    @csrf
    <div class="row g-3 register-fields">
      <div class="col-12 col-sm-6 register-field">
        <label class="form-label" for="first_name">First Name</label>
        <input id="first_name" name="first_name" class="form-control @error('first_name') is-invalid @enderror" value="{{ old('first_name') }}" autocomplete="given-name" required maxlength="100" aria-describedby="first_name_error">
        <div id="first_name_error" class="invalid-hint" data-error="Enter your first name." aria-live="polite">@error('first_name'){{ $message }}@enderror</div>
      </div>
      <div class="col-12 col-sm-6 register-field">
        <label class="form-label" for="last_name">Last Name</label>
        <input id="last_name" name="last_name" class="form-control @error('last_name') is-invalid @enderror" value="{{ old('last_name') }}" autocomplete="family-name" required maxlength="100" aria-describedby="last_name_error">
        <div id="last_name_error" class="invalid-hint" data-error="Enter your last name." aria-live="polite">@error('last_name'){{ $message }}@enderror</div>
      </div>
      <div class="col-12 register-field">
        <label class="form-label" for="email">Email</label>
        <input id="email" type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="email" required maxlength="255" aria-describedby="email_error">
        <div id="email_error" class="invalid-hint" data-error="Enter a valid email address." aria-live="polite">@error('email'){{ $message }}@enderror</div>
      </div>
      <div class="col-12 col-sm-6 register-field">
        <label class="form-label" for="contact_number">Phone Number</label>
        <input id="contact_number" type="tel" name="contact_number" class="form-control @error('contact_number') is-invalid @enderror" value="{{ old('contact_number') }}" placeholder="09XX XXX XXXX" autocomplete="tel" inputmode="tel" required pattern="(?:09|\+639|639)[ -]?\d{3}[ -]?\d{3}[ -]?\d{3}" aria-describedby="contact_number_error">
        <div id="contact_number_error" class="invalid-hint" data-error="Enter a Philippine mobile number, such as 09XX XXX XXXX." aria-live="polite">@error('contact_number'){{ $message }}@enderror</div>
      </div>
      <div class="col-12 col-sm-6 register-field">
        <label class="form-label" for="birth_date">Date of Birth</label>
        <input id="birth_date" type="date" name="birth_date" class="form-control @error('birth_date') is-invalid @enderror" max="{{ now()->subDay()->toDateString() }}" min="1900-01-02" value="{{ old('birth_date') }}" autocomplete="bday" required aria-describedby="birth_date_error">
        <div id="birth_date_error" class="invalid-hint" data-error="Choose a valid date of birth in the past." aria-live="polite">@error('birth_date'){{ $message }}@enderror</div>
      </div>
      <div class="col-12 col-sm-6 register-field">
        <label class="form-label" for="password">Password</label>
        <div class="password-field">
          <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" minlength="8" placeholder="At least 8 characters" autocomplete="new-password" required aria-describedby="password_help password_strength_label password_error">
          <button type="button" class="password-toggle" aria-label="Show password" aria-controls="password"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
        <div class="password-strength" data-active="false" data-strength="weak">
          <div class="strength-track" role="progressbar" aria-label="Password strength" aria-valuemin="0" aria-valuemax="4" aria-valuenow="0" aria-valuetext="Password strength: Weak">
            <span></span><span></span><span></span><span></span>
          </div>
          <div id="password_strength_label" class="strength-label">Password strength: <strong>Weak</strong></div>
        </div>
        <div id="password_help" class="field-help">At least 8 characters.</div>
        <div id="password_error" class="invalid-hint" data-error="Use at least 8 characters for your password." aria-live="polite">@error('password'){{ $message }}@enderror</div>
      </div>
      <div class="col-12 col-sm-6 register-field">
        <label class="form-label" for="password_confirmation">Confirm Password</label>
        <div class="password-field">
          <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" minlength="8" placeholder="Re-enter password" autocomplete="new-password" required aria-describedby="password_confirmation_error">
          <button type="button" class="password-toggle" aria-label="Show confirm password" aria-controls="password_confirmation"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
        <div id="password_confirmation_error" class="password-match" aria-live="polite"></div>
      </div>
    </div>

    <section class="demo-box register-consent" aria-labelledby="consent_heading">
      <strong id="consent_heading">Data Privacy Consent</strong>
      <p>We use your registration details to create and manage your patient account and support clinic services.</p>
      <div class="form-check">
        <input class="form-check-input @error('privacy_consent') is-invalid @enderror" type="checkbox" name="privacy_consent" value="1" id="pc" @checked(old('privacy_consent')) required aria-describedby="privacy_consent_error">
        <label class="form-check-label" for="pc">I have read and agree to the</label>
        <button type="button" class="privacy-open" data-bs-toggle="modal" data-bs-target="#privacyNoticeModal">Data Privacy Consent Form</button>.
      </div>
      <div id="privacy_consent_error" class="invalid-hint" data-error="Please read and accept the Data Privacy Consent Form." aria-live="polite">@error('privacy_consent'){{ $message }}@enderror</div>
    </section>

    <button class="btn btn-primary w-100 register-submit" type="submit">
      <span class="submit-label">Create Account</span>
      <span class="submit-loading" aria-hidden="true"><span class="spinner-border spinner-border-sm" role="status"></span> Creating account…</span>
    </button>
  </form>
</div>

<div class="modal fade privacy-modal" id="privacyNoticeModal" tabindex="-1" aria-labelledby="privacyNoticeTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div><span class="privacy-modal-kicker">GUDA &amp; SORIANO DENTAL CLINIC</span><h2 class="modal-title" id="privacyNoticeTitle">Data Privacy Consent Form</h2></div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="privacy-effective">Registration notice · Version {{ \App\Support\Settings::get('privacy_policy_version') }}</p>
        <p>Guda &amp; Soriano Dental Clinic respects your privacy. This notice explains how the information you provide during patient registration is used in this clinic management system, in line with the Philippine Data Privacy Act of 2012 (Republic Act No. 10173).</p>
        <h3>Information collected</h3>
        <p>Registration asks for your name, email address, mobile number, date of birth, and account password. Your password is stored in protected, hashed form and is not kept as readable text.</p>
        <h3>Why we use it</h3>
        <p>Your details are used to create and secure your patient account, verify your email, identify your patient record, arrange appointments, and communicate with you about clinic services. Information needed to provide dental care may be collected separately as part of your patient record.</p>
        <h3>Access and sharing</h3>
        <p>Information is available to clinic personnel who need it to manage your account, appointments, or care. It may be shared with service providers supporting clinic operations or when disclosure is required by law. The details requested here are used for the purposes described in this notice.</p>
        <h3>Storage and protection</h3>
        <p>The clinic uses account access controls and other reasonable safeguards to protect registration information. Records are retained while needed to provide clinic services and meet applicable legal or recordkeeping obligations, then securely disposed of when no longer required.</p>
        <h3>Clinic contact</h3>
        <p>For privacy requests or questions, contact Guda &amp; Soriano Dental Clinic at <a href="mailto:gudasorianodental@gmail.com">gudasorianodental@gmail.com</a> or <a href="tel:+639262337542">0926 233 7542</a>.</p>
        <h3>Your privacy rights</h3>
        <p>Subject to applicable law, you may ask to access or correct your personal information, learn how it is processed, or raise a concern about its handling. You may also withdraw consent where consent is the applicable basis for processing; this may affect the clinic’s ability to provide account or appointment services. Contact the clinic through its official contact channels to make a request.</p>
        <p class="privacy-law-note">You may read more about data subject rights from the <a href="https://privacy.gov.ph/data-subject-rights/" target="_blank" rel="noopener noreferrer">National Privacy Commission</a>.</p>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Close</button><button type="button" class="btn btn-primary" data-bs-dismiss="modal" id="acceptPrivacyNotice">I understand</button></div>
    </div>
  </div>
</div>

<script>
  (() => {
    const form = document.querySelector('.patient-register-form');
    if (!form) return;

    const inputs = Array.from(form.querySelectorAll('.register-fields .form-control'));
    const phone = document.getElementById('contact_number');
    const password = document.getElementById('password');
    const confirmation = document.getElementById('password_confirmation');
    const strength = document.querySelector('.password-strength');
    const strengthTrack = strength.querySelector('.strength-track');
    const strengthValue = document.querySelector('#password_strength_label strong');
    const confirmationStatus = document.getElementById('password_confirmation_error');
    const consent = document.getElementById('pc');
    const submitButton = form.querySelector('.register-submit');
    let attemptedSubmit = false;

    const updateStrength = () => {
      const value = password.value;
      const categories = [/[a-z]/.test(value), /[A-Z]/.test(value), /\d/.test(value), /[^A-Za-z0-9]/.test(value)].filter(Boolean).length;
      const level = value.length < 8 ? 0 : Math.min(4, categories + 1 + (value.length >= 12 ? 1 : 0));
      const labels = ['Weak', 'Weak', 'Fair', 'Good', 'Strong'];
      const label = labels[level];

      strength.dataset.active = String(value.length > 0);
      strength.dataset.strength = label.toLowerCase();
      strengthValue.textContent = label;
      strengthTrack.setAttribute('aria-valuenow', String(level));
      strengthTrack.setAttribute('aria-valuetext', `Password strength: ${label}`);
      strengthTrack.querySelectorAll('span').forEach((segment, index) => {
        segment.classList.toggle('is-filled', index < level);
      });
    };

    const validate = (input) => {
      input.setCustomValidity('');
      let message = '';
      if (input.required && !input.value.trim()) {
        message = input === phone ? 'Enter your mobile number.' : (input === confirmation ? 'Confirm your password.' : 'This field is required.');
      } else if (input === phone && input.value) {
        const normalized = input.value.replace(/[\s-]/g, '');
        if (!/^(?:09\d{9}|\+639\d{9}|639\d{9})$/.test(normalized)) {
          message = 'Enter a Philippine mobile number, such as 09XX XXX XXXX.';
        }
      } else if (input === password && input.value.length < 8) {
        message = 'Use at least 8 characters for your password.';
      } else if (input === confirmation && input.value !== password.value) {
        message = 'Passwords do not match.';
      } else if (input.type === 'email' && input.value && !input.validity.valid) {
        message = 'Enter a valid email address.';
      } else if (input.type === 'date' && input.value && !input.validity.valid) {
        message = 'Choose a valid date of birth in the past.';
      } else if (!input.validity.valid) {
        message = 'Check this field and try again.';
      }

      input.setCustomValidity(message);
      const error = document.getElementById(`${input.id}_error`);
      if (error) {
        error.textContent = message || error.dataset.serverError || '';
        input.classList.toggle('is-invalid', Boolean(message || error.dataset.serverError));
        if (input === confirmation) {
          const matched = !message && confirmation.value.length > 0 && confirmation.value === password.value;
          error.classList.toggle('is-match', matched);
          error.classList.toggle('is-mismatch', Boolean(message));
        }
      }
      return !message;
    };

    inputs.forEach((input) => {
      const error = document.getElementById(`${input.id}_error`);
      if (error && error.textContent.trim()) error.dataset.serverError = error.textContent.trim();
      input.addEventListener('blur', () => validate(input));
      input.addEventListener('input', () => {
        if (error) delete error.dataset.serverError;
        if (input === password) updateStrength();
        if (input === confirmation || attemptedSubmit || input.classList.contains('is-invalid')) validate(input);
        if (input === password && confirmation.value) validate(confirmation);
      });
      input.addEventListener('change', () => {
        if (error) delete error.dataset.serverError;
        validate(input);
        if (input === password) updateStrength();
        if (input === password && confirmation.value) validate(confirmation);
      });
    });

    const consentError = document.getElementById('privacy_consent_error');
    if (consentError.textContent.trim()) consentError.dataset.serverError = consentError.textContent.trim();
    consent.addEventListener('change', () => {
      delete consentError.dataset.serverError;
      consent.classList.toggle('is-invalid', !consent.checked || Boolean(consentError.dataset.serverError));
      consentError.textContent = consent.checked ? (consentError.dataset.serverError || '') : (consentError.dataset.error || 'Please read and accept the Data Privacy Consent Form.');
    });

    form.addEventListener('submit', (event) => {
      attemptedSubmit = true;
      const fieldsValid = inputs.map(validate).every(Boolean);
      const consentValid = consent.checked;
      consent.classList.toggle('is-invalid', !consentValid || Boolean(consentError.dataset.serverError));
      consentError.textContent = consentValid ? (consentError.dataset.serverError || '') : (consentError.dataset.error || 'Please read and accept the Data Privacy Consent Form.');

      if (!fieldsValid || !consentValid) {
        event.preventDefault();
        const firstInvalid = form.querySelector('.is-invalid');
        firstInvalid?.focus();
        firstInvalid?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }

      if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
      }
      form.dataset.submitting = 'true';
      submitButton.disabled = true;
      submitButton.setAttribute('aria-busy', 'true');
      submitButton.classList.add('is-loading');
    });

    document.querySelectorAll('.password-toggle').forEach((button) => button.addEventListener('click', () => {
      const input = document.getElementById(button.getAttribute('aria-controls'));
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      button.setAttribute('aria-label', `${visible ? 'Hide' : 'Show'} ${input.id === 'password' ? 'password' : 'confirm password'}`);
      button.querySelector('i').className = `bi ${visible ? 'bi-eye-slash' : 'bi-eye'}`;
    }));

    document.getElementById('acceptPrivacyNotice')?.addEventListener('click', () => {
      consent.focus();
    });
  })();
</script>
@endsection
