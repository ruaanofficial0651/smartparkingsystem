@extends('layouts.app')

@section('title', 'Forgot password')

@section('content')
<section class="auth-wrap">
    <div class="auth-card">
        <div class="auth-side">
            <div class="auth-side-mark">P</div>
            <span class="eyebrow eyebrow-light">PASSWORD RECOVERY</span>
            <h1>Reset your<br>password.</h1>
            <p>Forgot your password? No problem. Provide your email address and we will email you a password reset link.</p>
            <div class="auth-side-note"><span class="live-pip"></span> Secure reset · SmartPark</div>
        </div>
        <div class="auth-form-panel">
            <div class="auth-heading">
                <span class="eyebrow">RECOVER ACCESS</span>
                <h2>Request reset link.</h2>
                <p>We’ll send instructions to your inbox.</p>
            </div>
            @if(session('status'))
                <div class="flash flash-success" role="status" style="margin-bottom: 1rem;">
                    {{ session('status') }}
                </div>
            @endif
            <form method="POST" action="{{ route('password.email') }}" class="form-stack">
                @csrf
                <label class="form-field">Email address
                    <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
                </label>
                <button class="button button-primary button-wide" type="submit">Email password reset link <span>↗</span></button>
            </form>
            <p class="auth-switch">Remember your password? <a href="{{ route('login') }}">Back to log in</a></p>
        </div>
    </div>
</section>
@endsection
