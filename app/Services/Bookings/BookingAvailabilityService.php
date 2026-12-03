<?php

namespace App\Services\Bookings;

use App\ServiceBooking;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BookingAvailabilityService
{
    /**
     * Check if a staff member is available at the requested date and time.
     * Performs a mathematically sound two-way interval overlap check:
     * (new_start < existing_end) AND (new_end > existing_start)
     */
    public function checkAvailability(
        int $companyId,
        int $userId,
        string $dueDate,
        string $rawDueTime,
        int $serviceTime = 30,
        ?int $ignoreBookingId = null
    ): array {
        $dueTime = Carbon::parse($rawDueTime)->format('H:i:s');

        $query = ServiceBooking::where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('due_date', $dueDate)
            ->whereNotIn('service_status', [4]); // Ignore cancelled bookings

        if ($ignoreBookingId) {
            $query->where('id', '!=', $ignoreBookingId);
        }

        // Two-way overlap:
        // Slot A: [due_time, due_time + service_time]
        // Slot B: [existing.due_time, existing.due_time + existing.service_time]
        $query->where(function ($q) use ($dueTime, $serviceTime) {
            $q->whereRaw("? < ADDTIME(due_time, SEC_TO_TIME(COALESCE(NULLIF(service_time, 0), 30) * 60))", [$dueTime])
              ->whereRaw("ADDTIME(?, SEC_TO_TIME(? * 60)) > due_time", [$dueTime, $serviceTime]);
        });

        $conflicts = $query->get(['id', 'due_date', 'due_time', 'service_time']);

        return [
            'available' => $conflicts->isEmpty(),
            'conflicts' => $conflicts,
        ];
    }

    /**
     * Find overlapping bookings within a preloaded collection for a single date.
     */
    public function findConflictsInCollection(
        Collection $dayBookings,
        int $userId,
        string $date,
        Carbon $slotStart,
        Carbon $slotEnd,
        ?int $ignoreBookingId = null
    ): Collection {
        return $dayBookings->filter(function ($booking) use ($userId, $date, $slotStart, $slotEnd, $ignoreBookingId) {
            if ((int) $booking->user_id !== $userId) {
                return false;
            }
            if ($ignoreBookingId && (int) $booking->id === $ignoreBookingId) {
                return false;
            }

            $rawTime = $booking->getRawOriginal('due_time') ?: $booking->due_time;
            if (empty($rawTime)) {
                return false;
            }

            try {
                $existingStart = Carbon::parse($date . ' ' . $rawTime);
            } catch (\Exception $e) {
                return false;
            }

            $duration = (int) ($booking->service_time ?: 30);
            if ($duration <= 0) {
                $duration = 30;
            }
            $existingEnd = $existingStart->copy()->addMinutes($duration);

            return $slotStart->lt($existingEnd) && $slotEnd->gt($existingStart);
        })->values();
    }
}

