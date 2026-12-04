@extends('layouts.admin')

@section('title', 'Integrations | ' . (auth()->user()->companySetting->site_name ?? Session::get('site_name')))

@section('pagescript')
<script src="{{ asset('js/select2.js') }}"></script>
@stop

@section('content')
<div class="main-panel">
    <div class="content-wrapper">
        <!-- Page Header & Breadcrumbs -->
        <div class="page-header d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 class="page-title font-weight-bold mb-1">
                    <i class="fas fa-plug mr-2 text-primary"></i> CRM Integrations
                </h3>
                <p class="text-muted small mb-0">
                    Connect third-party CRM platforms to automatically sync qualified opportunities into your Customers module.
                </p>
            </div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb bg-transparent p-0 mb-0">
                    <li class="breadcrumb-item"><a href="{{ url('home') }}">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="{{ url('theme-settings') }}">Settings</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Integrations</li>
                </ol>
            </nav>
        </div>

        <!-- CRM Providers Overview Cards -->
        <div class="row mb-4">
            <!-- GoHighLevel Card -->
            <div class="col-lg-8 col-12 mb-3 mb-lg-0">
                <div class="card h-100 border-0 shadow-sm" style="border-radius: 14px; background: linear-gradient(135deg, #ffffff 0%, #f8faff 100%); border-left: 5px solid #4b49ac !important;">
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center">
                            <div class="d-flex align-items-center mb-2 mb-md-0">
                                <div class="mr-3" style="width: 50px; height: 50px; border-radius: 12px; background: rgba(75, 73, 172, 0.12); display: flex; align-items: center; justify-content: center;">
                                    <i class="fas fa-exchange-alt fa-lg text-primary"></i>
                                </div>
                                <div>
                                    <div class="d-flex align-items-center mb-1">
                                        <h5 class="font-weight-bold mb-0 text-dark">GoHighLevel (Private Integration v2)</h5>
                                        <span id="ghl-status-badge" class="badge ml-2 px-2 py-1 {{ $ghlIntegration->is_connected ? 'badge-success' : 'badge-secondary' }}">
                                            {{ $ghlIntegration->is_connected ? 'Connected' : 'Disconnected' }}
                                        </span>
                                        @if($ghlIntegration->is_connected && $ghlIntegration->sync_enabled)
                                            <span id="ghl-sync-badge" class="badge badge-info ml-1 px-2 py-1">Auto-Sync Active</span>
                                        @elseif($ghlIntegration->is_connected)
                                            <span id="ghl-sync-badge" class="badge badge-warning ml-1 px-2 py-1">Sync Paused</span>
                                        @endif
                                    </div>
                                    <p class="text-muted small mb-0" id="ghl-location-summary">
                                        @if($ghlIntegration->is_connected)
                                            Location: <strong>{{ $ghlIntegration->external_location_name ?? 'Connected Location' }}</strong>
                                            (<code>{{ $ghlIntegration->external_location_id }}</code>)
                                            @if($ghlIntegration->last_synced_at)
                                                &bull; Last synced {{ $ghlIntegration->last_synced_at->diffForHumans() }}
                                            @endif
                                        @else
                                            Sync qualified or won GHL opportunities directly into your existing Customers table without duplicates.
                                        @endif
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Future Zoho CRM Placeholder Card -->
            <div class="col-lg-4 col-12">
                <div class="card h-100 border-0 shadow-sm" style="border-radius: 14px; background: #fbfbfd;">
                    <div class="card-body p-4 d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center">
                            <div class="mr-3" style="width: 44px; height: 44px; border-radius: 10px; background: rgba(121, 120, 233, 0.12); display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-layer-group text-primary"></i>
                            </div>
                            <div>
                                <h6 class="font-weight-bold mb-1 text-dark">Zoho CRM</h6>
                                <p class="text-muted small mb-0">Multi-CRM customer source ready</p>
                            </div>
                        </div>
                        <span class="badge badge-light border text-muted px-2 py-1">Coming Soon</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- GoHighLevel Configuration Tabs Card -->
        @php
            $activeTab = session('active_tab');
            if (!$activeTab) {
                $activeTab = (request()->has('log_status') || request()->has('page')) ? 'history' : 'connection';
            }
        @endphp
        <div class="card border-0 shadow-sm" style="border-radius: 14px;">
            <div class="card-header bg-white pt-3 pb-0 border-bottom">
                <ul class="nav nav-pills nav-pills-success border-0" id="ghlIntegrationTabs" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link {{ $activeTab === 'connection' ? 'active' : '' }} font-weight-bold"
                           id="tab-ghl-connection"
                           data-toggle="pill"
                           href="#pane-ghl-connection"
                           role="tab"
                           aria-controls="pane-ghl-connection"
                           aria-selected="{{ $activeTab === 'connection' ? 'true' : 'false' }}">
                            <i class="fas fa-link mr-1"></i> Connection Settings
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $activeTab === 'sync' ? 'active' : '' }} font-weight-bold"
                           id="tab-ghl-sync"
                           data-toggle="pill"
                           href="#pane-ghl-sync"
                           role="tab"
                           aria-controls="pane-ghl-sync"
                           aria-selected="{{ $activeTab === 'sync' ? 'true' : 'false' }}">
                            <i class="fas fa-sliders-h mr-1"></i> Customer Sync Rules
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $activeTab === 'history' ? 'active' : '' }} font-weight-bold"
                           id="tab-ghl-history"
                           data-toggle="pill"
                           href="#pane-ghl-history"
                           role="tab"
                           aria-controls="pane-ghl-history"
                           aria-selected="{{ $activeTab === 'history' ? 'true' : 'false' }}">
                            <i class="fas fa-history mr-1"></i> Synchronization History
                            @php
                                $failedCount = $syncLogs->where('status', 'failed')->count();
                            @endphp
                            @if($failedCount > 0)
                                <span class="badge badge-danger ml-1">{{ $failedCount }}</span>
                            @endif
                        </a>
                    </li>
                </ul>
            </div>

            <div class="card-body p-4">
                <div class="tab-content border-0 p-0">
                    <!-- 1. CONNECTION SETTINGS TAB -->
                    <div class="tab-pane fade {{ $activeTab === 'connection' ? 'show active' : '' }}" id="pane-ghl-connection" role="tabpanel">
                        <div class="row">
                            <div class="col-lg-7 col-12 mb-4 mb-lg-0">
                                <h6 class="font-weight-bold text-dark mb-3">
                                    <i class="fas fa-key text-primary mr-1"></i> GoHighLevel Private Integration v2 Credentials
                                </h6>

                                <form id="ghlConnectForm" action="{{ route('integrations.ghl.connect') }}" method="POST">
                                    @csrf
                                    <div class="form-group mb-3">
                                        <label for="ghl_location_id" class="small font-weight-bold">
                                            GHL Location ID <span class="text-danger">*</span>
                                        </label>
                                        <input type="text"
                                               id="ghl_location_id"
                                               name="location_id"
                                               class="form-control font-monospace"
                                               placeholder="e.g. ve9EPM428h8vShlRW1KT"
                                               value="{{ old('location_id', $ghlIntegration->external_location_id) }}"
                                               required>
                                        <small class="text-muted">Found in your GHL Sub-Account → Settings → Business Profile.</small>
                                    </div>

                                    <div class="form-group mb-3">
                                        <label for="ghl_private_token" class="small font-weight-bold">
                                            Private Integration Token (v2)
                                            @if(!$ghlIntegration->is_connected)
                                                <span class="text-danger">*</span>
                                            @endif
                                        </label>
                                        <input type="password"
                                               id="ghl_private_token"
                                               name="private_token"
                                               class="form-control font-monospace"
                                               placeholder="{{ $ghlIntegration->is_connected ? '•••••••••••••••• (Saved encrypted — enter new token to replace)' : 'pit-xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx' }}"
                                               {{ $ghlIntegration->is_connected ? '' : 'required' }}>
                                        <small class="text-muted">
                                            Create inside GHL Sub-Account → Settings → Private Integrations (scopes: <code>locations.readonly</code>, <code>opportunities.readonly</code>, <code>contacts.readonly</code>). Stored encrypted per tenant.
                                        </small>
                                    </div>

                                    <div class="form-group mb-4">
                                        <label for="ghl_webhook_secret" class="small font-weight-bold">
                                            Webhook Secret (Optional, Recommended)
                                        </label>
                                        <input type="password"
                                               id="ghl_webhook_secret"
                                               name="webhook_secret"
                                               class="form-control font-monospace"
                                               placeholder="{{ $ghlIntegration->getWebhookSecret() ? '•••••••••••• (Saved encrypted — enter to update)' : 'Optional shared secret sent in X-Webhook-Secret header' }}">
                                        <small class="text-muted">
                                            If set, incoming webhooks must provide this secret via <code>X-Webhook-Secret</code> header or <code>X-Wh-Signature</code> HMAC-SHA256.
                                        </small>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center">
                                        <button type="submit" class="btn btn-primary font-weight-bold px-4 mr-2 mb-2" id="btnConnectGhl">
                                            <i class="fas fa-plug mr-1"></i>
                                            {{ $ghlIntegration->is_connected ? 'Verify & Update Connection' : 'Connect GoHighLevel' }}
                                        </button>

                                        @if($ghlIntegration->is_connected)
                                            <button type="button" class="btn btn-outline-danger font-weight-bold px-3 mb-2" id="btnDisconnectGhl">
                                                <i class="fas fa-unlink mr-1"></i> Disconnect
                                            </button>
                                        @endif
                                    </div>
                                </form>

                                @if($ghlIntegration->is_connected)
                                    <form id="ghlDisconnectForm" action="{{ route('integrations.ghl.disconnect') }}" method="POST" class="d-none">
                                        @csrf
                                    </form>
                                @endif
                            </div>

                            <!-- Connected Location Info & Webhook Endpoint Box -->
                            <div class="col-lg-5 col-12">
                                <div class="card border shadow-none mb-3" style="border-radius: 12px; background-color: #f8f9fc;">
                                    <div class="card-body p-3">
                                        <h6 class="font-weight-bold text-dark mb-2">
                                            <i class="fas fa-building text-primary mr-1"></i> Connected Location Details
                                        </h6>
                                        @if($ghlIntegration->is_connected)
                                            @php $meta = $ghlIntegration->external_location_meta ?? []; @endphp
                                            <ul class="list-unstyled small mb-0">
                                                <li class="mb-1"><strong>Name:</strong> {{ $ghlIntegration->external_location_name ?? 'N/A' }}</li>
                                                <li class="mb-1"><strong>Location ID:</strong> <code>{{ $ghlIntegration->external_location_id }}</code></li>
                                                @if(!empty($meta['email']))
                                                    <li class="mb-1"><strong>Email:</strong> {{ $meta['email'] }}</li>
                                                @endif
                                                @if(!empty($meta['phone']))
                                                    <li class="mb-1"><strong>Phone:</strong> {{ $meta['phone'] }}</li>
                                                @endif
                                                @if(!empty($meta['timezone']))
                                                    <li class="mb-0"><strong>Timezone:</strong> {{ $meta['timezone'] }}</li>
                                                @endif
                                            </ul>
                                        @else
                                            <p class="text-muted small mb-0">
                                                No GoHighLevel sub-account connected yet. Enter your Location ID and Private Integration Token to verify and connect.
                                            </p>
                                        @endif
                                    </div>
                                </div>

                                <div class="card border shadow-none" style="border-radius: 12px; background-color: #f8f9fc;">
                                    <div class="card-body p-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <h6 class="font-weight-bold text-dark mb-0">
                                                <i class="fas fa-satellite-dish text-primary mr-1"></i> Tenant Webhook Endpoint
                                            </h6>
                                            <button type="button" class="btn btn-xs btn-outline-secondary" id="btnRegenerateWebhook" title="Regenerate Webhook URL">
                                                <i class="fas fa-sync-alt"></i> Rotate URL
                                            </button>
                                        </div>
                                        <p class="text-muted small mb-2">
                                            Point your GHL Workflow (Opportunity Status / Stage Changed → Custom Webhook) to this unique tenant URL:
                                        </p>
                                        <div class="input-group input-group-sm mb-2">
                                            <input type="text" id="ghlWebhookUrlInput" class="form-control font-monospace bg-white" value="{{ $webhookUrl }}" readonly>
                                            <div class="input-group-append">
                                                <button class="btn btn-outline-primary" type="button" id="btnCopyWebhookUrl">
                                                    <i class="far fa-copy mr-1"></i> Copy
                                                </button>
                                            </div>
                                        </div>
                                        <small class="text-muted d-block">
                                            Expected JSON fields: <code>opportunityId</code> (or <code>id</code>), <code>locationId</code>, and optionally <code>contactId</code>.
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. CUSTOMER SYNCHRONIZATION SETTINGS TAB -->
                    <div class="tab-pane fade {{ $activeTab === 'sync' ? 'show active' : '' }}" id="pane-ghl-sync" role="tabpanel">
                        <form id="ghlSyncRulesForm" action="{{ route('integrations.ghl.sync_rules') }}" method="POST">
                            @csrf
                            <div class="d-flex flex-wrap justify-content-between align-items-center p-3 mb-4 border rounded" style="background: #f8faff; border-radius: 12px;">
                                <div class="mb-2 mb-md-0 pr-3">
                                    <div class="d-flex align-items-center mb-1">
                                        <h6 class="font-weight-bold text-dark mb-0">Enable Customer Synchronization</h6>
                                        <span id="ghl-sync-inline-badge" class="badge ml-2 px-2 py-1 {{ $ghlIntegration->sync_enabled ? 'badge-success' : 'badge-secondary' }}">
                                            {{ $ghlIntegration->sync_enabled ? 'Enabled' : 'Paused' }}
                                        </span>
                                    </div>
                                    <p class="text-muted small mb-0">
                                        When enabled, matching GoHighLevel opportunities automatically create or update records in your Customers table.
                                    </p>
                                </div>
                                <label class="switch mb-0 flex-shrink-0" style="min-width: 60px; height: 34px;" for="ghl_sync_enabled">
                                    <input type="checkbox" name="sync_enabled" id="ghl_sync_enabled" value="1" {{ $ghlIntegration->sync_enabled ? 'checked' : '' }}>
                                    <span class="slider round"></span>
                                </label>
                            </div>

                            <div class="row">
                                <!-- Opportunity Statuses -->
                                <div class="col-md-5 col-12 mb-4">
                                    <label class="small font-weight-bold text-dark">
                                        Qualifying Opportunity Statuses
                                    </label>
                                    @php $selectedStatuses = $ghlIntegration->getSelectedStatuses(); @endphp
                                    {{-- <select name="statuses[]" id="ghl_statuses" class="js-example-basic-multiple w-100" multiple="multiple"> --}}
                                    <select name="statuses[]" id="ghl_statuses" class="form-control">
                                        @foreach($statusOptions as $statusKey => $statusLabel)
                                            <option value="{{ $statusKey }}" {{ in_array($statusKey, $selectedStatuses, true) ? 'selected' : '' }}>
                                                {{ $statusLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-muted d-block mt-1">
                                        Sync when an opportunity enters any selected status (e.g., <strong>Won</strong>).
                                    </small>
                                </div>

                                <!-- Pipeline Stages -->
                                {{-- <div class="col-md-7 col-12 mb-4">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="small font-weight-bold text-dark mb-0">
                                            Qualifying Pipeline Stages
                                        </label>
                                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" id="btnRefreshPipelines" {{ $ghlIntegration->is_connected ? '' : 'disabled' }}>
                                            <i class="fas fa-sync-alt mr-1"></i> Refresh Statuses / Stages
                                        </button>
                                    </div>
                                    @php $selectedStages = $ghlIntegration->getSelectedPipelineStageIds(); @endphp
                                    <select name="pipeline_stage_ids[]" id="ghl_pipeline_stages" class="js-example-basic-multiple w-100" multiple="multiple">
                                        @foreach($pipelines as $pipeline)
                                            <optgroup label="{{ $pipeline['name'] ?? 'Pipeline' }}">
                                                @foreach(($pipeline['stages'] ?? []) as $stage)
                                                    <option value="{{ $stage['id'] }}" {{ in_array($stage['id'], $selectedStages, true) ? 'selected' : '' }}>
                                                        {{ $pipeline['name'] }} → {{ $stage['name'] }}
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                    <small class="text-muted d-block mt-1" id="pipelines-refreshed-hint">
                                        Matches if the opportunity status <strong>OR</strong> pipeline stage matches any selection above.
                                        @if(!empty($ghlIntegration->sync_rules['pipelines_refreshed_at']))
                                            Last fetched: {{ \Carbon\Carbon::parse($ghlIntegration->sync_rules['pipelines_refreshed_at'])->diffForHumans() }}.
                                        @elseif(empty($pipelines))
                                            Connect GoHighLevel and click <strong>Refresh Statuses / Stages</strong> to load your pipelines.
                                        @endif
                                    </small>
                                </div> --}}
                            </div>

                            <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                                <small class="text-muted">
                                    <i class="fas fa-info-circle text-primary mr-1"></i>
                                    Deduplication is enforced per GHL Contact ID, phone, and email — multiple opportunities for one contact never create duplicate customers.
                                </small>
                                <button type="submit" class="btn btn-primary font-weight-bold px-4" id="btnSaveSyncRules">
                                    <i class="fas fa-save mr-1"></i> Save Sync Rules
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- 3. SYNCHRONIZATION HISTORY TAB -->
                    <div class="tab-pane fade {{ $activeTab === 'history' ? 'show active' : '' }}" id="pane-ghl-history" role="tabpanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                            <h6 class="font-weight-bold text-dark mb-2 mb-md-0">
                                Recent Opportunity Synchronization Events
                            </h6>
                            <form method="GET" action="{{ route('integrations.index') }}" class="form-inline">
                                <label for="log_status" class="small font-weight-bold mr-2">Status:</label>
                                <select name="log_status" id="log_status" class="form-control form-control-sm mr-2" onchange="this.form.submit()">
                                    <option value="">All</option>
                                    <option value="success" {{ request('log_status') === 'success' ? 'selected' : '' }}>Success</option>
                                    <option value="failed" {{ request('log_status') === 'failed' ? 'selected' : '' }}>Failed</option>
                                    <option value="skipped" {{ request('log_status') === 'skipped' ? 'selected' : '' }}>Skipped</option>
                                </select>
                                @if(request()->filled('log_status'))
                                    <a href="{{ route('integrations.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                                @endif
                            </form>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr class="bg-primary text-white">
                                        <th>GHL Contact</th>
                                        <th>GHL Opportunity ID</th>
                                        <th>Matched Status / Stage</th>
                                        <th>CRM Customer ID</th>
                                        <th>Sync Date</th>
                                        <th>Status</th>
                                        <th class="text-center">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($syncLogs as $log)
                                        <tr id="sync-log-row-{{ $log->id }}">
                                            <td>
                                                <div class="font-weight-bold text-dark">{{ $log->external_contact_name ?: 'Unknown Contact' }}</div>
                                                @if($log->external_contact_id)
                                                    <small class="text-muted font-monospace">{{ $log->external_contact_id }}</small>
                                                @endif
                                            </td>
                                            <td class="font-monospace small">{{ $log->external_opportunity_id ?: '—' }}</td>
                                            <td class="small">{{ $log->matched_condition ?: '—' }}</td>
                                            <td>
                                                @if($log->customer_id)
                                                    <a href="{{ url('bookings-history', $log->customer_id) }}" class="badge badge-light border text-primary font-weight-bold">
                                                        #{{ $log->customer_id }}
                                                    </a>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="small">
                                                {{ ($log->synced_at ?? $log->created_at)?->format('Y-m-d H:i') }}
                                            </td>
                                            <td>
                                                @if($log->status === 'success')
                                                    <span class="badge badge-success px-2 py-1">Success</span>
                                                @elseif($log->status === 'failed')
                                                    <span class="badge badge-danger px-2 py-1">Failed</span>
                                                @else
                                                    <span class="badge badge-secondary px-2 py-1">Skipped</span>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                @if($log->error_message)
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-info btn-view-sync-error"
                                                            data-error="{{ e($log->error_message) }}"
                                                            data-opportunity="{{ e($log->external_opportunity_id) }}"
                                                            title="View Details">
                                                        <i class="fas fa-info-circle"></i>
                                                    </button>
                                                @endif

                                                @if($log->status !== 'success' && (!empty($log->external_opportunity_id) || !empty($log->payload)))
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-primary btn-retry-sync"
                                                            data-url="{{ route('integrations.ghl.retry_log', $log->id) }}"
                                                            title="Retry Synchronization">
                                                        <i class="fas fa-redo"></i> Retry
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">
                                                No GoHighLevel synchronization events recorded yet.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-3">
                            {{ $syncLogs->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Error Details Modal -->
<div class="modal fade" id="syncErrorModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold">
                    <i class="fas fa-exclamation-circle text-warning mr-1"></i> Synchronization Details
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-1">Opportunity ID: <code id="modal-opp-id"></code></p>
                <div class="p-3 rounded bg-light border small text-dark" id="modal-error-message" style="white-space: pre-wrap;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function ($) {
    function toastSuccess(msg) {
        iziToast.success({ title: 'Success', message: msg, position: 'bottomRight', timeout: 4500 });
    }

    function toastError(msg) {
        iziToast.error({ title: 'Error', message: msg, position: 'bottomRight', timeout: 6000 });
    }

    function renderPipelinesSelect(pipelines, selectedIds) {
        var $select = $('#ghl_pipeline_stages');
        $select.empty();

        $.each(pipelines || [], function (_, pipeline) {
            var $group = $('<optgroup>').attr('label', pipeline.name || 'Pipeline');
            $.each(pipeline.stages || [], function (_, stage) {
                var isSelected = selectedIds.indexOf(String(stage.id)) !== -1;
                var $opt = $('<option>')
                    .val(stage.id)
                    .text((pipeline.name || 'Pipeline') + ' → ' + (stage.name || stage.id))
                    .prop('selected', isSelected);
                $group.append($opt);
            });
            $select.append($group);
        });

        $select.trigger('change');
    }

    // Instant AJAX toggle for Enable Customer Synchronization switch
    $('#ghl_sync_enabled').on('change', function () {
        var $checkbox = $(this);
        var desired = $checkbox.is(':checked') ? 1 : 0;

        $checkbox.prop('disabled', true);

        $.post("{{ route('integrations.ghl.toggle_sync') }}", {
            _token: "{{ csrf_token() }}",
            sync_enabled: desired
        })
            .done(function (res) {
                var active = !!res.sync_enabled;
                $checkbox.prop('checked', active);

                if (active) {
                    $('#ghl-sync-inline-badge').removeClass('badge-secondary').addClass('badge-success').text('Enabled');
                    $('#ghl-sync-badge').removeClass('badge-warning').addClass('badge-info').text('Auto-Sync Active');
                } else {
                    $('#ghl-sync-inline-badge').removeClass('badge-success').addClass('badge-secondary').text('Paused');
                    $('#ghl-sync-badge').removeClass('badge-info').addClass('badge-warning').text('Sync Paused');
                }

                toastSuccess(res.message || 'Sync status updated.');
                if (res.warning) {
                    iziToast.warning({ title: 'Notice', message: res.warning, position: 'bottomRight', timeout: 6000 });
                }
            })
            .fail(function (xhr) {
                $checkbox.prop('checked', !desired);
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not update synchronization status.';
                toastError(msg);
            })
            .always(function () {
                $checkbox.prop('disabled', false);
            });
    });

    // Re-init Select2 when switching to Sync Rules tab so width calculates properly
    if ($('#pane-ghl-sync').hasClass('active')) {
        $('.js-example-basic-multiple').select2({ width: '100%', dropdownAutoWidth: false });
    }
    $('a[data-toggle="pill"], a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
        if ($(e.target).attr('href') === '#pane-ghl-sync') {
            $('.js-example-basic-multiple').select2({ width: '100%', dropdownAutoWidth: false });
        }
    });

    // Copy Webhook URL
    $('#btnCopyWebhookUrl').on('click', function () {
        var input = document.getElementById('ghlWebhookUrlInput');
        input.select();
        input.setSelectionRange(0, 99999);
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(input.value).then(function () {
                toastSuccess('Webhook URL copied to clipboard.');
            });
        } else {
            document.execCommand('copy');
            toastSuccess('Webhook URL copied to clipboard.');
        }
    });

    // Rotate Webhook URL
    $('#btnRegenerateWebhook').on('click', function () {
        if (!confirm('Regenerating the webhook URL will invalidate the previous URL in GoHighLevel. Continue?')) {
            return;
        }
        var $btn = $(this).prop('disabled', true);
        $.post("{{ route('integrations.ghl.regenerate_webhook') }}", { _token: "{{ csrf_token() }}" })
            .done(function (res) {
                $('#ghlWebhookUrlInput').val(res.webhook_url);
                toastSuccess(res.message);
            })
            .fail(function () {
                toastError('Failed to regenerate webhook URL.');
            })
            .always(function () {
                $btn.prop('disabled', false);
            });
    });

    // Disconnect GHL
    $('#btnDisconnectGhl').on('click', function () {
        if (confirm('Disconnect GoHighLevel integration for this company?')) {
            $('#ghlDisconnectForm').submit();
        }
    });

    // Refresh Pipelines & Stages dynamically via AJAX
    $('#btnRefreshPipelines').on('click', function () {
        var $btn = $(this);
        var originalHtml = $btn.html();
        var currentSelected = $('#ghl_pipeline_stages').val() || [];

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Refreshing...');

        $.post("{{ route('integrations.ghl.refresh_pipelines') }}", { _token: "{{ csrf_token() }}" })
            .done(function (res) {
                renderPipelinesSelect(res.pipelines, currentSelected);
                $('#pipelines-refreshed-hint').html('Statuses and stages refreshed just now.');
                toastSuccess(res.message || 'Pipelines refreshed.');
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Unable to refresh pipelines.';
                toastError(msg);
            })
            .always(function () {
                $btn.prop('disabled', false).html(originalHtml);
            });
    });

    // View Error Modal
    $(document).on('click', '.btn-view-sync-error', function () {
        $('#modal-opp-id').text($(this).data('opportunity') || 'N/A');
        $('#modal-error-message').text($(this).data('error') || 'No additional details.');
        $('#syncErrorModal').modal('show');
    });

    // Retry Failed/Skipped Sync Log
    $(document).on('click', '.btn-retry-sync', function () {
        var $btn = $(this);
        var url = $btn.data('url');
        var originalHtml = $btn.html();

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

        $.post(url, { _token: "{{ csrf_token() }}" })
            .done(function (res) {
                toastSuccess(res.message || 'Synchronization retried.');
                setTimeout(function () { window.location.reload(); }, 800);
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Retry failed.';
                toastError(msg);
                $btn.prop('disabled', false).html(originalHtml);
            });
    });
})(jQuery);
</script>
@endpush
