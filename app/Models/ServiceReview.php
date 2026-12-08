<?php

namespace App\Models;

use App\Company;
use App\Customer;
use App\ServiceBooking;
use App\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceReview extends Model
{
    use HasFactory;

    protected $table = 'service_reviews';

    protected $fillable = [
        'company_id',
        'booking_id',
        'customer_id',
        'user_id',
        'overall_rating',
        'staff_rating',
        'would_recommend',
        'comment',
        'custom_responses',
        'is_published',
        'submitted_at',
    ];

    protected $casts = [
        'overall_rating'   => 'integer',
        'staff_rating'     => 'integer',
        'would_recommend'  => 'boolean',
        'custom_responses' => 'array',
        'is_published'     => 'boolean',
        'submitted_at'     => 'datetime',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function booking()
    {
        return $this->belongsTo(ServiceBooking::class, 'booking_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items()
    {
        return $this->hasMany(ServiceReviewItem::class, 'service_review_id');
    }
}
