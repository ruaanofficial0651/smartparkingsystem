@extends('layouts.app')

@section('title', 'Edit vehicle '.$vehicle->registration)

@section('content')
<section class="page-shell narrow-shell">
    <a class="back-link" href="{{ route('vehicles.index') }}">← Back to my garage</a>

    <div class="page-intro" style="margin-top: 1rem;">
        <div>
            <div class="eyebrow">YOUR GARAGE</div>
            <h1>Edit vehicle<span class="heading-period">.</span></h1>
            <p>Update vehicle details for {{ $vehicle->registration }}.</p>
        </div>
        <span class="intro-icon">⌑</span>
    </div>

    <div class="panel" style="max-width: 640px; margin: 0 auto;">
        <div class="panel-heading">
            <span class="eyebrow">VEHICLE DETAILS</span>
            <h2>{{ $vehicle->registration }}</h2>
            <p>Changes will apply to future reservations with this vehicle.</p>
        </div>

        <form method="POST" action="{{ route('vehicles.update', $vehicle) }}" class="form-stack">
            @csrf
            @method('PATCH')

            <label class="form-field">Registration number
                <input type="text" name="registration" value="{{ old('registration', $vehicle->registration) }}" maxlength="20" required>
                <small>Letters and numbers, without spaces.</small>
            </label>

            <label class="form-field">Vehicle type
                <select name="type" required>
                    <option value="car" @selected(old('type', $vehicle->type) === 'car')>Car</option>
                    <option value="suv" @selected(old('type', $vehicle->type) === 'suv')>SUV</option>
                    <option value="two_wheeler" @selected(old('type', $vehicle->type) === 'two_wheeler')>Two-wheeler</option>
                    <option value="van" @selected(old('type', $vehicle->type) === 'van')>Van</option>
                </select>
            </label>

            <div class="form-row">
                <label class="form-field">Make / model
                    <input type="text" name="model" value="{{ old('model', $vehicle->model) }}" placeholder="e.g. Honda City">
                </label>
                <label class="form-field">Color
                    <input type="text" name="color" value="{{ old('color', $vehicle->color) }}" placeholder="Silver">
                </label>
            </div>

            <label class="check-field">
                <input type="checkbox" name="is_ev" value="1" @checked(old('is_ev', $vehicle->is_ev))>
                This is an electric vehicle
            </label>

            <div style="display:flex; gap:1rem; align-items:center; margin-top:1rem;">
                <button class="button button-primary" type="submit">Update vehicle <span>↗</span></button>
                <a class="button button-outline" href="{{ route('vehicles.index') }}">Cancel</a>
            </div>
        </form>
    </div>
</section>
@endsection
