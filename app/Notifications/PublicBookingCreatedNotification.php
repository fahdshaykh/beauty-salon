<?php

namespace App\Notifications;

use App\ServiceBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PublicBookingCreatedNotification extends Notification
{
    use Queueable;

    protected ServiceBooking $booking;

    public function __construct(ServiceBooking $booking)
    {
        $this->booking = $booking;
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $customer = $this->booking->customer;
        $name = trim((optional($customer)->first_name ?? '') . ' ' . (optional($customer)->last_name ?? ''));
        $customerLabel = $name !== '' ? $name : (optional($customer)->primary_phone ?? 'Customer');
        $invoiceLabel = $this->booking->invoice ? '#' . $this->booking->invoice : '#' . $this->booking->id;

        return [
            'type'        => 'public_booking_created',
            'message'     => "New online booking {$invoiceLabel} from {$customerLabel}",
            'booking_id'  => $this->booking->id,
            'invoice'     => $this->booking->invoice,
            'customer_id' => $this->booking->customer_id,
            'company_id'  => $this->booking->company_id,
            'url'         => route('service-bookings.show', $this->booking->id, false),
            'icon'        => 'fas fa-calendar-check',
            'icon_bg'     => 'bg-primary',
        ];
    }
}
