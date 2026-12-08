<?php

namespace App\Services\Bookings;

use App\Models\ServiceBookingActivity;
use App\ServiceBooking;
use App\User;
use Illuminate\Support\Facades\Log;

class ServiceBookingActivityService
{
    public static function statusLabel($status, bool $isOnlineBooking = false): string
    {
        return match ((int) $status) {
            ServiceBooking::STATUS_BOOKED      => $isOnlineBooking ? 'Online Booking' : 'Booked',
            ServiceBooking::STATUS_IN_PROGRESS => 'In-Progress',
            ServiceBooking::STATUS_COMPLETED   => 'Completed',
            ServiceBooking::STATUS_CANCELLED   => 'Cancel',
            5                                  => 'Online Booking',
            default                            => 'Status #' . (string) $status,
        };
    }

    public function record(
        int $companyId,
        string $action,
        string $title,
        ?string $description = null,
        ?int $bookingId = null,
        ?string $invoice = null,
        ?int $userId = null,
        ?string $actorName = null,
        array $metadata = []
    ): ?ServiceBookingActivity {
        try {
            $authUser = auth()->user();
            $resolvedUserId = $userId ?? ($authUser?->id);
            $resolvedActorName = $actorName ?? ($authUser?->name ?? 'System');

            return ServiceBookingActivity::create([
                'company_id'         => $companyId,
                'service_booking_id' => $bookingId,
                'invoice'            => $invoice !== null ? (string) $invoice : null,
                'user_id'            => $resolvedUserId,
                'actor_name'         => $resolvedActorName,
                'action'             => $action,
                'title'              => $title,
                'description'        => $description,
                'metadata'           => $metadata,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to record booking activity: ' . $e->getMessage());
            return null;
        }
    }

    public function logCreated(ServiceBooking $booking, ?User $actor = null): ?ServiceBookingActivity
    {
        $booking->loadMissing(['customer', 'user', 'services']);
        $actorName = $actor?->name ?? auth()->user()?->name ?? 'Staff';
        $actorId = $actor?->id ?? auth()->id();
        $inv = $booking->invoice ?: $booking->id;
        $customerName = trim((optional($booking->customer)->first_name ?? '') . ' ' . (optional($booking->customer)->last_name ?? ''));
        $staffName = optional($booking->user)->name ?? 'Unassigned';
        $services = $booking->services->pluck('name')->implode(', ');

        $parts = array_filter([
            $customerName !== '' ? "Customer: {$customerName}" : null,
            "Assigned to: {$staffName}",
            $services !== '' ? "Services: {$services}" : null,
            "Total: " . number_format((float) $booking->total_price, 2),
        ]);

        return $this->record(
            (int) $booking->company_id,
            ServiceBookingActivity::ACTION_CREATED,
            "{$actorName} created booking #{$inv}",
            implode(' • ', $parts),
            (int) $booking->id,
            (string) $inv,
            $actorId,
            $actorName,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$actorId, $booking->user_id]))),
                'assigned_user_id'     => $booking->user_id,
                'service_status'       => $booking->service_status,
            ]
        );
    }

    public function logOnlineBooked(ServiceBooking $booking): ?ServiceBookingActivity
    {
        $booking->loadMissing(['customer', 'user', 'services']);
        $inv = $booking->invoice ?: $booking->id;
        $customerName = trim((optional($booking->customer)->first_name ?? '') . ' ' . (optional($booking->customer)->last_name ?? '')) ?: 'Online Customer';
        $staffName = optional($booking->user)->name ?? 'Assigned Specialist';
        $services = $booking->services->pluck('name')->implode(', ');

        $parts = array_filter([
            "Assigned to: {$staffName}",
            $services !== '' ? "Services: {$services}" : null,
            "Date: {$booking->due_date} {$booking->due_time}",
            !empty($booking->is_home_service) ? 'Home Service' : 'In-Shop',
        ]);

        return $this->record(
            (int) $booking->company_id,
            ServiceBookingActivity::ACTION_ONLINE_BOOKED,
            "{$customerName} submitted online booking #{$inv}",
            implode(' • ', $parts),
            (int) $booking->id,
            (string) $inv,
            $booking->user_id,
            $customerName,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$booking->user_id]))),
                'customer_id'          => $booking->customer_id,
                'assigned_user_id'     => $booking->user_id,
            ]
        );
    }

    public function logStatusChanged(
        int $companyId,
        int $bookingId,
        ?string $invoice,
        $oldStatus,
        $newStatus,
        bool $isOnlineBooking = false,
        ?int $assignedUserId = null,
        ?string $extraNote = null
    ): ?ServiceBookingActivity {
        $actor = auth()->user();
        $actorName = $actor?->name ?? 'System';
        $actorId = $actor?->id;
        $inv = $invoice ?: (string) $bookingId;
        $oldLabel = self::statusLabel($oldStatus, $isOnlineBooking);
        $newLabel = self::statusLabel($newStatus, $isOnlineBooking);

        $desc = "Status: {$oldLabel} → {$newLabel}";
        if (!empty($extraNote)) {
            $desc .= " • {$extraNote}";
        }

        return $this->record(
            $companyId,
            ServiceBookingActivity::ACTION_STATUS_CHANGED,
            "{$actorName} changed booking #{$inv} status to {$newLabel}",
            $desc,
            $bookingId,
            $inv,
            $actorId,
            $actorName,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$actorId, $assignedUserId]))),
                'old_status'           => $oldStatus,
                'new_status'           => $newStatus,
            ]
        );
    }

    public function logUserAssigned(
        ServiceBooking $booking,
        ?string $previousUserName,
        User $assignedUser,
        ?int $previousUserId = null
    ): ?ServiceBookingActivity {
        $actor = auth()->user();
        $actorName = $actor?->name ?? 'Admin';
        $actorId = $actor?->id;
        $inv = $booking->invoice ?: (string) $booking->id;
        $fromLabel = $previousUserName ?: 'Unassigned';

        return $this->record(
            (int) $booking->company_id,
            ServiceBookingActivity::ACTION_USER_ASSIGNED,
            "{$actorName} assigned booking #{$inv} to {$assignedUser->name}",
            "Staff reassigned: {$fromLabel} → {$assignedUser->name}",
            (int) $booking->id,
            (string) $inv,
            $actorId,
            $actorName,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$actorId, $previousUserId, $assignedUser->id]))),
                'previous_user_id'     => $previousUserId,
                'assigned_user_id'     => $assignedUser->id,
            ]
        );
    }

    public function logPaymentAdded(
        int $companyId,
        int $bookingId,
        ?string $invoice,
        float $amount,
        string $method,
        string $paymentStatus,
        ?int $assignedUserId = null,
        ?int $actorId = null,
        ?string $actorName = null
    ): ?ServiceBookingActivity {
        $resolvedActorName = $actorName ?? (auth()->user()?->name ?? 'Online Customer');
        $resolvedActorId = $actorId ?? auth()->id();
        $inv = $invoice ?: (string) $bookingId;
        $symbol = function_exists('currency_symbol') ? currency_symbol() : '$';

        return $this->record(
            $companyId,
            ServiceBookingActivity::ACTION_PAYMENT_ADDED,
            "{$resolvedActorName} recorded {$symbol}" . number_format($amount, 2) . " payment for booking #{$inv}",
            "Method: " . ucfirst($method) . " • Payment Status: " . ucfirst($paymentStatus),
            $bookingId,
            $inv,
            $resolvedActorId,
            $resolvedActorName,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$resolvedActorId, $assignedUserId]))),
                'amount'               => $amount,
                'payment_method'       => $method,
                'payment_status'       => $paymentStatus,
            ]
        );
    }

    public function logCancelled(ServiceBooking $booking, ?string $reason = null): ?ServiceBookingActivity
    {
        $actor = auth()->user();
        $actorName = $actor?->name ?? 'System';
        $actorId = $actor?->id;
        $inv = $booking->invoice ?: (string) $booking->id;

        return $this->record(
            (int) $booking->company_id,
            ServiceBookingActivity::ACTION_CANCELLED,
            "{$actorName} cancelled booking #{$inv}",
            !empty($reason) ? "Reason: {$reason}" : 'Booking marked as cancelled.',
            (int) $booking->id,
            (string) $inv,
            $actorId,
            $actorName,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$actorId, $booking->user_id]))),
                'reason'               => $reason,
            ]
        );
    }
}
