<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class ServiceBooking extends Model
{
    public const STATUS_BOOKED = 1;
    public const STATUS_IN_PROGRESS = 2;
    public const STATUS_COMPLETED = 3;
    public const STATUS_CANCELLED = 4;

    protected $guarded = [];

    protected $casts = [
        'is_online_booking' => 'boolean',
        'is_home_service'   => 'boolean',
        'in_progress_at'    => 'datetime',
        'completed_at'      => 'datetime',
    ];

    /**
     * Status options for a booking row's status dropdown.
     * Shows "Online Booking" instead of "Booked" when the booking came from the public page.
     */
    public static function rowStatuses(bool $isOnlineBooking = false): array
    {
        return [
            self::STATUS_BOOKED      => $isOnlineBooking ? 'Online Booking' : 'Booked',
            self::STATUS_IN_PROGRESS => 'In-Progress',
            self::STATUS_COMPLETED   => 'Completed',
            self::STATUS_CANCELLED   => 'Cancel',
        ];
    }

    /**
     * Filter dropdown status options (used in Service Bookings & Reports).
     */
    public static function filterStatuses(): array
    {
        return [
            (string) self::STATUS_BOOKED      => 'Booked',
            'online'                          => 'Online Booking',
            (string) self::STATUS_IN_PROGRESS => 'In-Progress',
            (string) self::STATUS_COMPLETED   => 'Completed',
            (string) self::STATUS_CANCELLED   => 'Cancel',
        ];
    }

    public function getDueTimeAttribute($value)
    {
        if (!$value) {
            return null; // Or 'N/A' if preferred
        }
    
        try {
            // If value contains "AM" or "PM", it's already in 12-hour format
            if (str_contains($value, 'AM') || str_contains($value, 'PM')) {
                return $value; // Return as it is
            }
    
            // Otherwise, assume it's in 24-hour format and convert
            return Carbon::createFromFormat('H:i:s', $value)->format('h:i A');
        } catch (\Exception $e) {
            return $value; // Return original value if formatting fails
        }
    }

    // public function services()
    // {
    //     return $this->hasManyThrough('App\Services','App\BookingDetail', 'service_id','id');
    // }
    public function services()
    {
        return $this->hasManyThrough(
            'App\Services',  // Correct model name (assuming it's Service, not Services)
            'App\BookingDetail',
            'booking_id',   // Foreign key on BookingDetail (booking_id)
            'id',           // Foreign key on Service (id)
            'id',           // Local key on ServiceBooking (id)
            'service_id'    // Local key on BookingDetail (service_id)
        );
    }

    public function bookingdetail()
    {
        return $this->hasMany('App\BookingDetail','booking_id','id');
    }

    public function booking_details()
    {
        return $this->hasMany('App\BookingDetail', 'booking_id', 'id');
    }

    public function companysetting()
    {

        return $this->hasOne('App\CompanySetting','company_id','company_id');

    }
    public function customer()
    {

        return $this->belongsTo('App\Customer');

    }

    public function user()
    {

        return $this->belongsTo('App\User');

    }

    public function inventory_books()
    {

        return $this->hasMany('App\InventoryBook','booking_id','id');

    }

    public function payments()
    {
        return $this->hasMany(\App\Models\BookingPayment::class, 'booking_id', 'id')->orderBy('payment_date', 'asc')->orderBy('id', 'asc');
    }

    public function review()
    {
        return $this->hasOne(\App\Models\ServiceReview::class, 'booking_id', 'id');
    }

    /**
     * Generate the next unique numeric invoice number for a company,
     * ignoring any non-numeric invoice strings (e.g. "INV-XYZ-9988").
     */
    public static function nextInvoiceNumber(int $companyId): int
    {
        $maxNumeric = self::where('company_id', $companyId)
            ->whereNotNull('invoice')
            ->lockForUpdate()
            ->pluck('invoice')
            ->filter(fn ($inv) => ctype_digit((string) $inv))
            ->map(fn ($inv) => (int) $inv)
            ->max();

        return ($maxNumeric ?: 0) + 1;
    }

    // public function inventory()
    // {
    //     return $this->belongsTo('App\Inventory','inventory_id', 'id');
    // }
}
