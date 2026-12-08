<?php

namespace App\Models;

use App\Company;
use App\ServiceBooking;
use App\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceBookingActivity extends Model
{
    use HasFactory;

    public const ACTION_CREATED           = 'created';
    public const ACTION_ONLINE_BOOKED     = 'online_booked';
    public const ACTION_UPDATED           = 'updated';
    public const ACTION_STATUS_CHANGED    = 'status_changed';
    public const ACTION_USER_ASSIGNED     = 'user_assigned';
    public const ACTION_PAYMENT_ADDED     = 'payment_added';
    public const ACTION_CANCELLED         = 'cancelled';
    public const ACTION_INVENTORY_UPDATED = 'inventory_updated';
    public const ACTION_DELETED           = 'deleted';

    public const ACTION_LABELS = [
        self::ACTION_CREATED           => 'Booking Created',
        self::ACTION_ONLINE_BOOKED     => 'Online Booking',
        self::ACTION_UPDATED           => 'Booking Updated',
        self::ACTION_STATUS_CHANGED    => 'Status Changed',
        self::ACTION_USER_ASSIGNED     => 'Staff Assigned',
        self::ACTION_PAYMENT_ADDED     => 'Payment Recorded',
        self::ACTION_CANCELLED         => 'Booking Cancelled',
        self::ACTION_INVENTORY_UPDATED => 'Inventory Updated',
        self::ACTION_DELETED           => 'Booking Deleted',
    ];

    protected $fillable = [
        'company_id',
        'service_booking_id',
        'invoice',
        'user_id',
        'actor_name',
        'action',
        'title',
        'description',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function booking()
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
