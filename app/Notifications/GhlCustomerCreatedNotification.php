<?php

namespace App\Notifications;

use App\Customer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class GhlCustomerCreatedNotification extends Notification
{
    use Queueable;

    protected Customer $customer;

    public function __construct(Customer $customer)
    {
        $this->customer = $customer;
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $name = trim(($this->customer->first_name ?? '') . ' ' . ($this->customer->last_name ?? ''));
        $phone = trim((string) (($this->customer->country_code ?? '') . ' ' . ($this->customer->primary_phone ?? '')));
        $label = $name !== '' ? $name : ($phone !== '' ? $phone : 'Customer #' . $this->customer->id);

        return [
            'type'        => 'ghl_customer_created',
            'message'     => "New GHL customer synced: {$label}",
            'customer_id' => $this->customer->id,
            'company_id'  => $this->customer->company_id,
            'url'         => route('customers.edit', $this->customer->id, false),
            'icon'        => 'fas fa-user-plus',
            'icon_bg'     => 'bg-success',
        ];
    }
}
