<?php

namespace App\Models;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CrmIntegration extends Model
{
    use BelongsToCompany;

    public const PROVIDER_GHL = 'ghl';
    public const PROVIDER_ZOHO = 'zoho';

    public const GHL_OPPORTUNITY_STATUSES = [
        'won'       => 'Won',
        'open'      => 'Open',
        // 'lost'      => 'Lost',
        // 'abandoned' => 'Abandoned',
    ];

    protected $table = 'crm_integrations';

    protected $fillable = [
        'company_id',
        'provider',
        'is_connected',
        'sync_enabled',
        'external_location_id',
        'external_location_name',
        'external_location_meta',
        'credentials',
        'webhook_token',
        'sync_rules',
        'last_synced_at',
    ];

    protected $hidden = [
        'credentials',
    ];

    protected $casts = [
        'is_connected'           => 'boolean',
        'sync_enabled'           => 'boolean',
        'external_location_meta' => 'array',
        'credentials'            => 'encrypted:array',
        'sync_rules'             => 'array',
        'last_synced_at'         => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (self $model) {
            if (empty($model->webhook_token)) {
                $model->webhook_token = Str::random(48);
            }
        });
    }

    public function contactMappings(): HasMany
    {
        return $this->hasMany(CrmContactMapping::class, 'company_id', 'company_id')
            ->where('provider', $this->provider);
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(CrmSyncLog::class, 'crm_integration_id');
    }

    public function getPrivateToken(): ?string
    {
        return $this->credentials['private_token'] ?? null;
    }

    public function getWebhookSecret(): ?string
    {
        return $this->credentials['webhook_secret'] ?? null;
    }

    public function getSelectedStatuses(): array
    {
        return array_values(array_filter((array) ($this->sync_rules['statuses'] ?? [])));
    }

    public function getSelectedPipelineStageIds(): array
    {
        return array_values(array_filter((array) ($this->sync_rules['pipeline_stage_ids'] ?? [])));
    }

    public function getCachedPipelines(): array
    {
        return (array) ($this->sync_rules['cached_pipelines'] ?? []);
    }

    /**
     * Resolve or initialize an integration record for a company and provider.
     */
    public static function forCompanyProvider(int $companyId, string $provider = self::PROVIDER_GHL): self
    {
        return static::firstOrCreate(
            [
                'company_id' => $companyId,
                'provider'   => $provider,
            ],
            [
                'is_connected'  => false,
                'sync_enabled'  => false,
                'webhook_token' => Str::random(48),
                'sync_rules'    => [
                    'statuses'           => ['won'],
                    'pipeline_stage_ids' => [],
                    'cached_pipelines'   => [],
                ],
            ]
        );
    }
}
