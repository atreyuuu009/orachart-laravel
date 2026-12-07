@extends('layouts.auth')
@section('title', 'Create account')
@section('content')
<div class="register-page">
  <h2 class="register-title">Create account</h2>
  <p class="register-intro">Register for online dental services.</p>

  <form class="register-form" method="POST" action="{{ route('register.store') }}" novalidate>
    @csrf
    <div class="row g-3 register-fields">
      <div class="col-6">
        <label class="form-label" for="registerFirstName">First name</label>
        <input id="registerFirstName" name="first_name" class="form-control" value="{{ old('first_name') }}" placeholder="Juan" autocomplete="given-name" required>
        @error('first_name')<div class="register-error">{{ $message }}</div>@enderror
      </div>
      <div class="col-6">
        <label class="form-label" for="registerLastName">Last name</label>
        <input id="registerLastName" name="last_name" class="form-control" value="{{ old('last_name') }}" placeholder="Dela Cruz" autocomplete="family-name" required>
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
          <input id="registerPassword" type="password" name="password" class="form-control" placeholder="At least 8 characters" autocomplete="new-password" minlength="8" required aria-describedby="passwordStrengthLabel passwordRequirements">
          <button class="register-password-toggle" type="button" data-password-toggle="registerPassword" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
        <div class="password-strength" aria-live="polite">
          <span class="password-strength-title">Password strength</span>
          <div class="password-strength-track" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
          <span id="passwordStrengthLabel" class="password-strength-label">Not entered</span>
        </div>
        <ul class="password-requirements" id="passwordRequirements" aria-label="Password requirements">
          <li data-password-requirement="length"><i class="bi bi-circle" aria-hidden="true"></i><span>At least 8 characters</span><span class="visually-hidden" data-requirement-state>Not met</span></li>
          <li data-password-requirement="lowercase"><i class="bi bi-circle" aria-hidden="true"></i><span>One lowercase letter</span><span class="visually-hidden" data-requirement-state>Not met</span></li>
          <li data-password-requirement="uppercase"><i class="bi bi-circle" aria-hidden="true"></i><span>One uppercase letter</span><span class="visually-hidden" data-requirement-state>Not met</span></li>
          <li data-password-requirement="number"><i class="bi bi-circle" aria-hidden="true"></i><span>One number</span><span class="visually-hidden" data-requirement-state>Not met</span></li>
          <li data-password-requirement="symbol"><i class="bi bi-circle" aria-hidden="true"></i><span>One symbol</span><span class="visually-hidden" data-requirement-state>Not met</span></li>
        </ul>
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
        <input class="form-check-input" type="checkbox" name="privacy_consent" value="1" id="pc" required disabled>
        <div class="privacy-consent-copy"><label class="form-check-label" for="pc">I have read and agree to the</label> <button class="privacy-open-button" type="button" data-privacy-open>Informed Consent Form</button><span>.</span></div>
      </div>
      @error('privacy_consent')<div class="register-error">{{ $message }}</div>@enderror
    </div>
    <button class="btn btn-primary register-submit w-100" type="submit" aria-busy="false"><span class="register-submit-spinner" aria-hidden="true"></span><span class="register-submit-label">Create Account</span></button>
  </form>

  <dialog class="privacy-dialog" id="privacyDialog" aria-labelledby="privacyDialogTitle">
    <div class="privacy-dialog-header">
      <div class="privacy-document-brand">
        <img src="{{ asset('images/logo-removebg-preview.png') }}" alt="Guda &amp; Soriano Dental Clinic logo">
        <div><strong>Guda &amp; Soriano</strong><span>Dental Clinic</span></div>
      </div>
      <button class="privacy-dialog-close" type="button" data-privacy-close aria-label="Close">&times;</button>
      <h2 id="privacyDialogTitle">INFORMED CONSENT</h2>
    </div>
    <div class="privacy-dialog-body">
      <p><strong><u>Treatment to be done:</u></strong> I understand and consent to have any treatment done by the dentist after the procedure, the risks and benefits, and cost have been fully explained.</p>
      <p><strong><u>Changes in treatment plan:</u></strong> I understand that during treatment, it may be necessary to change or add procedures because of findings while working on teeth that were not discovered during the initial examination, the most common being root canal therapy following routine restorative procedures. I give my permission to the dentist to make any or all changes and additions as necessary.</p>
      <p><strong><u>Radiograph:</u></strong> I understand that an x-ray shot or radiograph may be necessary as part of a diagnostic aid to come up with a tentative diagnosis of my dental problem and to make a good treatment plan, but this will not give me a hundred percent assurance of the accuracy of the treatment since all dental treatments are subject to unpredictable complications that may later lead to a sudden change of treatment plan and new charges.</p>
      <p><strong><u>Drugs and Medications:</u></strong> I have been informed and understand that antibiotics, analgesics, and other medications can cause allergic reactions, including redness, swelling of tissues, pain, itching, vomiting, and/or anaphylactic shock (severe allergic reaction). I understand that failure to take medications prescribed for me in the manner prescribed may increase the risks of continued or aggravated infection, pain, and potential resistance to treatment of my condition.</p>
      <p><strong><u>Local Anesthesia:</u></strong> I understand that as a result of the injection or use of anesthesia, at times there may be swelling, jaw muscle tenderness, or even resultant numbness of the tongue, lips, teeth, jaws and/or facial tissues that can last for an indefinite period of time.</p>
      <p><strong><u>Supplemental Records:</u></strong> I consent to photography, video recording, and x-rays of my oral structures. I understand the images will be part of my dental record and may be used for purposes of dental teaching or training or for marketing purposes (website, print, digital, or social media), provided my identity is not revealed.</p>
      <p>The clinic and/or dentist reserve the right to refuse treatment to an individual who is unruly in behavior. If I am found uncooperative with respect to the treatment, the clinic and/or the dentist will not be held liable for complications that may arise.</p>
      <p>Payment for dental services is non-refundable. Once a payment is made for any dental service, I acknowledge and agree that such payment is final and non-refundable, regardless of whether the services are partially or fully rendered. This is because materials are used right away for my treatment. The dental clinic reserves the right to make exceptions to this policy on a case-by-case basis, at its sole discretion. In the event of my cancellation, no refunds will be issued for services already paid for. This non-refundable policy applies to all forms of payment, including cash and other payment methods.</p>
      <p><strong>I understand that dentistry is not an exact science and no other dentist can properly guarantee accurate results all the time.</strong></p>
      <p>I hereby authorize any of the doctors/dental auxiliaries to proceed with and perform the dental treatments explained to me. I understand that these are subject to modification depending on undiagnosable circumstances that may arise during the course of the treatment. I understand that regardless of any dental insurance coverage I may have, I am responsible for the payment of the treatment. All treatments were properly explained to me and any untoward circumstances that may arise during the procedure, the attending dentist will not be held liable since it is my free will, with full trust and confidence in him/her, to undergo dental treatment under his/her care.</p>
      <p><strong><u>Data Privacy Consent:</u></strong> I hereby consent and authorize the dentists and staff of Guda &amp; Soriano Dental Clinic to collect, record, organize, update or modify, retrieve, consult, use, consolidate, erase or destruct my personal data and other documents for the purpose of management and documentation of my dental case. I understand that in compliance with the Data Privacy Act (R.A. No. 10173), the clinic will strive to keep my information private and confidential and will retain my information solely for the fulfillment of the aforementioned purposes. I acknowledge that I have the right to access, modify, suspend, or withdraw my personal data or raise any related question or concern.</p>
    </div>
    <div class="privacy-dialog-actions">
      <button class="btn btn-outline-secondary" type="button" data-privacy-close>Close</button>
      <button class="btn btn-primary" type="button" data-privacy-agree disabled>I Agree</button>
    </div>
  </dialog>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/register.js') }}?v={{ filemtime(public_path('js/register.js')) }}"></script>
@endpush
