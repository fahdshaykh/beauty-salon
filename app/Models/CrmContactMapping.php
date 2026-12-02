<?php

namespace App\Models;

use App\Customer;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmContactMapping extends Model
{
    use BelongsToCompany;

    protected $table = 'crm_contact_mappings';

    protected $fillable = [
        'company_id',
        'provider',
        'external_location_id',
        'external_contact_id',
        'customer_id',
        'last_opportunity_id',
        'last_synced_at',
    ];

    protected $casts = [
        'last_synced_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
