<?php

namespace App;

use App\Models\CrmContactMapping;
use App\Models\CrmSyncLog;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $guarded = [];

    public function serviceBookings()
    {
        return $this->hasMany(ServiceBooking::class, 'customer_id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function crmMappings()
    {
        return $this->hasMany(CrmContactMapping::class, 'customer_id');
    }

    public function crmSyncLogs()
    {
        return $this->hasMany(CrmSyncLog::class, 'customer_id');
    }
}
