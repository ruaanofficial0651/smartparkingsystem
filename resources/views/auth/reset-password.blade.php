@extends('layouts.app')

@section('title', 'Reset password')

@section('content')
<section class="auth-wrap">
    <div class="auth-card">
        <div class="auth-side">
            <div class="auth-side-mark">P</div>
            <span class="eyebrow eyebrow-light">SET NEW PASSWORD</span>
            <h1>Choose your<br>new password.</h1>
            <p>Enter your email and create a new secure password for your SmartPark account.</p>
            <div class="auth-side-note"><span class="live-pip"></span> Password security · SmartPark</div>
        </div>
        <div class="auth-form-panel">
            <div class="auth-heading">
                <span class="eyebrow">UPDATE CREDENTIALS</span>
                <h2>New password.</h2>
                <p>Ensure it’s at least 8 characters long.</p>
            </div>
            <form method="POST" action="{{ route('password.update') }}" class="form-stack">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <label class="form-field">Email address
                    <input type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required autofocus>
                </label>
                <label class="form-field">New password
                    <input type="password" name="password" autocomplete="new-password" minlength="8" required>
                    <small>At least 8 characters.</small>
                </label>
                <label class="form-field">Confirm new password
                    <input type="password" name="password_confirmation" autocomplete="new-password" required>
                </label>
                <button class="button button-primary button-wide" type="submit">Reset password <span>↗</span></button>
            </form>
            <p class="auth-switch">Never mind? <a href="{{ route('login') }}">Back to log in</a></p>
        </div>
    </div>
</section>
@endsection
