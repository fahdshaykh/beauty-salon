<?php

namespace App\Services\Crm;

use App\Customer;
use App\Helpers\LimitHelper;
use App\Models\CrmContactMapping;
use App\Models\CrmIntegration;
use App\Models\CrmSyncLog;
use App\Notifications\GhlCustomerCreatedNotification;
use App\Services\Customers\CustomerService;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GhlSyncService
{
    public function __construct(
        protected GhlApiClient $apiClient,
        protected CustomerService $customerService
    ) {}

    /**
     * Validate webhook secret/signature when configured on the tenant integration.
     */
    public function verifyWebhookRequest(CrmIntegration $integration, Request $request): bool
    {
        $secret = $integration->getWebhookSecret();
        if (empty($secret)) {
            return true;
        }

        $headerSecret = $request->header('X-Webhook-Secret')
            ?: $request->header('X-GHL-Secret')
            ?: $request->query('secret');

        if (!empty($headerSecret) && hash_equals($secret, trim((string) $headerSecret))) {
            return true;
        }

        $hmacSignature = $request->header('X-Wh-Signature') ?: $request->header('X-Signature');
        if (!empty($hmacSignature)) {
            $computed = hash_hmac('sha256', (string) $request->getContent(), $secret);
            if (hash_equals($computed, trim((string) $hmacSignature))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Process an incoming GHL webhook payload for a specific tenant integration.
     */
    public function processWebhook(CrmIntegration $integration, array $payload, ?CrmSyncLog $existingLog = null): CrmSyncLog
    {
        $companyId = (int) $integration->company_id;
        $ids = $this->extractIds($payload);

        $log = $existingLog ?: CrmSyncLog::create([
            'company_id'              => $companyId,
            'crm_integration_id'      => $integration->id,
            'provider'                => CrmIntegration::PROVIDER_GHL,
            'external_location_id'    => $ids['location_id'] ?? $integration->external_location_id,
            'external_contact_id'     => $ids['contact_id'],
            'external_contact_name'   => $ids['contact_name'],
            'external_opportunity_id' => $ids['opportunity_id'],
            'status'                  => CrmSyncLog::STATUS_SKIPPED,
            'payload'                 => $payload,
        ]);

        if ($existingLog) {
            $log->external_location_id = $ids['location_id'] ?? $log->external_location_id ?? $integration->external_location_id;
            $log->external_contact_id = $ids['contact_id'] ?? $log->external_contact_id;
            $log->external_contact_name = $ids['contact_name'] ?? $log->external_contact_name;
            $log->external_opportunity_id = $ids['opportunity_id'] ?? $log->external_opportunity_id;
        }

        try {
            if (!$integration->is_connected || empty($integration->getPrivateToken())) {
                return $this->markLog($log, CrmSyncLog::STATUS_FAILED, 'GoHighLevel integration is disconnected or missing Private Integration Token.');
            }

            if (!$integration->sync_enabled) {
                return $this->markLog($log, CrmSyncLog::STATUS_SKIPPED, 'Customer synchronization is currently disabled for this tenant.');
            }

            if (
                !empty($ids['location_id'])
                && !empty($integration->external_location_id)
                && $ids['location_id'] !== $integration->external_location_id
            ) {
                return $this->markLog($log, CrmSyncLog::STATUS_FAILED, "Webhook locationId ({$ids['location_id']}) does not match connected location ({$integration->external_location_id}).");
            }

            $opportunityId = $ids['opportunity_id'];
            if (empty($opportunityId)) {
                return $this->markLog($log, CrmSyncLog::STATUS_FAILED, 'Webhook payload does not include an opportunity ID.');
            }

            // Verify live opportunity state from GHL v2 API
            $token = $integration->getPrivateToken();
            $oppRes = $this->apiClient->getOpportunity($token, $opportunityId);
            if (!$oppRes['success']) {
                return $this->markLog($log, CrmSyncLog::STATUS_FAILED, $oppRes['message']);
            }

            $opportunity = $oppRes['opportunity'];
            $oppLocationId = $opportunity['locationId'] ?? $ids['location_id'] ?? $integration->external_location_id;

            if (
                !empty($oppLocationId)
                && !empty($integration->external_location_id)
                && $oppLocationId !== $integration->external_location_id
            ) {
                return $this->markLog($log, CrmSyncLog::STATUS_FAILED, "Verified opportunity belongs to a different GHL location ({$oppLocationId}).");
            }

            $oppStatus = strtolower((string) ($opportunity['status'] ?? ($payload['status'] ?? '')));
            $oppStageId = (string) ($opportunity['pipelineStageId'] ?? ($payload['pipelineStageId'] ?? ''));
            $contactId = (string) ($opportunity['contactId'] ?? ($opportunity['contact']['id'] ?? $ids['contact_id'] ?? ''));

            $log->external_location_id = $oppLocationId;
            $log->external_contact_id = $contactId ?: $log->external_contact_id;

            $matchResult = $this->evaluateSyncRules($integration, $oppStatus, $oppStageId);
            if (!$matchResult['matched']) {
                return $this->markLog(
                    $log,
                    CrmSyncLog::STATUS_SKIPPED,
                    "Opportunity status '{$oppStatus}' / stage '{$oppStageId}' did not match configured synchronization rules."
                );
            }

            $log->matched_condition = $matchResult['label'];

            if (empty($contactId)) {
                return $this->markLog($log, CrmSyncLog::STATUS_FAILED, 'Verified opportunity does not reference a GHL contactId.');
            }

            // Retrieve associated GHL contact
            $contactRes = $this->apiClient->getContact($token, $contactId);
            if (!$contactRes['success']) {
                return $this->markLog($log, CrmSyncLog::STATUS_FAILED, $contactRes['message']);
            }

            $contact = $contactRes['contact'];
            $contactData = $this->mapGhlContactToCustomerData($contact);
            $fullName = trim(($contactData['first_name'] ?? '') . ' ' . ($contactData['last_name'] ?? ''));
            if ($fullName !== '') {
                $log->external_contact_name = $fullName;
            }

            if (empty($contactData['primary_phone']) && empty($contactData['email'])) {
                return $this->markLog($log, CrmSyncLog::STATUS_FAILED, 'GHL contact has neither a phone number nor an email address.');
            }

            $wasCreated = false;

            $customer = DB::transaction(function () use ($companyId, $integration, $contactId, $oppLocationId, $opportunityId, $contactData, &$wasCreated) {
                $mapping = CrmContactMapping::where('company_id', $companyId)
                    ->where('provider', CrmIntegration::PROVIDER_GHL)
                    ->where('external_contact_id', $contactId)
                    ->lockForUpdate()
                    ->first();

                $customer = null;
                if ($mapping) {
                    $customer = Customer::where('company_id', $companyId)
                        ->where('id', $mapping->customer_id)
                        ->where('is_deleted', 0)
                        ->first();
                }

                // Deduplicate against existing tenant customers by normalized phone or email
                if (!$customer) {
                    $customer = $this->findExistingTenantCustomer($companyId, $contactData);
                }

                if ($customer) {
                    $updatePayload = $this->buildUpdatePayload($customer, $contactData);
                    $this->customerService->updateCustomer($customer, $updatePayload);

                    if (empty($customer->crm_source)) {
                        $customer->crm_source = CrmIntegration::PROVIDER_GHL;
                        $customer->save();
                    }
                    $customer->refresh();
                } else {
                    if (!LimitHelper::canCreate('customers', $companyId)) {
                        throw new \RuntimeException('Monthly customer creation limit reached for this company.');
                    }

                    $createPayload = array_merge($contactData, [
                        'crm_source'           => CrmIntegration::PROVIDER_GHL,
                        'show_booking_history' => 1,
                    ]);

                    $customer = $this->customerService->createCustomer($companyId, $createPayload);
                    $wasCreated = true;
                }

                CrmContactMapping::updateOrCreate(
                    [
                        'company_id'          => $companyId,
                        'provider'            => CrmIntegration::PROVIDER_GHL,
                        'external_contact_id' => $contactId,
                    ],
                    [
                        'external_location_id' => $oppLocationId,
                        'customer_id'          => $customer->id,
                        'last_opportunity_id'  => $opportunityId,
                        'last_synced_at'       => now(),
                    ]
                );

                return $customer;
            });

            $integration->update(['last_synced_at' => now()]);

            $log->customer_id = $customer->id;
            $log->error_message = null;
            $log->status = CrmSyncLog::STATUS_SUCCESS;
            $log->synced_at = now();
            $log->save();

            if ($wasCreated) {
                User::notifyCompany($companyId, new GhlCustomerCreatedNotification($customer));
            }

            return $log;
        } catch (\Throwable $e) {
            return $this->markLog($log, CrmSyncLog::STATUS_FAILED, $e->getMessage());
        }
    }

    /**
     * Evaluate whether an opportunity status or stage matches the tenant's OR rules.
     */
    public function evaluateSyncRules(CrmIntegration $integration, string $status, string $stageId): array
    {
        $selectedStatuses = array_map('strtolower', $integration->getSelectedStatuses());
        $selectedStages = $integration->getSelectedPipelineStageIds();

        $matchedParts = [];

        if ($status !== '' && in_array(strtolower($status), $selectedStatuses, true)) {
            $matchedParts[] = 'Status: ' . ucfirst($status);
        }

        if ($stageId !== '' && in_array($stageId, $selectedStages, true)) {
            $stageLabel = $this->resolveStageLabel($integration, $stageId);
            $matchedParts[] = 'Stage: ' . $stageLabel;
        }

        return [
            'matched' => !empty($matchedParts),
            'label'   => implode(' | ', $matchedParts),
        ];
    }

    protected function resolveStageLabel(CrmIntegration $integration, string $stageId): string
    {
        foreach ($integration->getCachedPipelines() as $pipeline) {
            foreach (($pipeline['stages'] ?? []) as $stage) {
                if ((string) ($stage['id'] ?? '') === $stageId) {
                    return ($pipeline['name'] ?? 'Pipeline') . ' → ' . ($stage['name'] ?? $stageId);
                }
            }
        }

        return $stageId;
    }

    protected function extractIds(array $payload): array
    {
        $opportunityId = $payload['opportunityId']
            ?? $payload['opportunity_id']
            ?? data_get($payload, 'customData.opportunityId')
            ?? data_get($payload, 'customData.opportunity_id')
            ?? data_get($payload, 'opportunity.id')
            ?? ($this->looksLikeOpportunityPayload($payload) ? ($payload['id'] ?? null) : null);

        $contactId = $payload['contactId']
            ?? $payload['contact_id']
            ?? data_get($payload, 'customData.contactId')
            ?? data_get($payload, 'customData.contact_id')
            ?? data_get($payload, 'contact.id')
            ?? data_get($payload, 'opportunity.contactId');

        $locationId = $payload['locationId']
            ?? $payload['location_id']
            ?? data_get($payload, 'customData.locationId')
            ?? data_get($payload, 'customData.location_id')
            ?? data_get($payload, 'location.id')
            ?? data_get($payload, 'opportunity.locationId');

        $contactName = trim((string) (
            $payload['contactName']
            ?? $payload['full_name']
            ?? data_get($payload, 'contact.name')
            ?? trim((string) (data_get($payload, 'contact.firstName', '') . ' ' . data_get($payload, 'contact.lastName', '')))
        ));

        return [
            'opportunity_id' => $opportunityId ? (string) $opportunityId : null,
            'contact_id'     => $contactId ? (string) $contactId : null,
            'location_id'    => $locationId ? (string) $locationId : null,
            'contact_name'   => $contactName !== '' ? Str::limit($contactName, 255, '') : null,
        ];
    }

    protected function looksLikeOpportunityPayload(array $payload): bool
    {
        $type = strtolower((string) ($payload['type'] ?? ''));

        if (
            str_contains($type, 'opportunity')
            || isset($payload['pipelineId'])
            || isset($payload['pipelineStageId'])
            || isset($payload['monetaryValue'])
            || isset($payload['pipeline_id'])
            || isset($payload['pipeline_name'])
            || isset($payload['pipeline_stage'])
            || isset($payload['pipleline_stage'])
            || isset($payload['opportunity_name'])
            || isset($payload['opportunity_source'])
        ) {
            return true;
        }

        // GHL workflow webhooks can place opportunity id in `id` alongside `contact_id`
        return !empty($payload['id']) && !empty($payload['contact_id']) && $payload['id'] !== $payload['contact_id'];
    }

    /**
     * Map GHL v2 contact structure into Beauty Salon Customer fields.
     */
    protected function mapGhlContactToCustomerData(array $contact): array
    {
        $firstName = trim((string) ($contact['firstName'] ?? $contact['firstNameLowerCase'] ?? ''));
        $lastName = trim((string) ($contact['lastName'] ?? $contact['lastNameLowerCase'] ?? ''));

        if ($firstName === '' && !empty($contact['name'])) {
            $parts = preg_split('/\s+/', trim((string) $contact['name']), 2);
            $firstName = $parts[0] ?? '';
            $lastName = $parts[1] ?? '';
        }

        if ($firstName === '') {
            $firstName = 'GHL Contact';
        }

        $rawPhone = trim((string) ($contact['phone'] ?? ''));
        $parsedPhone = $this->parsePhone($rawPhone, (string) ($contact['country'] ?? ''));

        $addressParts = array_filter([
            trim((string) ($contact['address1'] ?? '')),
            trim((string) ($contact['city'] ?? '')),
            trim((string) ($contact['state'] ?? '')),
        ]);

        return [
            'first_name'    => Str::limit($firstName, 100, ''),
            'last_name'     => Str::limit($lastName, 100, ''),
            'country_code'  => $parsedPhone['country_code'],
            'primary_phone' => Str::limit($parsedPhone['primary_phone'], 20, ''),
            'email'         => !empty($contact['email']) ? Str::limit(trim((string) $contact['email']), 150, '') : null,
            'date_of_birth' => !empty($contact['dateOfBirth']) ? Str::limit((string) $contact['dateOfBirth'], 55, '') : null,
            'zip'           => !empty($contact['postalCode']) ? Str::limit(trim((string) $contact['postalCode']), 15, '') : null,
            'address'       => !empty($addressParts) ? implode(', ', $addressParts) : null,
        ];
    }

    protected function parsePhone(string $rawPhone, string $country = ''): array
    {
        if ($rawPhone === '') {
            return ['country_code' => null, 'primary_phone' => ''];
        }

        $cleaned = preg_replace('/[^\d+]/', '', $rawPhone) ?? '';
        if (str_starts_with($cleaned, '+')) {
            $digits = substr($cleaned, 1);
            // Common E.164 handling: +1 (US/CA) vs 2-3 digit country codes
            if (str_starts_with($digits, '1') && strlen($digits) === 11) {
                return [
                    'country_code'  => '+1',
                    'primary_phone' => substr($digits, 1),
                ];
            }
            if (strlen($digits) > 10) {
                $ccLen = strlen($digits) - 10;
                $ccLen = max(1, min(3, $ccLen));
                return [
                    'country_code'  => '+' . substr($digits, 0, $ccLen),
                    'primary_phone' => substr($digits, $ccLen),
                ];
            }

            return [
                'country_code'  => '+1',
                'primary_phone' => $digits,
            ];
        }

        return [
            'country_code'  => strtoupper($country) === 'GB' ? '+44' : null,
            'primary_phone' => $cleaned,
        ];
    }

    protected function findExistingTenantCustomer(int $companyId, array $contactData): ?Customer
    {
        $phone = trim((string) ($contactData['primary_phone'] ?? ''));
        $email = trim((string) ($contactData['email'] ?? ''));

        if ($phone === '' && $email === '') {
            return null;
        }

        return Customer::where('company_id', $companyId)
            ->where('is_deleted', 0)
            ->where(function ($query) use ($phone, $email) {
                if ($phone !== '') {
                    $query->where('primary_phone', $phone);
                }
                if ($email !== '') {
                    if ($phone !== '') {
                        $query->orWhere('email', $email);
                    } else {
                        $query->where('email', $email);
                    }
                }
            })
            ->first();
    }

    /**
     * Merge GHL contact fields while preserving existing CRM notes, referral, and opt-outs.
     */
    protected function buildUpdatePayload(Customer $customer, array $contactData): array
    {
        return [
            'first_name'           => $contactData['first_name'] ?: $customer->first_name,
            'last_name'            => $contactData['last_name'] !== '' ? $contactData['last_name'] : $customer->last_name,
            'country_code'         => $contactData['country_code'] ?: $customer->country_code,
            'primary_phone'        => $contactData['primary_phone'] !== '' ? $contactData['primary_phone'] : $customer->primary_phone,
            'email'                => $contactData['email'] ?: $customer->email,
            'date_of_birth'        => $contactData['date_of_birth'] ?: $customer->date_of_birth,
            'zip'                  => $contactData['zip'] ?: $customer->zip,
            'address'              => $contactData['address'] ?: $customer->address,
            'private_notes'        => $customer->private_notes,
            'referred_by'          => $customer->referred_by,
            'show_booking_history' => $customer->show_booking_history,
        ];
    }

    protected function markLog(CrmSyncLog $log, string $status, ?string $message = null): CrmSyncLog
    {
        $log->status = $status;
        $log->error_message = $message;
        $log->synced_at = now();
        $log->save();

        return $log;
    }
}
