@extends('layouts.app')

@section('title', 'Verify your email')

@section('content')
<section class="auth-wrap">
    <div class="auth-card">
        <div class="auth-side">
            <div class="auth-side-mark">✉</div>
            <span class="eyebrow eyebrow-light">EMAIL CONFIRMATION</span>
            <h1>Check your<br>inbox.</h1>
            <p>Thanks for signing up! Before getting started, could you verify your email address by clicking the link we emailed you?</p>
            <div class="auth-side-note"><span class="live-pip"></span> One-click verification</div>
        </div>
        <div class="auth-form-panel">
            <div class="auth-heading">
                <span class="eyebrow">VERIFICATION REQUIRED</span>
                <h2>Verify your email.</h2>
                <p>If you didn't receive the email, we can gladly send you another.</p>
            </div>
            @if(session('status') === 'verification-link-sent')
                <div class="flash flash-success" role="status" style="margin-bottom: 1rem;">
                    A new verification link has been sent to the email address you provided during registration.
                </div>
            @endif
            <div style="display:flex; flex-direction:column; gap:1rem;">
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button class="button button-primary button-wide" type="submit">Resend verification email <span>↗</span></button>
                </form>
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <a href="{{ route('profile.edit') }}" style="font-size:0.875rem; color:#4f46e5; text-decoration:none;">Edit profile</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="button-quiet" style="font-size:0.875rem;">Log out</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
