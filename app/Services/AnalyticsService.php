<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AnalyticsService
{
    /**
     * Compute comprehensive, real database-backed metrics and charts.
     *
     * @return array<string, mixed>
     */
    public function forLocation(?ParkingLocation $location = null): array
    {
        $slotQuery = ParkingSlot::query();
        $bookingQuery = Booking::query();

        if ($location) {
            $slotIds = $location->slots->pluck('id')->all();
            $slotQuery->whereIn('id', $slotIds);
            $bookingQuery->whereIn('parking_slot_id', $slotIds);
        }

        $allBookings = (clone $bookingQuery)->with(['vehicle', 'slot'])->get();
        $totalSlots = (clone $slotQuery)->count();

        // 1. Current State Counts
        $activeVehicles = $allBookings->where('status', 'checked_in')->count();
        $activeHolds = $allBookings->filter(fn (Booking $b) => $b->status === 'holding' && $b->hold_expires_at?->isFuture())->count();
        $reservedUpcoming = $allBookings->filter(fn (Booking $b) => $b->status === 'confirmed' && $b->starts_at->lte(now()->addHour()) && $b->ends_at->isFuture())->count();

        $maintenanceSlots = (clone $slotQuery)->where('status', 'maintenance')->count();
        $blockedSlots = (clone $slotQuery)->where('status', 'blocked')->count();

        // 2. Today's Core Metrics
        $todayStart = Carbon::today(config('app.timezone'));
        $todayEnd = Carbon::today(config('app.timezone'))->endOfDay();

        $todayBookings = $allBookings->filter(function (Booking $b) use ($todayStart, $todayEnd): bool {
            return $b->starts_at >= $todayStart && $b->starts_at <= $todayEnd && ! in_array($b->status, ['cancelled', 'expired'], true);
        });

        $todayRevenue = $todayBookings->filter(function (Booking $b): bool {
            return in_array($b->payment_status, ['paid', 'partially_refunded'], true) || $b->status === 'completed';
        })->sum(fn (Booking $b) => (float) $b->total_amount - (float) $b->refund_amount);

        $totalRevenue = $allBookings->filter(function (Booking $b): bool {
            return in_array($b->payment_status, ['paid', 'partially_refunded'], true) || $b->status === 'completed';
        })->sum(fn (Booking $b) => (float) $b->total_amount - (float) $b->refund_amount);

        // 3. Occupancy & Cancellation Rates
        $occupancyRate = $totalSlots > 0 ? round(($activeVehicles / $totalSlots) * 100, 1) : 0.0;

        $totalEverBooked = $allBookings->count();
        $cancelledCount = $allBookings->where('status', 'cancelled')->count();
        $cancellationRate = $totalEverBooked > 0 ? round(($cancelledCount / $totalEverBooked) * 100, 1) : 0.0;

        // 4. Hourly Distribution (Peak Hours Analysis across 24h)
        $hourlyDistribution = [];
        $hoursGrouped = $allBookings->filter(fn (Booking $b) => ! in_array($b->status, ['cancelled', 'expired'], true))
            ->groupBy(fn (Booking $b) => (int) $b->starts_at->format('G'));

        $peakHour = null;
        $maxHourCount = 0;

        for ($h = 0; $h < 24; $h++) {
            $count = isset($hoursGrouped[$h]) ? $hoursGrouped[$h]->count() : 0;
            $hourlyDistribution[$h] = [
                'hour' => $h,
                'label' => Carbon::createFromTime($h, 0)->format('g A'),
                'count' => $count,
            ];
            if ($count > $maxHourCount) {
                $maxHourCount = $count;
                $peakHour = Carbon::createFromTime($h, 0)->format('g A');
            }
        }

        // 5. 7-Day Daily Trend (Real Database Counts)
        $dailyTrend = [];
        $maxDailyBookings = 1;

        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::today(config('app.timezone'))->subDays($i);
            $dayBookings = $allBookings->filter(function (Booking $b) use ($date): bool {
                return $b->starts_at->toDateString() === $date->toDateString() && ! in_array($b->status, ['cancelled', 'expired'], true);
            });

            $dayCount = $dayBookings->count();
            if ($dayCount > $maxDailyBookings) {
                $maxDailyBookings = $dayCount;
            }

            $dayRevenue = $dayBookings->filter(fn (Booking $b) => in_array($b->payment_status, ['paid', 'partially_refunded'], true) || $b->status === 'completed')
                ->sum(fn (Booking $b) => (float) $b->total_amount - (float) $b->refund_amount);

            $dailyTrend[] = [
                'day' => $date->format('D'),
                'date' => $date->format('M j'),
                'count' => $dayCount,
                'revenue' => round($dayRevenue, 2),
            ];
        }

        // 6. Vehicle Type Distribution
        $vehicleTypes = [
            'car' => 0,
            'suv' => 0,
            'two_wheeler' => 0,
            'van' => 0,
            'ev' => 0,
        ];

        foreach ($allBookings as $b) {
            $veh = $b->vehicle;
            if ($veh) {
                $type = $veh->type ?? 'car';
                if (isset($vehicleTypes[$type])) {
                    $vehicleTypes[$type]++;
                }
                if ($veh->is_ev) {
                    $vehicleTypes['ev']++;
                }
            }
        }

        // 7. Top Utilized Slots
        $topSlots = $allBookings->filter(fn (Booking $b) => $b->slot !== null)
            ->groupBy(fn (Booking $b) => $b->slot->code)
            ->map(fn (Collection $group, string $code): array => [
                'code' => $code,
                'count' => $group->count(),
                'zone' => $group->first()->slot->zone ?? 'General',
                'floor' => $group->first()->slot->floor ?? 'Ground',
            ])
            ->sortByDesc('count')
            ->take(5)
            ->values()
            ->all();

        // 8. Average Duration
        $validDurationBookings = $allBookings->filter(fn (Booking $b) => ! in_array($b->status, ['cancelled', 'expired'], true));
        $avgDurationMinutes = $validDurationBookings->isNotEmpty()
            ? round($validDurationBookings->avg(fn (Booking $b) => $b->starts_at->diffInMinutes($b->ends_at)))
            : 120;
        $avgDurationHours = round($avgDurationMinutes / 60, 1);

        return [
            'total_slots' => $totalSlots,
            'active_vehicles' => $activeVehicles,
            'active_holds' => $activeHolds,
            'reserved_upcoming' => $reservedUpcoming,
            'maintenance_slots' => $maintenanceSlots,
            'blocked_slots' => $blockedSlots,
            'today_bookings_count' => $todayBookings->count(),
            'today_revenue' => round($todayRevenue, 2),
            'total_revenue' => round($totalRevenue, 2),
            'occupancy_rate' => $occupancyRate,
            'cancellation_rate' => $cancellationRate,
            'peak_hour' => $peakHour ?? 'N/A',
            'hourly_distribution' => $hourlyDistribution,
            'daily_trend' => $dailyTrend,
            'max_daily_bookings' => $maxDailyBookings,
            'vehicle_distribution' => $vehicleTypes,
            'top_slots' => $topSlots,
            'average_duration_hours' => $avgDurationHours,
        ];
    }
}
