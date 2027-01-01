@extends('layouts.app')

@section('title', 'My bookings')

@section('content')
<section class="page-shell">
    <div class="page-intro"><div><div class="eyebrow">YOUR PARKING PLANS</div><h1>My bookings<span class="heading-period">.</span></h1><p>Everything you’ve reserved, together in one place.</p></div><a class="button button-outline" href="{{ route('parking.index') }}">Find parking <span>↗</span></a></div>
    @if($bookings->isEmpty())
        <div class="empty-state"><span class="empty-icon">▦</span><h3>No bookings yet</h3><p>Find a space when you need it. We’ll keep all your plans here.</p><a class="button button-primary" href="{{ route('parking.index') }}">Explore parking <span>↗</span></a></div>
    @else
        <div class="booking-list">
            @foreach($bookings as $booking)
                @php($tone = $booking->status === 'confirmed' ? 'blue' : ($booking->status === 'holding' ? 'amber' : ($booking->status === 'checked_in' ? 'green' : ($booking->status === 'completed' ? 'silver' : 'muted'))))
                <a class="booking-row" href="{{ route('bookings.show', $booking) }}"><span class="booking-date"><strong>{{ $booking->starts_at->format('d') }}</strong><small>{{ $booking->starts_at->format('M') }}</small></span><span class="booking-main"><strong>{{ $booking->slot->location->name }}</strong><small>{{ $booking->slot->location->city }} · {{ $booking->slot->code }} · {{ $booking->vehicle->registration }}</small></span><span class="booking-time"><strong>{{ $booking->starts_at->format('g:i A') }}</strong><small>{{ $booking->starts_at->format('D') }}</small></span><span class="status-pill status-{{ $tone }}">{{ str_replace('_', ' ', ucfirst($booking->status)) }}</span><span class="booking-amount">₹{{ number_format((float)$booking->total_amount, 0) }}</span><span class="row-arrow">↗</span></a>
            @endforeach
        </div>
        <div class="pagination-wrap">{{ $bookings->links() }}</div>
    @endif
</section>
@endsection
