@extends('layouts.app')

@section('title', 'Operations dashboard')

@section('content')
<section class="admin-shell" data-live-availability data-availability-url="{{ route('parking.availability', ['date' => now()->format('Y-m-d'), 'time' => now()->format('H:i'), 'duration' => 1]) }}">
    <div class="admin-titlebar">
        <div>
            <div class="eyebrow">SMARTPARK OPERATIONS</div>
            <h1>Good day, {{ auth()->user()->name }}<span class="heading-period">.</span></h1>
            <p>
                Role: <strong>{{ ucfirst(auth()->user()->role) }}</strong>
                @if(auth()->user()->assignedLocation)
                    · Assigned facility: <strong>{{ auth()->user()->assignedLocation->name }}</strong>
                @elseif(auth()->user()->isSuperAdmin())
                    · Super Admin (All facilities)
                @endif
            </p>
        </div>
        <div class="admin-title-actions">
            <div class="live-indicator"><span class="live-pip"></span> Live dashboard</div>
            <span class="admin-date">{{ now()->format('D, M j · g:i A') }}</span>
        </div>
    </div>

    <div class="metric-grid">
        <article class="metric-card metric-primary">
            <div class="metric-label">TOTAL SPACES <span class="metric-icon">▦</span></div>
            <div class="metric-value">{{ number_format($totalSlots) }}</div>
            <div class="metric-foot"><span class="metric-dot"></span>{{ $selectedLocation?->name ?? 'Facility' }}</div>
            <div class="metric-watermark">P</div>
        </article>
        <article class="metric-card">
            <div class="metric-label">OCCUPIED NOW <span class="metric-icon">×</span></div>
            <div class="metric-value">{{ str_pad((string)$occupiedCount, 2, '0', STR_PAD_LEFT) }}</div>
            <div class="metric-foot"><span class="metric-indicator occupied-indicator"></span>Checked in on site</div>
            <div class="metric-mini-bar"><span style="width: {{ $totalSlots ? min(100, round($occupiedCount / $totalSlots * 100)) : 0 }}%"></span></div>
        </article>
        <article class="metric-card">
            <div class="metric-label">ACTIVE HOLDS <span class="metric-icon">◷</span></div>
            <div class="metric-value">{{ str_pad((string)$heldCount, 2, '0', STR_PAD_LEFT) }}</div>
            <div class="metric-foot"><span class="metric-indicator hold-indicator"></span>Temporary holds</div>
            <div class="metric-mini-bar hold-bar"><span style="width: {{ $totalSlots ? min(100, round($heldCount / $totalSlots * 100)) : 0 }}%"></span></div>
        </article>
        <article class="metric-card">
            <div class="metric-label">CLOSED / BLOCKED <span class="metric-icon">⌁</span></div>
            <div class="metric-value">{{ str_pad((string)($maintenanceCount + $blockedCount), 2, '0', STR_PAD_LEFT) }}</div>
            <div class="metric-foot"><span class="metric-indicator maintenance-indicator"></span>{{ $maintenanceCount }} maint · {{ $blockedCount }} blocked</div>
            <div class="metric-mini-bar maintenance-bar"><span style="width: {{ $totalSlots ? min(100, round(($maintenanceCount + $blockedCount) / $totalSlots * 100)) : 0 }}%"></span></div>
        </article>
    </div>

    <div class="metric-grid" style="grid-template-columns: repeat(4, 1fr); margin-top: -2px; margin-bottom: 14px;">
        <article class="metric-card" style="min-height: 90px; padding: 12px 16px;">
            <div class="metric-label">OCCUPANCY RATE <span class="metric-icon">%</span></div>
            <div class="metric-value" style="font-size: 22px; margin-top: 6px;">{{ $analytics['occupancy_rate'] ?? 0 }}%</div>
            <div class="metric-foot"><span class="metric-indicator" style="background:#2563eb;"></span>Live capacity utilization</div>
        </article>
        <article class="metric-card" style="min-height: 90px; padding: 12px 16px;">
            <div class="metric-label">TODAY'S REVENUE <span class="metric-icon">₹</span></div>
            <div class="metric-value" style="font-size: 22px; margin-top: 6px;">₹{{ number_format($analytics['today_revenue'] ?? 0, 2) }}</div>
            <div class="metric-foot"><span class="metric-indicator" style="background:#16a34a;"></span>Total: ₹{{ number_format($analytics['total_revenue'] ?? 0, 2) }}</div>
        </article>
        <article class="metric-card" style="min-height: 90px; padding: 12px 16px;">
            <div class="metric-label">CANCELLATION RATE <span class="metric-icon">⊘</span></div>
            <div class="metric-value" style="font-size: 22px; margin-top: 6px;">{{ $analytics['cancellation_rate'] ?? 0 }}%</div>
            <div class="metric-foot"><span class="metric-indicator" style="background:#d97706;"></span>Facility benchmark</div>
        </article>
        <article class="metric-card" style="min-height: 90px; padding: 12px 16px;">
            <div class="metric-label">PEAK ARRIVAL HOUR <span class="metric-icon">◷</span></div>
            <div class="metric-value" style="font-size: 22px; margin-top: 6px;">{{ $analytics['peak_hour'] ?? 'N/A' }}</div>
            <div class="metric-foot"><span class="metric-indicator" style="background:#8b5cf6;"></span>Avg stay: {{ $analytics['average_duration_hours'] ?? 2 }}h</div>
        </article>
    </div>

    <div class="admin-main-grid">
        <article class="admin-panel live-panel">
            <div class="panel-topline">
                <div>
                    <span class="eyebrow">LIVE PARKING STATUS</span>
                    <h2>{{ $selectedLocation?->name ?? 'Parking layout' }}</h2>
                    <p>Real-time slot states and controls.</p>
                </div>
                <div class="facility-tools">
                    @if(auth()->user()->isSuperAdmin())
                        <label class="location-select">
                            <span>FACILITY</span>
                            <select onchange="window.location.href='{{ route('admin.dashboard') }}?location='+this.value">
                                @foreach($locations as $location)
                                    <option value="{{ $location->id }}" @selected($selectedLocation?->id === $location->id)>{{ $location->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <details class="facility-create">
                            <summary class="button button-outline button-small">+ Add facility</summary>
                            <form method="POST" action="{{ route('admin.locations.store') }}" class="facility-form">
                                @csrf
                                <label class="form-field">Facility name<input name="name" required maxlength="100" placeholder="Westside Plaza"></label>
                                <label class="form-field">City<input name="city" required maxlength="80" placeholder="Kolkata, West Bengal"></label>
                                <label class="form-field">Street address<input name="address" required maxlength="180" placeholder="Area and street"></label>
                                <div class="form-row">
                                    <label class="form-field">Rate per hour<input name="hourly_rate" type="number" min="1" max="500" step="1" value="40" required></label>
                                    <label class="form-field">Number of slots<input name="capacity" type="number" min="8" max="80" value="24" required></label>
                                </div>
                                <button class="button button-primary button-wide" type="submit">Create facility <span>↗</span></button>
                            </form>
                        </details>
                    @else
                        <div class="location-select">
                            <span>ASSIGNED FACILITY</span>
                            <strong>{{ $selectedLocation?->name }}</strong>
                        </div>
                    @endif

                    @if($selectedLocation && auth()->user()->canManageLocation($selectedLocation))
                        <details class="facility-create">
                            <summary class="button button-outline button-small">+ Add slot</summary>
                            <form method="POST" action="{{ route('admin.slots.store') }}" class="facility-form">
                                @csrf
                                <input type="hidden" name="parking_location_id" value="{{ $selectedLocation->id }}">
                                <label class="form-field">Slot code<input name="code" required maxlength="20" placeholder="e.g. B01"></label>
                                <div class="form-row">
                                    <label class="form-field">Floor<input name="floor" value="Ground" required maxlength="30"></label>
                                    <label class="form-field">Zone<input name="zone" value="General" required maxlength="30"></label>
                                </div>
                                <div class="form-row">
                                    <label class="form-field">Vehicle
                                        <select name="vehicle_type">
                                            <option value="any">Any</option>
                                            <option value="car">Car</option>
                                            <option value="suv">SUV</option>
                                            <option value="two_wheeler">Two-wheeler</option>
                                            <option value="van">Van</option>
                                        </select>
                                    </label>
                                    <label class="form-field">Slot type
                                        <select name="slot_type">
                                            <option value="regular">Regular</option>
                                            <option value="ev">EV Charging</option>
                                            <option value="accessible">Accessible</option>
                                            <option value="vip">VIP</option>
                                            <option value="two_wheeler">Two-wheeler</option>
                                            <option value="large_vehicle">Large vehicle</option>
                                        </select>
                                    </label>
                                </div>
                                <label class="check-field" style="margin-top:4px;">
                                    <input type="checkbox" name="is_ev" value="1"> Electric Vehicle (EV)
                                </label>
                                <button class="button button-primary button-wide" type="submit">Create slot <span>↗</span></button>
                            </form>
                        </details>
                    @endif
                </div>
            </div>

            @if($selectedLocation)
                <div class="map-enter">ENTRANCE <span>↓</span></div>
                <div class="admin-slot-grid">
                    @foreach($selectedLocation->slots->sortBy('code') as $slot)
                        @php($state = in_array($slot->id, $occupiedSlotIds, true) ? 'occupied' : (in_array($slot->id, $heldSlotIds, true) || in_array($slot->id, $reservedSlotIds, true) ? 'reserved' : $slot->status))
                        <div class="admin-slot is-{{ $state }}" data-slot-id="{{ $slot->id }}" data-slot-state="{{ $state }}">
                            <span class="admin-slot-dot {{ $state }}"></span>
                            <strong>{{ $slot->code }}</strong>
                            <small>{{ $state === 'occupied' ? 'On site' : ($state === 'reserved' ? 'Reserved' : ($state === 'maintenance' ? 'Closed' : ($state === 'blocked' ? 'Blocked' : ucfirst($slot->zone)))) }}</small>
                            @if($slot->is_ev)
                                <span class="slot-badge badge-ev">⚡ EV</span>
                            @elseif($slot->slot_type === 'accessible')
                                <span class="slot-badge badge-accessible">♿</span>
                            @elseif($slot->slot_type === 'vip')
                                <span class="slot-badge badge-vip">★ VIP</span>
                            @endif

                            <form method="POST" action="{{ route('admin.slots.update', $slot) }}" style="margin-top:4px;">
                                @csrf
                                @method('PATCH')
                                <select name="status" onchange="this.form.submit()" style="font-size:0.68rem; padding:1px 3px; border-radius:3px; border:1px solid #cbd5e1; background:white; cursor:pointer;" @disabled(in_array($state, ['occupied', 'reserved'], true))>
                                    <option value="available" @selected($slot->status === 'available')>Open</option>
                                    <option value="maintenance" @selected($slot->status === 'maintenance')>Maint</option>
                                    <option value="blocked" @selected($slot->status === 'blocked')>Block</option>
                                </select>
                            </form>
                        </div>
                    @endforeach
                </div>
                <div class="map-exit">EXIT <span>→</span></div>
            @else
                <div class="empty-state small-empty"><h3>No facility configured</h3><p>Add locations to start monitoring spaces.</p></div>
            @endif

            <div class="slot-legend admin-legend">
                <span><i class="legend-dot available"></i>Available</span>
                <span><i class="legend-dot reserved"></i>Reserved</span>
                <span><i class="legend-dot occupied"></i>Occupied</span>
                <span><i class="legend-dot maintenance"></i>Maintenance</span>
                <span><i class="legend-dot blocked"></i>Blocked</span>
            </div>
        </article>

        <article class="admin-panel activity-panel">
            <div class="panel-topline">
                <div>
                    <span class="eyebrow">FACILITY ANALYTICS</span>
                    <h2>Parking activity & trends</h2>
                    <p>Live metrics across {{ $selectedLocation?->name ?? 'facilities' }}.</p>
                </div>
                <span class="activity-icon">⌁</span>
            </div>
            <div class="activity-total">
                <strong>{{ $analytics['today_bookings_count'] ?? $todayBookings }}</strong>
                <span>bookings today</span>
                <span class="activity-trend">{{ $analytics['occupancy_rate'] ?? 0 }}% occupancy</span>
            </div>
            <?php
                $dailyTrend = $analytics['daily_trend'] ?? [];
                $maxVal = max(1, (int) ($analytics['max_daily_bookings'] ?? 1));
                $dailyCount = count($dailyTrend);
                $points = [];
                foreach ($dailyTrend as $idx => $d) {
                    $x = $dailyCount > 1 ? round(($idx / ($dailyCount - 1)) * 440) : 220;
                    $y = round(124 - (($d['count'] / $maxVal) * 96));
                    $points[] = ['x' => $x, 'y' => $y, 'day' => $d['day'], 'count' => $d['count'], 'date' => $d['date']];
                }
                $linePoints = array_map(fn ($p) => "{$p['x']},{$p['y']}", $points);
                $linePath = count($points) > 0 ? 'M'.implode(' L', $linePoints) : 'M0,124 L440,124';
                $areaPath = count($points) > 0 ? 'M0,148 L'.implode(' L', $linePoints).' L440,148 Z' : 'M0,148 L440,148 Z';
            ?>
            <div class="activity-chart">
                <div class="chart-y-labels">
                    <span>{{ $maxVal }}</span>
                    <span>{{ round($maxVal * 0.66) }}</span>
                    <span>{{ round($maxVal * 0.33) }}</span>
                    <span>0</span>
                </div>
                <svg viewBox="0 0 440 148" preserveAspectRatio="none" aria-label="7-day facility booking trend">
                    <defs>
                        <linearGradient id="areaFill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#6da2dd" stop-opacity=".23"/>
                            <stop offset="1" stop-color="#6da2dd" stop-opacity="0"/>
                        </linearGradient>
                    </defs>
                    <path d="{{ $areaPath }}" fill="url(#areaFill)"/>
                    <path d="{{ $linePath }}" fill="none" stroke="#568cc4" stroke-width="2.5" vector-effect="non-scaling-stroke"/>
                    @foreach($points as $pt)
                        <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="3.5" fill="#fff" stroke="#568cc4" stroke-width="2" vector-effect="non-scaling-stroke"/>
                    @endforeach
                </svg>
                <div class="chart-grid-lines"><i></i><i></i><i></i><i></i></div>
                <div class="chart-x-labels">
                    @foreach($dailyTrend as $d)
                        <span title="{{ $d['date'] }}: {{ $d['count'] }} bookings">{{ $d['day'] }}</span>
                    @endforeach
                </div>
            </div>
            <div class="activity-note">
                <span class="note-icon">✓</span>
                <span>Peak arrival: <strong>{{ $analytics['peak_hour'] ?? 'N/A' }}</strong> · Avg stay: <strong>{{ $analytics['average_duration_hours'] ?? 2 }}h</strong> · Rev today: <strong>₹{{ number_format($analytics['today_revenue'] ?? 0, 2) }}</strong> (Total: ₹{{ number_format($analytics['total_revenue'] ?? 0, 2) }})</span>
            </div>
        </article>
    </div>

    <article class="admin-panel recent-panel" id="recent-bookings">
        <div class="panel-topline">
            <div>
                <span class="eyebrow">THE LATEST</span>
                <h2>Recent bookings</h2>
            </div>
            <a class="text-link" href="{{ route('admin.dashboard') }}#recent-bookings">View activity <span>↗</span></a>
        </div>
        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>REFERENCE</th>
                        <th>DRIVER</th>
                        <th>FACILITY / SLOT</th>
                        <th>ARRIVAL</th>
                        <th>STATUS</th>
                        <th>SESSION</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentBookings as $booking)
                        <tr>
                            <td><strong class="table-reference">{{ $booking->reference }}</strong></td>
                            <td>
                                <span class="driver-cell">
                                    <span class="table-avatar">{{ mb_substr($booking->user->name, 0, 1) }}</span>
                                    {{ $booking->user->name }}
                                </span>
                                <small class="table-subline">{{ $booking->vehicle->registration }}</small>
                            </td>
                            <td>
                                <strong>{{ $booking->slot->location->name }}</strong>
                                <small class="table-subline">{{ $booking->slot->code }} · {{ $booking->slot->floor }}</small>
                            </td>
                            <td>{{ $booking->starts_at->format('M j, g:i A') }}</td>
                            <td>
                                <span class="status-pill status-{{ $booking->status === 'checked_in' ? 'green' : ($booking->status === 'confirmed' ? 'blue' : ($booking->status === 'holding' ? 'amber' : 'muted')) }}">
                                    {{ str_replace('_', ' ', ucfirst($booking->status)) }}
                                </span>
                            </td>
                            <td>
                                @if($booking->status === 'confirmed' && $booking->starts_at->lte(now()->addMinutes(30)) && $booking->ends_at->isFuture())
                                    <form method="POST" action="{{ route('admin.bookings.update', $booking) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="action" value="check_in">
                                        <button class="table-action" type="submit">Check in ↗</button>
                                    </form>
                                @elseif($booking->status === 'checked_in')
                                    <form method="POST" action="{{ route('admin.bookings.update', $booking) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="action" value="check_out">
                                        <button class="table-action" type="submit">Check out ↗</button>
                                    </form>
                                @else
                                    <span class="table-muted">₹{{ number_format((float)$booking->total_amount, 0) }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="table-empty">No bookings have been made yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </article>

    <div class="admin-hint">
        <span>i</span>
        <p>Staff check-in and check-out controls record actual entry and exit times with automated overstay tracking, notifications, and analytics reporting.</p>
    </div>
</section>
@endsection
