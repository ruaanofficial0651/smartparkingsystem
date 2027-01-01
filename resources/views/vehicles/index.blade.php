@extends('layouts.app')

@section('title', 'My vehicles')

@section('content')
<section class="page-shell narrow-shell">
    <div class="page-intro"><div><div class="eyebrow">YOUR GARAGE</div><h1>My vehicles<span class="heading-period">.</span></h1><p>Save a vehicle once and select it whenever you reserve a space.</p></div><span class="intro-icon">⌑</span></div>
    <div class="split-content vehicle-layout">
        <div class="panel vehicle-form-card"><div class="panel-heading"><span class="eyebrow">ADD A VEHICLE</span><h2>Bring your car along.</h2><p>Vehicle details appear on your reservation for a smoother arrival.</p></div><form method="POST" action="{{ route('vehicles.store') }}" class="form-stack">@csrf<label class="form-field">Registration number<input type="text" name="registration" value="{{ old('registration') }}" placeholder="WB01AB1234" maxlength="20" required><small>Letters and numbers, without spaces.</small></label><label class="form-field">Vehicle type<select name="type" required><option value="car">Car</option><option value="suv">SUV</option><option value="two_wheeler">Two-wheeler</option><option value="van">Van</option></select></label><div class="form-row"><label class="form-field">Make / model<input type="text" name="model" value="{{ old('model') }}" placeholder="e.g. Honda City"></label><label class="form-field">Color<input type="text" name="color" value="{{ old('color') }}" placeholder="Silver"></label></div><label class="check-field"><input type="checkbox" name="is_ev" value="1"> This is an electric vehicle</label><button class="button button-primary button-wide" type="submit">Save vehicle <span>↗</span></button></form></div>
        <div class="garage-column"><div class="garage-header"><div><span class="eyebrow">SAVED VEHICLES</span><h2>{{ $vehicles->count() }} {{ $vehicles->count() === 1 ? 'vehicle' : 'vehicles' }}</h2></div><span class="garage-count">{{ str_pad((string)$vehicles->count(), 2, '0', STR_PAD_LEFT) }}</span></div>
            @forelse($vehicles as $vehicle)
                <article class="vehicle-card"><div class="vehicle-illustration"><svg viewBox="0 0 64 40" aria-hidden="true"><path d="m9 25 5-11c1-3 3-5 7-5h21c4 0 6 2 8 5l5 11v8H9v-8Z" fill="currentColor" opacity=".2"/><path d="m9 25 5-11c1-3 3-5 7-5h21c4 0 6 2 8 5l5 11v8H9v-8Z" fill="none" stroke="currentColor" stroke-width="2"/><path d="m18 23 4-9h19l5 9H18Z" fill="currentColor" opacity=".18"/><circle cx="18" cy="32" r="4" fill="currentColor"/><circle cx="47" cy="32" r="4" fill="currentColor"/></svg></div><div class="vehicle-copy"><div class="vehicle-registration">{{ $vehicle->registration }}</div><div class="vehicle-subtitle">{{ $vehicle->model ?: ucfirst(str_replace('_', ' ', $vehicle->type)) }} <span>·</span> {{ $vehicle->color ?: ucfirst(str_replace('_', ' ', $vehicle->type)) }}</div><div class="vehicle-tags"><span>{{ ucfirst(str_replace('_', ' ', $vehicle->type)) }}</span>@if($vehicle->is_ev)<span class="ev-tag">⚡ EV</span>@endif</div></div><div style="display:flex; align-items:center; gap:0.35rem;"><a href="{{ route('vehicles.edit', $vehicle) }}" class="icon-button" aria-label="Edit {{ $vehicle->registration }}" style="text-decoration:none; display:inline-flex; align-items:center; justify-content:center; font-size:0.95rem;">✎</a><form method="POST" action="{{ route('vehicles.destroy', $vehicle) }}" onsubmit="return confirm('Remove this vehicle from your garage?')">@csrf @method('DELETE')<button class="icon-button" type="submit" aria-label="Remove {{ $vehicle->registration }}">×</button></form></div></article>
            @empty
                <div class="empty-state small-empty"><span class="empty-icon">⌑</span><h3>Your garage is ready</h3><p>Add your first vehicle to make booking simple.</p></div>
            @endforelse
            <div class="garage-tip"><span>i</span><p>You can store more than one vehicle and choose which one to bring at booking time.</p></div>
        </div>
    </div>
</section>
@endsection
