<?php

namespace App\Models;

use App\Services;
use App\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceReviewItem extends Model
{
    use HasFactory;

    protected $table = 'service_review_items';

    protected $fillable = [
        'company_id',
        'service_review_id',
        'service_id',
        'user_id',
        'rating',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    public function review()
    {
        return $this->belongsTo(ServiceReview::class, 'service_review_id');
    }

    public function service()
    {
        return $this->belongsTo(Services::class, 'service_id');
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
