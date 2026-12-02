<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmIntegration;
use App\Services\Crm\GhlSyncService;
use Illuminate\Http\Request;

class GhlWebhookController extends Controller
{
    public function __construct(
        protected GhlSyncService $ghlSyncService
    ) {}

    /**
     * Receive and process tenant-scoped GoHighLevel v2 opportunity webhooks.
     */
    public function handle(Request $request, string $webhookToken)
    {
        $integration = CrmIntegration::where('webhook_token', $webhookToken)
            ->where('provider', CrmIntegration::PROVIDER_GHL)
            ->first();

        if (!$integration) {
            return response()->json([
                'success' => false,
                'message' => 'Integration webhook endpoint not found.',
            ], 404);
        }

        if (!$this->ghlSyncService->verifyWebhookRequest($integration, $request)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid webhook signature or secret.',
            ], 401);
        }

        $log = $this->ghlSyncService->processWebhook($integration, $request->all());

        return response()->json([
            'success'           => $log->status !== 'failed',
            'status'            => $log->status,
            'sync_log_id'       => $log->id,
            'customer_id'       => $log->customer_id,
            'matched_condition' => $log->matched_condition,
            'message'           => $log->error_message ?? 'Webhook processed.',
        ]);
    }
}
