@extends('layouts.app')

@section('title', 'Profile & security')

@section('content')
<section class="page-shell narrow-shell">
    <div class="page-intro">
        <div>
            <div class="eyebrow">ACCOUNT SETTINGS</div>
            <h1>Profile &amp; security<span class="heading-period">.</span></h1>
            <p>Keep your personal information and account credentials up to date.</p>
        </div>
        <span class="intro-icon">⚙</span>
    </div>

    <div class="split-content">
        <!-- Profile Info Panel -->
        <div class="panel">
            <div class="panel-heading">
                <span class="eyebrow">PERSONAL DETAILS</span>
                <h2>Account details.</h2>
                <p>Update your display name and email address.</p>
            </div>

            <form method="POST" action="{{ route('profile.update') }}" class="form-stack">
                @csrf
                @method('PATCH')

                <label class="form-field">Full name
                    <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="100">
                </label>

                <label class="form-field">Email address
                    <input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="255">
                </label>

                <div style="font-size:0.875rem; color:#6b7280; padding:0.5rem 0;">
                    @if($user->hasVerifiedEmail())
                        <span style="color:#059669; font-weight:500;">✓ Email is verified</span>
                    @else
                        <span style="color:#d97706; font-weight:500;">⚠ Email unverified</span>
                        <a href="{{ route('verification.notice') }}" style="color:#4f46e5; margin-left:0.5rem; text-decoration:none;">Verify now ↗</a>
                    @endif
                </div>

                <button class="button button-primary button-wide" type="submit">Save changes <span>↗</span></button>
            </form>
        </div>

        <!-- Change Password Panel -->
        <div class="panel">
            <div class="panel-heading">
                <span class="eyebrow">PASSWORD SECURITY</span>
                <h2>Update password.</h2>
                <p>Ensure your account is using a long, random password to stay secure.</p>
            </div>

            <form method="POST" action="{{ route('profile.password') }}" class="form-stack">
                @csrf
                @method('PUT')

                <label class="form-field">Current password
                    <input type="password" name="current_password" autocomplete="current-password" required>
                </label>

                <label class="form-field">New password
                    <input type="password" name="password" autocomplete="new-password" minlength="8" required>
                    <small>At least 8 characters.</small>
                </label>

                <label class="form-field">Confirm new password
                    <input type="password" name="password_confirmation" autocomplete="new-password" required>
                </label>

                <button class="button button-primary button-wide" type="submit">Update password <span>↗</span></button>
            </form>
        </div>
    </div>
</section>
@endsection
