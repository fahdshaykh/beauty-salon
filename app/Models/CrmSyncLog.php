<?php

namespace App\Models;

use App\Customer;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmSyncLog extends Model
{
    use BelongsToCompany;

    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    protected $table = 'crm_sync_logs';

    protected $fillable = [
        'company_id',
        'crm_integration_id',
        'provider',
        'external_location_id',
        'external_contact_id',
        'external_contact_name',
        'external_opportunity_id',
        'customer_id',
        'matched_condition',
        'status',
        'error_message',
        'payload',
        'synced_at',
    ];

    protected $casts = [
        'payload'   => 'array',
        'synced_at' => 'datetime',
    ];

    public function integration(): BelongsTo
    {
        return $this->belongsTo(CrmIntegration::class, 'crm_integration_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
