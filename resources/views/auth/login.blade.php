@extends('layouts.auth')
@section('title', 'Login')
@section('content')
<div class="auth-style-page login-page">
  <nav class="register-tabs" aria-label="Account access">
    <a class="active" href="{{ route('login') }}" aria-current="page"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Login</a>
    <a href="{{ route('register') }}"><i class="bi bi-person-plus" aria-hidden="true"></i> Register</a>
  </nav>
  <h2>Welcome back</h2>
  <p class="register-intro">Log in to continue to your account.</p>
  <form method="POST" action="{{ route('login.attempt') }}">@csrf
    <div class="login-field">
      <label class="form-label" for="email">Email</label>
      <div class="input-with-icon"><i class="bi bi-envelope" aria-hidden="true"></i><input id="email" type="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="email" required autofocus></div>
    </div>
    <div class="login-field login-password-row">
      <label class="form-label" for="password">Password</label>
      <div class="input-with-icon"><i class="bi bi-lock" aria-hidden="true"></i><input id="password" type="password" name="password" class="form-control" placeholder="Enter your password" autocomplete="current-password" required><button type="button" class="login-password-toggle" aria-label="Show password" aria-controls="password"><i class="bi bi-eye" aria-hidden="true"></i></button></div>
    </div>
    <div class="login-options">
      <label class="remember-option"><input type="checkbox" name="remember" value="1"> <span>Remember me</span></label>
      <a href="{{ route('password.request') }}">Forgot password?</a>
    </div>
    <button class="btn btn-primary w-100 login-submit">Log in <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
  </form>
  <a href="{{ route('landing') }}" class="guest-link">Continue as guest</a>
  @if (session('unverified_email'))
    <form method="POST" action="{{ route('verification.resend') }}" class="resend-verification">@csrf
      <input type="hidden" name="email" value="{{ session('unverified_email') }}">
      <button class="btn btn-link p-0">Resend verification e-mail</button>
    </form>
  @endif
</div>
<script>
  const loginPassword = document.getElementById('password');
  document.querySelector('.login-password-toggle')?.addEventListener('click', (event) => {
    const visible = loginPassword.type === 'password';
    loginPassword.type = visible ? 'text' : 'password';
    event.currentTarget.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    event.currentTarget.querySelector('i').className = `bi ${visible ? 'bi-eye-slash' : 'bi-eye'}`;
  });
</script>
@endsection
