document.addEventListener('DOMContentLoaded', () => {
  const form = document.querySelector('.register-form');
  if (!form) return;

  const email = document.getElementById('registerEmail');
  const emailError = document.getElementById('registerEmailError');
  const phone = document.getElementById('registerPhone');
  const phoneError = document.getElementById('registerPhoneError');
  const birthDate = document.getElementById('registerBirthDate');
  const password = document.getElementById('registerPassword');
  const confirmPassword = document.getElementById('registerPasswordConfirm');
  const strength = document.querySelector('.password-strength');
  const strengthLabel = document.getElementById('passwordStrengthLabel');
  const matchMessage = document.getElementById('passwordMatchMessage');
  const consent = document.getElementById('pc');
  const dialog = document.getElementById('privacyDialog');
  const agreeButton = dialog.querySelector('[data-privacy-agree]');

  const setError = (input, messageElement, message) => {
    input.setCustomValidity(message);
    input.classList.toggle('is-invalid', Boolean(message));
    if (messageElement) messageElement.hidden = !message;
  };

  const updateEmail = () => {
    const invalid = email.value.length > 0 && !email.validity.valid;
    setError(email, emailError, invalid ? 'Enter a valid email, like name@example.com.' : '');
  };

  const updatePhone = () => {
    const permitted = /^[0-9+\x20-]*$/.test(phone.value);
    const normalized = phone.value.replace(/[ -]/g, '');
    const validNumber = /^(?:09\d{9}|\+639\d{9})$/.test(normalized);
    const invalid = phone.value.length > 0 && (!permitted || !validNumber);
    setError(phone, phoneError, invalid ? 'Enter a Philippine mobile number: 09XX XXX XXXX or +63 9XX XXX XXXX.' : '');
  };

  const updateBirthDate = () => {
    const tooEarly = birthDate.value && birthDate.value < '1900-01-01';
    const tooLate = birthDate.value && birthDate.value > birthDate.max;
    birthDate.setCustomValidity(tooEarly ? 'Date of birth must be January 1, 1900 or later.' : tooLate ? 'Date of birth cannot be in the future.' : '');
    birthDate.classList.toggle('is-invalid', Boolean(tooEarly || tooLate));
  };

  const updateStrength = () => {
    const value = password.value;
    if (!value) {
      strength.dataset.level = '0';
      strengthLabel.textContent = '';
      return;
    }
    const variety = [/[a-z]/.test(value), /[A-Z]/.test(value), /\d/.test(value), /[^A-Za-z0-9]/.test(value)].filter(Boolean).length;
    let level = 1;
    if (value.length >= 8) level = value.length >= 12 && variety >= 4 ? 4 : value.length >= 10 && variety >= 3 ? 3 : variety >= 2 ? 2 : 1;
    strength.dataset.level = String(level);
    strengthLabel.textContent = ['','Weak','Fair','Good','Strong'][level];
  };

  const updatePasswordMatch = () => {
    const hasConfirmation = confirmPassword.value.length > 0;
    const matches = hasConfirmation && confirmPassword.value === password.value;
    const message = hasConfirmation && !matches ? 'Passwords do not match.' : '';
    confirmPassword.setCustomValidity(message);
    confirmPassword.classList.toggle('is-invalid', Boolean(message));
    matchMessage.textContent = matches ? 'Passwords match' : message;
    matchMessage.classList.toggle('is-match', matches);
    matchMessage.classList.toggle('is-mismatch', Boolean(message));
  };

  email.addEventListener('input', updateEmail);
  email.addEventListener('blur', updateEmail);
  phone.addEventListener('input', () => {
    const cursor = phone.selectionStart;
    const cleaned = phone.value.replace(/[^0-9+\x20-]/g, '');
    if (cleaned !== phone.value) {
      const removed = phone.value.length - cleaned.length;
      phone.value = cleaned;
      phone.setSelectionRange(Math.max(0, cursor - removed), Math.max(0, cursor - removed));
    }
    updatePhone();
  });
  phone.addEventListener('blur', updatePhone);
  birthDate.addEventListener('input', updateBirthDate);
  birthDate.addEventListener('change', updateBirthDate);
  password.addEventListener('input', () => { updateStrength(); updatePasswordMatch(); });
  confirmPassword.addEventListener('input', updatePasswordMatch);

  document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.passwordToggle);
      const showing = input.type === 'password';
      input.type = showing ? 'text' : 'password';
      button.setAttribute('aria-pressed', String(showing));
      button.setAttribute('aria-label', `${showing ? 'Hide' : 'Show'} ${input.id === 'registerPassword' ? 'password' : 'confirm password'}`);
      button.querySelector('i').className = `bi ${showing ? 'bi-eye-slash' : 'bi-eye'}`;
    });
  });

  form.addEventListener('submit', (event) => {
    updateEmail();
    updatePhone();
    updateBirthDate();
    updatePasswordMatch();
    if (!form.reportValidity()) event.preventDefault();
  });

  const updateConsentReading = () => {
    const reachedEnd = dialog.scrollTop + dialog.clientHeight >= dialog.scrollHeight - 4;
    agreeButton.disabled = !reachedEnd;
  };

  document.querySelector('[data-privacy-open]').addEventListener('click', () => {
    dialog.scrollTop = 0;
    agreeButton.disabled = true;
    dialog.showModal();
    requestAnimationFrame(updateConsentReading);
  });
  dialog.addEventListener('scroll', updateConsentReading);
  dialog.querySelectorAll('[data-privacy-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));
  dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
  agreeButton.addEventListener('click', () => {
    if (agreeButton.disabled) return;
    consent.disabled = false;
    consent.checked = true;
    consent.dispatchEvent(new Event('change', { bubbles: true }));
    dialog.close();
  });
});
