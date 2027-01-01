@extends('layouts.app')

@section('title', 'Find a parking spot')

@push('head')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
@endpush

@section('content')
<section class="hero-wrap">
    <div class="hero">
        <div class="hero-copy">
            <div class="eyebrow eyebrow-light"><span class="pulse-dot"></span> PARKING, WITHOUT THE GUESSWORK</div>
            <h1>Arrive with<br><em>room to spare.</em></h1>
            <p>Find a space that’s ready when you are. Choose a location, reserve your slot, and get on with your day.</p>
            <div class="hero-proof"><div class="proof-avatars"><span>R</span><span>A</span><span>M</span></div><span>Trusted by drivers across the city</span><span class="proof-divider"></span><span class="proof-stars">★★★★★</span><span>4.8 / 5</span></div>
        </div>
        <div class="hero-art" aria-hidden="true">
            <div class="orbit orbit-one"></div><div class="orbit orbit-two"></div><div class="art-label"><span class="live-pip"></span> LIVE MAP <span class="art-label-muted">· KOLKATA, WEST BENGAL</span></div>
            <div class="mini-map">
                <div class="map-road road-h"></div><div class="map-road road-v"></div><div class="map-lot">
                    <div class="map-row"><span class="map-slot"></span><span class="map-slot occupied"></span><span class="map-slot"></span><span class="map-slot"></span></div>
                    <div class="map-row"><span class="map-slot reserved"></span><span class="map-slot"></span><span class="map-slot occupied"></span><span class="map-slot"></span></div>
                    <div class="map-row"><span class="map-slot"></span><span class="map-slot"></span><span class="map-slot"></span><span class="map-slot reserved"></span></div>
                    <div class="map-row"><span class="map-slot"></span><span class="map-slot occupied"></span><span class="map-slot"></span><span class="map-slot"></span></div>
                </div>
                <div class="map-pin"><span>⌖</span><small>Kolkata</small></div>
            </div>
            <div class="art-bottom"><span class="art-ring">P</span><span><strong>Space found.</strong><small>Your next stop is closer.</small></span><span class="art-arrow">↗</span></div>
        </div>
        <div class="hero-grain"></div>
    </div>
</section>

<section class="search-section" aria-label="Search parking">
    <form method="GET" action="{{ route('parking.index') }}" class="search-card">
        <label class="search-field search-location"><span class="field-icon">⌖</span><span class="field-content"><span class="field-label">Where are you going?</span><input name="location" value="{{ $search }}" placeholder="City, area or destination" autocomplete="off"></span></label>
        <label class="search-field"><span class="field-icon">▦</span><span class="field-content"><span class="field-label">Parking date</span><input type="date" name="date" min="{{ now()->format('Y-m-d') }}" value="{{ $date }}" required></span></label>
        <label class="search-field"><span class="field-icon">◷</span><span class="field-content"><span class="field-label">Arrival time</span><input type="time" name="time" value="{{ $time }}" required></span></label>
        <label class="search-field"><span class="field-icon">⌛</span><span class="field-content"><span class="field-label">Duration</span><select name="duration">@foreach(range(1, 12) as $hours)<option value="{{ $hours }}" @selected((int)$duration === $hours)>{{ $hours }} {{ $hours === 1 ? 'hour' : 'hours' }}</option>@endforeach</select></span></label>
        <button class="button button-primary search-submit" type="submit"><span>Search spaces</span><span class="button-arrow">↗</span></button>
    </form>
    <div class="search-assurance"><span class="assurance-check">✓</span> No booking fee <span class="assurance-dot">·</span> Hold a space for 5 minutes <span class="assurance-dot">·</span> Pay at the facility</div>
</section>

<section class="results-section" data-live-availability data-availability-url="{{ route('parking.availability', ['location' => $search, 'date' => $date, 'time' => $time, 'duration' => $duration]) }}">
    <div class="section-heading">
        <div><div class="eyebrow">HANDPICKED FOR YOUR ROUTE</div><h2>Good places to park<span class="heading-period">.</span></h2><p class="section-subtitle">{{ $startsAt->format('D, M j') }} <span>·</span> {{ $startsAt->format('g:i A') }} — {{ $endsAt->format('g:i A') }}</p></div>
        <div class="live-indicator"><span class="live-pip"></span><span>Live availability</span><span class="live-spark">↻</span></div>
    </div>

    @if($locations->isNotEmpty())
        <section class="parking-map-panel" aria-labelledby="parking-map-title">
            <div class="parking-map-heading">
                <div>
                    <div class="eyebrow">PARKING, AT A GLANCE</div>
                    <h3 id="parking-map-title">Explore locations on the map</h3>
                    <p>Select a marker to see the facility and jump to its available spaces.</p>
                </div>
                <button class="button button-outline parking-map-locate" type="button" data-map-locate>◎ <span>Use my location</span></button>
            </div>
            <div id="parking-location-map" class="parking-location-map" role="region" aria-label="Map of parking facilities"></div>
            <p class="parking-map-attribution">Map data © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap contributors</a></p>
        </section>
    @endif

    @if($locations->isEmpty())
        <div class="empty-state"><span class="empty-icon">⌖</span><h3>No locations found just yet</h3><p>Try another city or area. We’re adding more places all the time.</p><a class="button button-outline" href="{{ route('parking.index') }}">Clear search</a></div>
    @else
        <div class="parking-list">
            @foreach($locations as $location)
                <article class="parking-card" data-location-id="{{ $location->id }}" data-map-lat="{{ $location->latitude }}" data-map-lng="{{ $location->longitude }}" data-map-name="{{ $location->name }}" data-map-address="{{ $location->address }}" data-map-rate="{{ number_format((float) $location->hourly_rate, 0) }}">
                    <div class="parking-info">
                        <div class="venue-visual venue-{{ $loop->index % 3 }}"><span class="venue-grid"></span><span class="venue-monogram">{{ strtoupper(mb_substr($location->name, 0, 1)) }}</span><span class="venue-tag">{{ $location->city }}</span><span class="venue-corner">SMART<br>PARK</span></div>
                        <div class="venue-meta">
                            <div class="venue-kicker">{{ $location->city }} <span>·</span> {{ $location->opens_at ? substr($location->opens_at, 0, 5) : '06:00' }}–{{ $location->closes_at ? substr($location->closes_at, 0, 5) : '23:00' }}</div>
                            <h3>{{ $location->name }}</h3>
                            <p class="venue-address"><span>⌖</span> {{ $location->address }}</p>
                            <p class="venue-description">{{ $location->description }}</p>
                            <div class="venue-rating"><span class="rating-star">★</span> <strong>{{ number_format((float)$location->rating, 1) }}</strong><span class="rating-count">· verified facility</span></div>
                        </div>
                        <div class="venue-price"><span class="price-label">FROM</span><strong>₹{{ number_format((float)$location->hourly_rate, 0) }}<small>/hr</small></strong><span class="price-note">Pay at the facility</span></div>
                    </div>
                    <div class="slots-area">
                        <div class="slots-heading"><div><span class="slots-title">Choose your space</span><span class="slot-floor">Ground &amp; level 1</span></div><div class="slot-count"><strong data-available-count>{{ $location->available_count }}</strong> spaces free <span class="slot-total">of {{ $location->slots->count() }}</span></div></div>
                        @auth
                            @if($vehicles->isNotEmpty())
                                <label class="vehicle-picker">YOUR VEHICLE <select class="selected-vehicle" data-vehicle-picker="{{ $location->id }}">@foreach($vehicles as $vehicle)<option value="{{ $vehicle->id }}">{{ $vehicle->registration }} · {{ $vehicle->model ?: ucfirst(str_replace('_', ' ', $vehicle->type)) }}</option>@endforeach</select></label>
                            @else
                                <div class="vehicle-needed">Add a vehicle before booking. <a href="{{ route('vehicles.index') }}">Add vehicle ↗</a></div>
                            @endif
                        @endauth
                        <div class="slot-grid" aria-label="Parking slots for {{ $location->name }}">
                            @foreach($location->slots as $slot)
                                @php($state = $slot->live_state)
                                <div class="slot-tile is-{{ $state }}" data-slot-id="{{ $slot->id }}" data-slot-state="{{ $state }}" title="{{ $slot->code }} · {{ ucfirst($state) }}">
                                    <span class="slot-mark" aria-hidden="true">{{ $state === 'available' ? 'P' : ($state === 'occupied' ? '×' : (in_array($state, ['maintenance', 'blocked'], true) ? '—' : '•')) }}</span>
                                    <span class="slot-code">{{ $slot->code }}</span>
                                    @if($slot->is_ev)<span class="slot-badge badge-ev">⚡ EV</span>@elseif($slot->slot_type === 'accessible')<span class="slot-badge badge-accessible">♿</span>@elseif($slot->slot_type === 'vip')<span class="slot-badge badge-vip">★ VIP</span>@endif
                                    @auth
                                        @if($vehicles->isNotEmpty())
                                            <form method="POST" action="{{ route('bookings.hold') }}" class="slot-booking-form">
                                                @csrf
                                                <input type="hidden" name="parking_slot_id" value="{{ $slot->id }}">
                                                <input type="hidden" name="vehicle_id" value="{{ $vehicles->first()->id }}" data-slot-vehicle>
                                                <input type="hidden" name="starts_at" value="{{ $startsAt->format('Y-m-d\TH:i') }}">
                                                <input type="hidden" name="duration" value="{{ $duration }}">
                                                <button class="slot-action" type="submit" aria-label="Hold {{ $slot->code }}" @disabled($state !== 'available')>Select</button>
                                            </form>
                                        @else
                                            <a class="slot-action slot-action-link" data-slot-action href="{{ route('vehicles.index') }}" @if($state !== 'available') hidden @endif>Add car</a>
                                        @endif
                                    @else
                                        <a class="slot-action slot-action-link" data-slot-action href="{{ route('login') }}" @if($state !== 'available') hidden @endif>Sign in</a>
                                    @endauth
                                    <span class="slot-state-label" @if($state === 'available') hidden @endif>{{ ucfirst($state) }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="slot-legend"><span><i class="legend-dot available"></i>Available</span><span><i class="legend-dot reserved"></i>Reserved</span><span><i class="legend-dot occupied"></i>Occupied</span><span><i class="legend-dot maintenance"></i>Maintenance</span><span><i class="legend-dot blocked"></i>Blocked</span></div>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
    <div class="results-footnote"><span class="info-mark">i</span> Availability refreshes automatically every few seconds. A selected space is held for five minutes.</div>
</section>

<section class="trust-strip"><div><span class="trust-icon">◷</span><span><strong>Five-minute hold</strong><small>Time to confirm your plans.</small></span></div><div><span class="trust-icon">⌑</span><span><strong>Clear slot layout</strong><small>Know exactly where you’re going.</small></span></div><div><span class="trust-icon">✓</span><span><strong>Pay on arrival</strong><small>No payment details needed today.</small></span></div><div><span class="trust-icon">⌘</span><span><strong>Always in sync</strong><small>Availability updates in real time.</small></span></div></section>
@endsection
