<?php

namespace App\Http\Controllers;

use App\Models\CrmIntegration;
use App\Models\CrmSyncLog;
use App\Services\Crm\GhlApiClient;
use App\Services\Crm\GhlSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CrmIntegrationController extends Controller
{
    public function __construct(
        protected GhlApiClient $ghlApiClient,
        protected GhlSyncService $ghlSyncService
    ) {
        $this->middleware(function ($request, $next) {
            if (!(auth()->user() && (auth()->user()->can('crm integrations') || auth()->user()->hasRole('admin')))) {
                abort(403);
            }

            return $next($request);
        });
    }

    /**
     * Display Settings -> Integrations page with GHL configuration, sync rules, and logs.
     */
    public function index(Request $request)
    {
        $companyId = auth()->user()->company_id;

        $ghlIntegration = CrmIntegration::forCompanyProvider($companyId, CrmIntegration::PROVIDER_GHL);
        $webhookUrl = url('/api/webhooks/crm/ghl/' . $ghlIntegration->webhook_token);
        $statusOptions = CrmIntegration::GHL_OPPORTUNITY_STATUSES;
        $pipelines = $ghlIntegration->getCachedPipelines();

        $logsQuery = CrmSyncLog::where('company_id', $companyId)
            ->where('provider', CrmIntegration::PROVIDER_GHL)
            ->with('customer')
            ->latest('id');

        if ($request->filled('log_status') && in_array($request->log_status, ['success', 'failed', 'skipped'], true)) {
            $logsQuery->where('status', $request->log_status);
        }

        $syncLogs = $logsQuery->paginate(15)->withQueryString();

        return view('settings.integrations', compact(
            'ghlIntegration',
            'webhookUrl',
            'statusOptions',
            'pipelines',
            'syncLogs'
        ));
    }

    /**
     * Verify and save tenant GoHighLevel Private Integration v2 credentials.
     */
    public function connectGhl(Request $request)
    {
        $companyId = auth()->user()->company_id;
        $integration = CrmIntegration::forCompanyProvider($companyId, CrmIntegration::PROVIDER_GHL);

        $rules = [
            'location_id'    => 'required|string|max:100',
            'private_token'  => ($integration->is_connected && $integration->getPrivateToken()) ? 'nullable|string|max:500' : 'required|string|max:500',
            'webhook_secret' => 'nullable|string|max:255',
        ];

        $validated = $request->validate($rules, [
            'location_id.required'   => 'Please enter your GoHighLevel Location ID.',
            'private_token.required' => 'Please enter your GoHighLevel Private Integration Token.',
        ]);

        $token = !empty($validated['private_token'])
            ? trim($validated['private_token'])
            : (string) $integration->getPrivateToken();

        $locationId = trim($validated['location_id']);

        $verification = $this->ghlApiClient->verifyLocation($token, $locationId);
        if (!$verification['success']) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $verification['message'],
                ], 422);
            }

            return back()->withInput()->with('error', $verification['message']);
        }

        $pipelinesRes = $this->ghlApiClient->getPipelines($token, $locationId);
        $syncRules = $integration->sync_rules ?? [];
        $pipelineWarning = null;

        if ($pipelinesRes['success']) {
            $syncRules['cached_pipelines'] = $pipelinesRes['pipelines'];
            $syncRules['pipelines_refreshed_at'] = now()->toIso8601String();
        } else {
            $pipelineWarning = 'Location connected, but pipelines could not be loaded: '
                . $pipelinesRes['message']
                . ' Ensure your GHL Private Integration Token includes the opportunities.readonly and contacts.readonly scopes.';
        }

        $existingSecret = $integration->getWebhookSecret();
        $webhookSecret = $request->filled('webhook_secret')
            ? trim((string) $validated['webhook_secret'])
            : ($request->has('clear_webhook_secret') ? null : $existingSecret);

        $integration->update([
            'is_connected'           => true,
            'external_location_id'   => $verification['location']['id'] ?? $locationId,
            'external_location_name' => $verification['location']['name'] ?? 'Connected Location',
            'external_location_meta' => $verification['location'],
            'credentials'            => [
                'private_token'  => $token,
                'webhook_secret' => $webhookSecret,
            ],
            'sync_rules'             => $syncRules,
        ]);

        $message = 'GoHighLevel connected successfully (' . ($integration->external_location_name) . ').';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'     => true,
                'message'     => $message,
                'warning'     => $pipelineWarning,
                'integration' => [
                    'location_id'   => $integration->external_location_id,
                    'location_name' => $integration->external_location_name,
                    'location_meta' => $integration->external_location_meta,
                ],
                'pipelines'   => $integration->getCachedPipelines(),
            ]);
        }

        $redirect = back()->with('success', $message)->with('active_tab', 'connection');
        if ($pipelineWarning) {
            $redirect->with('warning', $pipelineWarning);
        }

        return $redirect;
    }

    /**
     * Disconnect GoHighLevel integration for the current tenant.
     */
    public function disconnectGhl(Request $request)
    {
        $companyId = auth()->user()->company_id;
        $integration = CrmIntegration::forCompanyProvider($companyId, CrmIntegration::PROVIDER_GHL);

        $integration->update([
            'is_connected'           => false,
            'sync_enabled'           => false,
            'credentials'            => null,
            'external_location_meta' => null,
        ]);

        $message = 'GoHighLevel integration disconnected.';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    /**
     * Save customer synchronization enablement and opportunity status/stage conditions.
     */
    public function updateGhlSyncRules(Request $request)
    {
        $companyId = auth()->user()->company_id;
        $integration = CrmIntegration::forCompanyProvider($companyId, CrmIntegration::PROVIDER_GHL);

        $allowedStatuses = array_keys(CrmIntegration::GHL_OPPORTUNITY_STATUSES);

        $validated = $request->validate([
            'sync_enabled'         => 'nullable|boolean',
            'statuses'             => 'nullable|array',
            'statuses.*'           => 'in:' . implode(',', $allowedStatuses),
            'pipeline_stage_ids'   => 'nullable|array',
            'pipeline_stage_ids.*' => 'string|max:100',
        ]);

        $syncEnabled = $request->boolean('sync_enabled');
        $statuses = array_values(array_unique($validated['statuses'] ?? []));
        $stageIds = array_values(array_unique(array_filter($validated['pipeline_stage_ids'] ?? [])));

        if ($syncEnabled && empty($statuses) && empty($stageIds)) {
            $err = 'Select at least one opportunity status or pipeline stage before enabling synchronization.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $err], 422);
            }

            return back()->with('error', $err)->with('active_tab', 'sync');
        }

        $syncRules = $integration->sync_rules ?? [];
        $syncRules['statuses'] = $statuses;
        $syncRules['pipeline_stage_ids'] = $stageIds;

        $integration->update([
            'sync_enabled' => $syncEnabled,
            'sync_rules'   => $syncRules,
        ]);

        $message = 'GoHighLevel synchronization rules updated.';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return back()->with('success', $message)->with('active_tab', 'sync');
    }

    /**
     * Fast AJAX toggle for enabling/disabling GHL customer synchronization.
     */
    public function toggleGhlSync(Request $request)
    {
        $companyId = auth()->user()->company_id;
        $integration = CrmIntegration::forCompanyProvider($companyId, CrmIntegration::PROVIDER_GHL);

        $syncEnabled = $request->boolean('sync_enabled');

        if ($syncEnabled && !$integration->is_connected) {
            return response()->json([
                'success'      => false,
                'sync_enabled' => false,
                'message'      => 'Please connect your GoHighLevel account first.',
            ], 422);
        }

        $integration->update([
            'sync_enabled' => $syncEnabled,
        ]);

        $hasRules = !empty($integration->getSelectedStatuses()) || !empty($integration->getSelectedPipelineStageIds());
        $warning = ($syncEnabled && !$hasRules)
            ? 'Auto-sync enabled, but no qualifying status or pipeline stage is selected yet.'
            : null;

        return response()->json([
            'success'      => true,
            'sync_enabled' => (bool) $integration->sync_enabled,
            'warning'      => $warning,
            'message'      => $integration->sync_enabled
                ? 'GoHighLevel customer auto-sync is now ENABLED.'
                : 'GoHighLevel customer auto-sync is now PAUSED.',
        ]);
    }

    /**
     * Dynamically fetch and cache latest GHL pipelines and stages for the current tenant.
     */
    public function refreshGhlPipelines(Request $request)
    {
        $companyId = auth()->user()->company_id;
        $integration = CrmIntegration::forCompanyProvider($companyId, CrmIntegration::PROVIDER_GHL);

        if (!$integration->is_connected || empty($integration->getPrivateToken()) || empty($integration->external_location_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Please connect GoHighLevel before refreshing pipelines and stages.',
            ], 422);
        }

        $res = $this->ghlApiClient->getPipelines(
            $integration->getPrivateToken(),
            $integration->external_location_id
        );

        if (!$res['success']) {
            return response()->json([
                'success' => false,
                'message' => $res['message'],
            ], 422);
        }

        $syncRules = $integration->sync_rules ?? [];
        $syncRules['cached_pipelines'] = $res['pipelines'];
        $syncRules['pipelines_refreshed_at'] = now()->toIso8601String();

        $integration->update(['sync_rules' => $syncRules]);

        return response()->json([
            'success'   => true,
            'message'   => 'GHL pipelines and stages refreshed.',
            'pipelines' => $res['pipelines'],
        ]);
    }

    /**
     * Rotate the per-tenant GHL webhook token.
     */
    public function regenerateGhlWebhookToken(Request $request)
    {
        $companyId = auth()->user()->company_id;
        $integration = CrmIntegration::forCompanyProvider($companyId, CrmIntegration::PROVIDER_GHL);

        $integration->update([
            'webhook_token' => Str::random(48),
        ]);

        $webhookUrl = url('/api/webhooks/crm/ghl/' . $integration->webhook_token);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'     => true,
                'message'     => 'Webhook URL regenerated.',
                'webhook_url' => $webhookUrl,
            ]);
        }

        return back()->with('success', 'Webhook URL regenerated.');
    }

    /**
     * Retry a failed/skipped GHL synchronization log entry for the current tenant.
     */
    public function retryGhlLog(Request $request, int $id)
    {
        $companyId = auth()->user()->company_id;

        $log = CrmSyncLog::where('company_id', $companyId)
            ->where('provider', CrmIntegration::PROVIDER_GHL)
            ->findOrFail($id);

        $integration = CrmIntegration::forCompanyProvider($companyId, CrmIntegration::PROVIDER_GHL);

        $payload = $log->payload ?? [];
        if (empty($payload['opportunityId']) && !empty($log->external_opportunity_id)) {
            $payload['opportunityId'] = $log->external_opportunity_id;
        }
        if (empty($payload['contactId']) && !empty($log->external_contact_id)) {
            $payload['contactId'] = $log->external_contact_id;
        }
        if (empty($payload['locationId']) && !empty($log->external_location_id)) {
            $payload['locationId'] = $log->external_location_id;
        }

        $updatedLog = $this->ghlSyncService->processWebhook($integration, $payload, $log);

        $isSuccess = $updatedLog->status === CrmSyncLog::STATUS_SUCCESS;
        $message = $isSuccess
            ? 'Synchronization retried successfully (Customer #' . $updatedLog->customer_id . ').'
            : ('Retry completed with status "' . $updatedLog->status . '": ' . ($updatedLog->error_message ?? 'Check details.'));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => $isSuccess,
                'status'  => $updatedLog->status,
                'message' => $message,
                'log'     => $updatedLog->fresh('customer'),
            ], $isSuccess ? 200 : 422);
        }

        return back()->with($isSuccess ? 'success' : 'error', $message);
    }
}
