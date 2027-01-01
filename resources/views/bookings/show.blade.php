@extends('layouts.app')

@section('title', 'Reservation '.$booking->reference)

@section('content')
<section class="page-shell narrow-shell booking-detail-page">
    <a class="back-link" href="{{ route('bookings.index') }}">← Back to my bookings</a>
    <div class="confirmation-banner {{ $booking->status === 'holding' ? 'banner-hold' : 'banner-confirmed' }}">
        <span class="confirmation-symbol">{{ $booking->status === 'holding' ? '◷' : ($booking->status === 'confirmed' ? '✓' : ($booking->status === 'checked_in' ? '🚘' : '·')) }}</span>
        <div>
            <span class="eyebrow">{{ $booking->status === 'holding' ? 'TEMPORARY HOLD' : strtoupper(str_replace('_', ' ', $booking->status)) }}</span>
            <h1>{{ $booking->status === 'holding' ? 'You have a space on hold.' : ($booking->status === 'confirmed' ? 'Parking pass confirmed.' : ($booking->status === 'checked_in' ? 'Currently checked in on site.' : ($booking->status === 'expired' ? 'Your temporary hold expired.' : ($booking->status === 'cancelled' ? 'Reservation cancelled.' : 'This reservation is '.$booking->status.'.')))) }}</h1>
            <p>{{ $booking->status === 'holding' ? 'Complete checkout to confirm your reservation before the timer expires.' : ($booking->status === 'confirmed' ? 'Your arrival QR pass is active and ready for entry.' : ($booking->status === 'checked_in' ? 'Your session is active. Show your pass upon exit.' : ($booking->status === 'cancelled' ? 'This reservation was cancelled.' : 'Search again whenever you need a parking space.'))) }}</p>
        </div>
        @if($booking->status === 'holding')
            <div class="hold-countdown" data-countdown="{{ $booking->hold_expires_at?->toIso8601String() }}">
                <span>HOLD EXPIRES IN</span>
                <strong>05:00</strong>
            </div>
        @endif
    </div>

    <article class="pass-card">
        <div class="pass-top">
            <div>
                <span class="eyebrow">SMARTPARK · DIGITAL PASS</span>
                <h2>{{ $booking->slot->location->name }}</h2>
                <p>{{ $booking->slot->location->address }}</p>
            </div>
            <span class="pass-status status-pill status-{{ $booking->status === 'confirmed' ? 'blue' : ($booking->status === 'checked_in' ? 'green' : ($booking->status === 'holding' ? 'amber' : 'muted')) }}">
                {{ str_replace('_', ' ', ucfirst($booking->status)) }}
            </span>
        </div>

        <div class="pass-divider"><span></span><span></span></div>

        @if($qrSvg)
            <div style="text-align:center; padding:1.25rem 0; background:#f8fafc; border-radius:10px; margin:0.75rem 0; border:1px solid #edf2f7;">
                <div style="display:inline-block; padding:12px; background:#ffffff; border:1px solid #e2e8f0; border-radius:12px; box-shadow:0 4px 16px rgba(0,0,0,0.06);">
                    {!! $qrSvg !!}
                </div>
                <div style="margin-top:0.75rem;">
                    <span style="font-size:0.78rem; font-weight:700; color:#0f172a; letter-spacing:0.04em;">DIGITAL QR PARKING PASS</span>
                    <p style="font-size:0.75rem; color:#64748b; margin:0.2rem 0 0;">Scan at facility entrance for immediate check-in</p>
                </div>
            </div>
        @endif

        <div class="pass-details">
            <div>
                <span>BOOKING REFERENCE</span>
                <strong class="reference-value">{{ $booking->reference }}</strong>
            </div>
            <div>
                <span>PARKING SPACE</span>
                <strong>{{ $booking->slot->code }} <small>· {{ $booking->slot->floor }}</small></strong>
            </div>
            <div>
                <span>VEHICLE</span>
                <strong>{{ $booking->vehicle->registration }}</strong>
                <small>{{ $booking->vehicle->model ?: ucfirst($booking->vehicle->type) }}</small>
            </div>
            <div>
                <span>ARRIVAL</span>
                <strong>{{ $booking->starts_at->format('D, M j') }}</strong>
                <small>{{ $booking->starts_at->format('g:i A') }}</small>
            </div>
            <div>
                <span>DEPARTURE</span>
                <strong>{{ $booking->ends_at->format('g:i A') }}</strong>
                <small>{{ $booking->starts_at->diffInHours($booking->ends_at) }} hour stay</small>
            </div>
            <div>
                <span>TOTAL AMOUNT</span>
                <strong class="pass-amount">₹{{ number_format((float)$booking->total_amount, 2) }}</strong>
                <small>
                    @if($booking->payment_status === 'paid')
                        Paid via {{ ucfirst(str_replace('_', ' ', $booking->payment_method ?? 'Online')) }}
                        @if($booking->transaction_id)<br><span style="font-size:0.7rem; color:#64748b;">Ref: {{ $booking->transaction_id }}</span>@endif
                    @elseif($booking->payment_status === 'refunded' || $booking->payment_status === 'partially_refunded')
                        Refunded: ₹{{ number_format((float)$booking->refund_amount, 2) }}
                    @else
                        Payment: {{ ucfirst($booking->payment_status) }}
                    @endif
                </small>
            </div>

            @if($booking->overstay_amount > 0)
                <div style="grid-column: 1 / -1; background:#fffbeb; border:1px solid #fef3c7; border-radius:6px; padding:0.6rem 0.8rem; font-size:0.85rem; color:#92400e;">
                    <strong>Overstay Charge:</strong> Stay exceeded reservation by {{ $booking->overstay_minutes }} minutes. Additional fee of ₹{{ number_format((float)$booking->overstay_amount, 2) }} included in total.
                </div>
            @endif

            @if($booking->refund_amount > 0)
                <div style="grid-column: 1 / -1; background:#ecfdf5; border:1px solid #d1fae5; border-radius:6px; padding:0.6rem 0.8rem; font-size:0.85rem; color:#065f46;">
                    <strong>Refund Processed:</strong> ₹{{ number_format((float)$booking->refund_amount, 2) }} credited under cancellation policy.
                </div>
            @endif
        </div>

        <div class="pass-foot">
            <span><i class="legend-dot {{ $booking->status === 'confirmed' ? 'available' : ($booking->status === 'checked_in' ? 'occupied' : 'reserved') }}"></i>{{ $booking->status === 'checked_in' ? 'On site · Show on exit' : ($booking->status === 'confirmed' ? 'Keep QR pass ready at gate' : 'Status: '.ucfirst($booking->status)) }}</span>
            <span>PAYMENT · {{ strtoupper($booking->payment_status) }}</span>
        </div>
    </article>

    <!-- Payment & Confirmation Panel for Holds -->
    @if($booking->status === 'holding' && $booking->hold_expires_at?->isFuture())
        <div class="panel" style="margin-top:1.5rem; background:white; border:1px solid #e2e8f0; border-radius:12px; padding:1.5rem;">
            <div class="panel-heading" style="margin-bottom:1rem;">
                <span class="eyebrow">ONLINE CHECKOUT</span>
                <h2>Complete Your Reservation</h2>
                <p>Select your payment method below to confirm slot {{ $booking->slot->code }} before your 5-minute hold expires.</p>
            </div>

            <form method="POST" action="{{ route('bookings.pay', $booking) }}" class="form-stack">
                @csrf
                <div style="display:flex; flex-direction:column; gap:0.75rem; margin-bottom:1rem;">
                    <label style="display:flex; align-items:center; gap:0.75rem; padding:0.85rem 1rem; border:1px solid #cbd5e1; border-radius:8px; cursor:pointer;">
                        <input type="radio" name="payment_method" value="sandbox_upi" checked>
                        <div>
                            <strong>UPI (Google Pay / PhonePe / Paytm)</strong>
                            <small style="display:block; color:#64748b;">Instant online payment simulation</small>
                        </div>
                    </label>

                    <label style="display:flex; align-items:center; gap:0.75rem; padding:0.85rem 1rem; border:1px solid #cbd5e1; border-radius:8px; cursor:pointer;">
                        <input type="radio" name="payment_method" value="sandbox_card">
                        <div>
                            <strong>Credit / Debit Card</strong>
                            <small style="display:block; color:#64748b;">Simulated card payment (no real charges)</small>
                        </div>
                    </label>

                    <label style="display:flex; align-items:center; gap:0.75rem; padding:0.85rem 1rem; border:1px solid #cbd5e1; border-radius:8px; cursor:pointer;">
                        <input type="radio" name="payment_method" value="pay_at_facility">
                        <div>
                            <strong>Pay on Arrival at Facility (Cash / Counter)</strong>
                            <small style="display:block; color:#64748b;">Pay at parking entrance gate</small>
                        </div>
                    </label>
                </div>

                <label class="check-field" style="font-size:0.82rem; color:#64748b; margin-bottom:1rem;">
                    <input type="checkbox" name="simulate_failure" value="1">
                    Simulate payment decline / failure (for test evaluation)
                </label>

                <button class="button button-primary button-wide" type="submit" style="font-size:1rem; height:46px;">
                    Pay ₹{{ number_format((float)$booking->total_amount, 2) }} &amp; Confirm Booking <span>↗</span>
                </button>
            </form>
        </div>
    @endif

    <div class="detail-actions" style="margin-top:1.5rem;">
        @if(in_array($booking->status, ['holding', 'confirmed'], true) && $booking->starts_at->isFuture())
            <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Cancel this reservation? Depending on arrival time, cancellation policy applies: >2h: 100% refund, 1-2h: 50% refund, <1h: no refund.')">
                @csrf
                <button class="button button-text-danger" type="submit">Cancel reservation</button>
            </form>
        @endif
        <a class="button button-outline" href="{{ route('parking.index') }}">Find another space</a>
    </div>

    <div style="font-size:0.78rem; color:#64748b; margin:1rem 0; text-align:center;">
        <strong>Cancellation Policy:</strong> > 2 hours before arrival: 100% refund · 1–2 hours before arrival: 50% refund · &lt; 1 hour before arrival: No refund.
    </div>

    <div class="notice-line">
        <span>✓</span>
        <p>Show your digital QR pass at the entrance. Staff verify your booking, slot, and vehicle with a quick scan for contactless entry.</p>
    </div>
</section>
@endsection
