@extends('layouts.admin')

@section('title', 'Review Form Builder | ' . Session::get('site_name'))

@push('styles')
<style>
    .builder-palette-btn {
        border-radius: 8px;
        font-weight: 600;
        font-size: 12px;
        padding: 7px 12px;
        transition: all 0.15s ease;
    }
    .builder-palette-btn:hover {
        transform: translateY(-1px);
    }
    .builder-block-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        margin-bottom: 12px;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, opacity 0.15s ease;
    }
    .builder-block-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
    }
    .builder-block-card.dragging {
        opacity: 0.45;
        border: 2px dashed #4b49ac;
    }
    .builder-block-card.drag-over {
        border-top: 3px solid #4b49ac;
    }
    .drag-handle {
        cursor: grab;
        color: #94a3b8;
        padding: 4px 8px 4px 0;
        user-select: none;
    }
    .drag-handle:active {
        cursor: grabbing;
        color: #4b49ac;
    }
    .block-type-pill {
        font-size: 11px;
        font-weight: 600;
        padding: 2px 8px;
        border-radius: 20px;
        background: #eef2ff;
        color: #4b49ac;
    }
    .block-type-pill.system-pill {
        background: #f1f5f9;
        color: #475569;
    }
</style>
@endpush

@section('content')
<div class="main-panel">
    <div class="content-wrapper">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center mb-4">
            <div>
                <h3 class="page-title font-weight-bold mb-1">
                    <i class="fas fa-star-half-alt text-primary mr-2"></i> Customer Review Form Builder
                </h3>
                <p class="text-muted small mb-0">
                    Drag and drop fields to design your multi-tenant review form sent to customers after booking completion.
                </p>
            </div>
            <div class="mt-2 mt-md-0">
                <a href="{{ route('service_reviews.index') }}" class="btn btn-outline-primary font-weight-bold mr-2">
                    <i class="fas fa-comments mr-1"></i> View Customer Reviews
                </a>
                <a href="{{ route('theme.settings') }}" class="btn btn-outline-secondary font-weight-bold">
                    <i class="fas fa-envelope mr-1"></i> Booking Email tab
                </a>
            </div>
        </div>

        <!-- Status & Tenant URL Banner -->
        <div class="card mb-4 border-0 shadow-sm" style="border-radius: 14px; background: linear-gradient(135deg, #4b49ac 0%, #7978e9 100%); color: #ffffff;">
            <div class="card-body p-4">
                <div class="row align-items-center">
                    <div class="col-md-8 mb-3 mb-md-0">
                        <span class="badge badge-light text-primary font-weight-bold mb-2">Multi-Tenant Review Link Pattern</span>
                        <h5 class="font-weight-bold mb-1">Each completed booking generates a unique customer review link</h5>
                        <p class="small mb-2" style="opacity: 0.9;">
                            Link format: <code class="bg-white text-dark px-2 py-1 rounded">{{ url('/review/' . $pageSetting->slug) }}/{token}</code>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-right">
                        @if(!empty($companySetting->review_email_permission))
                            <span class="badge badge-success px-3 py-2 font-weight-bold" style="font-size: 13px;">
                                <i class="fas fa-check-circle mr-1"></i> Review Email: Enabled
                            </span>
                        @else
                            <a href="{{ route('theme.settings') }}" class="badge badge-warning text-dark px-3 py-2 font-weight-bold" style="font-size: 13px;">
                                <i class="fas fa-exclamation-triangle mr-1"></i> Review Email Disabled (Enable in Settings)
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Left Column: Drag & Drop Form Builder & Branding -->
            <div class="col-lg-7 grid-margin stretch-card">
                <div class="card shadow-sm border-0 w-100" style="border-radius: 14px;">
                    <div class="card-body">
                        <ul class="nav nav-tabs nav-fill mb-4" id="reviewBuilderTabs" role="tablist">
                            <li class="nav-item">
                                <a class="nav-link active font-weight-bold" id="canvas-tab" data-toggle="tab" href="#canvas-pane" role="tab">
                                    <i class="fas fa-grip-vertical mr-1"></i> Drag &amp; Drop Form Builder
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link font-weight-bold" id="branding-tab" data-toggle="tab" href="#branding-pane" role="tab">
                                    <i class="fas fa-palette mr-1"></i> Branding &amp; Thank You Page
                                </a>
                            </li>
                        </ul>

                        <div class="tab-content border-0 p-0">
                            <!-- TAB 1: Drag & Drop Form Builder -->
                            <div class="tab-pane fade show active" id="canvas-pane" role="tabpanel">
                                <div class="bg-light border rounded p-3 mb-3">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="small font-weight-bold text-dark">
                                            <i class="fas fa-plus-circle text-primary mr-1"></i> Add Custom Field to Form
                                        </span>
                                        <span class="small text-muted">Drag cards below to reorder</span>
                                    </div>
                                    <div class="d-flex flex-wrap" style="gap: 8px;">
                                        <button type="button" class="btn btn-white border builder-palette-btn add-custom-field-btn" data-type="custom_text">
                                            <i class="fas fa-font text-primary mr-1"></i> Short Text
                                        </button>
                                        <button type="button" class="btn btn-white border builder-palette-btn add-custom-field-btn" data-type="custom_textarea">
                                            <i class="fas fa-align-left text-primary mr-1"></i> Long Comment
                                        </button>
                                        <button type="button" class="btn btn-white border builder-palette-btn add-custom-field-btn" data-type="custom_rating">
                                            <i class="fas fa-star text-warning mr-1"></i> 5-Star Question
                                        </button>
                                        <button type="button" class="btn btn-white border builder-palette-btn add-custom-field-btn" data-type="custom_select">
                                            <i class="fas fa-list-ul text-info mr-1"></i> Dropdown Choice
                                        </button>
                                        <button type="button" class="btn btn-white border builder-palette-btn add-custom-field-btn" data-type="custom_checkbox">
                                            <i class="fas fa-check-square text-success mr-1"></i> Yes/No Checkbox
                                        </button>
                                    </div>
                                </div>

                                <div id="reviewFormCanvas">
                                    @foreach($blocks as $block)
                                        @php
                                            $isCustom = !empty($block['is_custom']);
                                            $bType    = $block['type'] ?? 'custom_text';
                                            $bId      = $block['id'];
                                            $typeNames = [
                                                'system_summary'         => 'Booking Summary',
                                                'system_overall_rating'  => 'Overall 5-Star Rating',
                                                'system_staff_rating'    => 'Staff Performer Rating',
                                                'system_service_ratings' => 'Per-Service Star Ratings',
                                                'system_recommend'       => 'Recommend Toggle',
                                                'system_comment'         => 'Customer Comment',
                                                'custom_text'            => 'Custom Short Text',
                                                'custom_textarea'        => 'Custom Long Comment',
                                                'custom_rating'          => 'Custom 5-Star Question',
                                                'custom_select'          => 'Custom Dropdown',
                                                'custom_checkbox'        => 'Custom Checkbox',
                                            ];
                                            $typeLabel = $typeNames[$bType] ?? 'Field';
                                        @endphp
                                        <div class="builder-block-card p-3"
                                             draggable="true"
                                             data-id="{{ $bId }}"
                                             data-type="{{ $bType }}"
                                             data-custom="{{ $isCustom ? '1' : '0' }}">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <div class="d-flex align-items-center">
                                                    <span class="drag-handle mr-2" title="Drag to reorder">
                                                        <i class="fas fa-grip-vertical fa-lg"></i>
                                                    </span>
                                                    <span class="block-type-pill {{ $isCustom ? '' : 'system-pill' }}">
                                                        {{ $typeLabel }}
                                                    </span>
                                                </div>
                                                <div class="d-flex align-items-center" style="gap: 10px;">
                                                    <div class="btn-group btn-group-sm" role="group">
                                                        <button type="button" class="btn btn-light border btn-move-up" title="Move Up"><i class="fas fa-arrow-up"></i></button>
                                                        <button type="button" class="btn btn-light border btn-move-down" title="Move Down"><i class="fas fa-arrow-down"></i></button>
                                                    </div>

                                                    <div class="custom-control custom-switch">
                                                        <input type="checkbox" class="custom-control-input field-visible" id="vis_{{ $bId }}" {{ !empty($block['visible']) ? 'checked' : '' }}>
                                                        <label class="custom-control-label small font-weight-bold" for="vis_{{ $bId }}">Visible</label>
                                                    </div>

                                                    @if($bId !== 'booking_summary')
                                                        <div class="custom-control custom-switch">
                                                            <input type="checkbox" class="custom-control-input field-required" id="req_{{ $bId }}" {{ !empty($block['required']) ? 'checked' : '' }}>
                                                            <label class="custom-control-label small text-muted" for="req_{{ $bId }}">Required</label>
                                                        </div>
                                                    @endif

                                                    @if($isCustom)
                                                        <button type="button" class="btn btn-sm btn-outline-danger btn-remove-block" title="Remove field">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </button>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="row mt-2">
                                                <div class="col-md-{{ $bId === 'booking_summary' ? '12' : '6' }} mb-2 mb-md-0">
                                                    <label class="small font-weight-bold text-muted mb-1">Field Label / Question</label>
                                                    <input type="text" class="form-control form-control-sm field-label" value="{{ $block['label'] ?? '' }}" maxlength="160">
                                                </div>
                                                @if($bId !== 'booking_summary')
                                                    <div class="col-md-6">
                                                        <label class="small font-weight-bold text-muted mb-1">Helper / Placeholder</label>
                                                        <input type="text" class="form-control form-control-sm field-placeholder" value="{{ $block['placeholder'] ?? '' }}" maxlength="255">
                                                    </div>
                                                @endif
                                            </div>

                                            @if($bType === 'custom_select')
                                                <div class="mt-2">
                                                    <label class="small font-weight-bold text-muted mb-1">Dropdown Options (comma separated)</label>
                                                    <input type="text" class="form-control form-control-sm field-options" value="{{ implode(', ', $block['options'] ?? ['Excellent', 'Good', 'Average']) }}" placeholder="e.g. Very Clean, Good, Needs Improvement">
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>

                                <div class="d-flex flex-wrap justify-content-between align-items-center mt-4 pt-3 border-top">
                                    <button type="button" id="btnResetReviewBlocks" class="btn btn-outline-secondary btn-sm font-weight-bold">
                                        <i class="fas fa-undo mr-1"></i> Reset Defaults
                                    </button>
                                    <button type="button" id="btnSaveReviewBlocks" class="btn btn-primary font-weight-bold px-4">
                                        <i class="fas fa-save mr-1"></i> Save Form Layout
                                    </button>
                                </div>
                            </div>

                            <!-- TAB 2: Branding & Thank You Page -->
                            <div class="tab-pane fade" id="branding-pane" role="tabpanel">
                                <form id="reviewBrandingForm" action="{{ route('review_builder.save') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="section" value="branding">

                                    <div class="form-group">
                                        <label class="font-weight-bold">Review Page Title <span class="text-danger">*</span></label>
                                        <input type="text" name="page_title" class="form-control" value="{{ $setting->page_title }}" required>
                                    </div>

                                    <div class="form-group">
                                        <label class="font-weight-bold">Subtitle / Intro Text</label>
                                        <textarea name="subtitle" class="form-control" rows="2">{{ $setting->subtitle }}</textarea>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-6 form-group">
                                            <label class="font-weight-bold">Primary Accent Color</label>
                                            <div class="input-group">
                                                <input type="color" name="primary_color" class="form-control color-sync" data-target="#rb_primary_hex" value="{{ $setting->primary_color ?: '#4b49ac' }}" style="max-width: 60px; height: 38px;">
                                                <input type="text" id="rb_primary_hex" class="form-control" value="{{ $setting->primary_color ?: '#4b49ac' }}" readonly>
                                            </div>
                                        </div>
                                        <div class="col-md-6 form-group">
                                            <label class="font-weight-bold">Secondary Gradient Color</label>
                                            <div class="input-group">
                                                <input type="color" name="secondary_color" class="form-control color-sync" data-target="#rb_secondary_hex" value="{{ $setting->secondary_color ?: '#7978e9' }}" style="max-width: 60px; height: 38px;">
                                                <input type="text" id="rb_secondary_hex" class="form-control" value="{{ $setting->secondary_color ?: '#7978e9' }}" readonly>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label class="font-weight-bold">Thank You Heading (After Submit)</label>
                                        <input type="text" name="thank_you_title" class="form-control" value="{{ $setting->thank_you_title }}">
                                    </div>

                                    <div class="form-group">
                                        <label class="font-weight-bold">Thank You Message</label>
                                        <textarea name="thank_you_message" class="form-control" rows="2">{{ $setting->thank_you_message }}</textarea>
                                    </div>

                                    <div class="bg-light p-3 rounded border mb-4">
                                        <div class="custom-control custom-switch mb-2">
                                            <input type="checkbox" class="custom-control-input" id="rb_is_active" name="is_active" value="1" {{ $setting->is_active ? 'checked' : '' }}>
                                            <label class="custom-control-label font-weight-bold" for="rb_is_active">Review Form Active (Accepting Submissions)</label>
                                        </div>
                                        <div class="custom-control custom-switch mb-2">
                                            <input type="checkbox" class="custom-control-input" id="rb_show_logo" name="show_company_logo" value="1" {{ $setting->show_company_logo ? 'checked' : '' }}>
                                            <label class="custom-control-label font-weight-bold" for="rb_show_logo">Show Salon Logo in Header</label>
                                        </div>
                                        <div class="custom-control custom-switch">
                                            <input type="checkbox" class="custom-control-input" id="rb_show_summary" name="show_booking_summary" value="1" {{ $setting->show_booking_summary ? 'checked' : '' }}>
                                            <label class="custom-control-label font-weight-bold" for="rb_show_summary">Allow Appointment &amp; Staff Summary Card</label>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary font-weight-bold px-4">
                                        <i class="fas fa-save mr-1"></i> Save Branding Settings
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Mobile Live Preview -->
            <div class="col-lg-5 grid-margin stretch-card">
                <div class="card shadow-sm border-0 w-100" style="border-radius: 14px;">
                    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                        <span class="font-weight-bold"><i class="fas fa-mobile-alt mr-1 text-primary"></i> Live Form Preview</span>
                        <a href="{{ route('review_builder.preview') }}" id="btnOpenReviewPreviewTab" target="_blank" class="small font-weight-bold text-primary">
                            Open in New Tab
                        </a>
                    </div>
                    <div class="card-body p-2 d-flex justify-content-center bg-light" style="border-bottom-left-radius: 14px; border-bottom-right-radius: 14px;">
                        <div style="width: 100%; max-width: 390px; height: 690px; border: 8px solid #334155; border-radius: 34px; overflow: hidden; box-shadow: 0 20px 35px rgba(0,0,0,0.14); background: #ffffff;">
                            <iframe id="reviewLivePreviewIframe" src="{{ route('review_builder.preview') }}" style="width: 100%; height: 100%; border: none;"></iframe>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function() {
    var previewBaseUrl = "{{ route('review_builder.preview') }}";
    var saveUrl = "{{ route('review_builder.save') }}";
    var resetUrl = "{{ route('review_builder.reset') }}";
    var csrfToken = "{{ csrf_token() }}";

    var $canvas = $('#reviewFormCanvas');
    var draggedEl = null;

    function notifySuccess(msg) {
        if (typeof showSuccessToast === 'function') {
            showSuccessToast(msg);
        } else if (typeof iziToast !== 'undefined') {
            iziToast.success({ title: 'Saved', message: msg, position: 'bottomCenter' });
        }
    }

    function notifyError(msg) {
        if (typeof showDangerToast === 'function') {
            showDangerToast(msg);
        } else if (typeof iziToast !== 'undefined') {
            iziToast.error({ title: 'Error', message: msg, position: 'bottomCenter' });
        } else {
            alert(msg);
        }
    }

    function refreshPreview() {
        var iframe = document.getElementById('reviewLivePreviewIframe');
        if (iframe) {
            iframe.src = previewBaseUrl + '?v=' + Date.now();
        }
    }

    // HTML5 Drag & Drop Reordering
    $canvas.on('dragstart', '.builder-block-card', function(e) {
        draggedEl = this;
        $(this).addClass('dragging');
        e.originalEvent.dataTransfer.effectAllowed = 'move';
        e.originalEvent.dataTransfer.setData('text/plain', $(this).data('id'));
    });

    $canvas.on('dragend', '.builder-block-card', function() {
        $(this).removeClass('dragging');
        $canvas.find('.builder-block-card').removeClass('drag-over');
        draggedEl = null;
    });

    $canvas.on('dragover', '.builder-block-card', function(e) {
        e.preventDefault();
        if (!draggedEl || draggedEl === this) return;
        e.originalEvent.dataTransfer.dropEffect = 'move';
        $(this).addClass('drag-over');
    });

    $canvas.on('dragleave', '.builder-block-card', function() {
        $(this).removeClass('drag-over');
    });

    $canvas.on('drop', '.builder-block-card', function(e) {
        e.preventDefault();
        $(this).removeClass('drag-over');
        if (!draggedEl || draggedEl === this) return;

        var rect = this.getBoundingClientRect();
        var insertAfter = (e.originalEvent.clientY - rect.top) > (rect.height / 2);
        if (insertAfter) {
            $(this).after(draggedEl);
        } else {
            $(this).before(draggedEl);
        }
    });

    // Accessible Move Up / Down Buttons
    $canvas.on('click', '.btn-move-up', function() {
        var $card = $(this).closest('.builder-block-card');
        var $prev = $card.prev('.builder-block-card');
        if ($prev.length) {
            $prev.before($card);
        }
    });

    $canvas.on('click', '.btn-move-down', function() {
        var $card = $(this).closest('.builder-block-card');
        var $next = $card.next('.builder-block-card');
        if ($next.length) {
            $next.after($card);
        }
    });

    // Remove Custom Field
    $canvas.on('click', '.btn-remove-block', function() {
        $(this).closest('.builder-block-card').remove();
    });

    // Add Custom Field from Palette
    var customTypeMeta = {
        custom_text:     { badge: 'Custom Short Text',     label: 'Additional Feedback',         placeholder: 'Enter your answer...' },
        custom_textarea: { badge: 'Custom Long Comment',   label: 'What else can we improve?',   placeholder: 'Write detailed notes...' },
        custom_rating:   { badge: 'Custom 5-Star Question',label: 'Cleanliness & Ambiance',      placeholder: 'Rate from 1 to 5 stars' },
        custom_select:   { badge: 'Custom Dropdown',       label: 'How did you hear about us?',  placeholder: 'Choose an option' },
        custom_checkbox: { badge: 'Custom Checkbox',       label: 'May we feature your review?', placeholder: 'Yes, you can share my feedback' }
    };

    $('.add-custom-field-btn').on('click', function() {
        var type = $(this).data('type');
        var meta = customTypeMeta[type] || customTypeMeta.custom_text;
        var uid  = 'custom_' + Date.now() + '_' + Math.floor(Math.random() * 1000);

        var optionsHtml = '';
        if (type === 'custom_select') {
            optionsHtml = `
                <div class="mt-2">
                    <label class="small font-weight-bold text-muted mb-1">Dropdown Options (comma separated)</label>
                    <input type="text" class="form-control form-control-sm field-options" value="Instagram, Google, Friend Referral, Walk-in" placeholder="Option 1, Option 2">
                </div>
            `;
        }

        var html = `
            <div class="builder-block-card p-3" draggable="true" data-id="${uid}" data-type="${type}" data-custom="1">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="d-flex align-items-center">
                        <span class="drag-handle mr-2" title="Drag to reorder">
                            <i class="fas fa-grip-vertical fa-lg"></i>
                        </span>
                        <span class="block-type-pill">${meta.badge}</span>
                    </div>
                    <div class="d-flex align-items-center" style="gap: 10px;">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-light border btn-move-up" title="Move Up"><i class="fas fa-arrow-up"></i></button>
                            <button type="button" class="btn btn-light border btn-move-down" title="Move Down"><i class="fas fa-arrow-down"></i></button>
                        </div>
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input field-visible" id="vis_${uid}" checked>
                            <label class="custom-control-label small font-weight-bold" for="vis_${uid}">Visible</label>
                        </div>
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input field-required" id="req_${uid}">
                            <label class="custom-control-label small text-muted" for="req_${uid}">Required</label>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-remove-block" title="Remove field">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
                </div>
                <div class="row mt-2">
                    <div class="col-md-6 mb-2 mb-md-0">
                        <label class="small font-weight-bold text-muted mb-1">Field Label / Question</label>
                        <input type="text" class="form-control form-control-sm field-label" value="${meta.label}" maxlength="160">
                    </div>
                    <div class="col-md-6">
                        <label class="small font-weight-bold text-muted mb-1">Helper / Placeholder</label>
                        <input type="text" class="form-control form-control-sm field-placeholder" value="${meta.placeholder}" maxlength="255">
                    </div>
                </div>
                ${optionsHtml}
            </div>
        `;

        $canvas.append(html);
    });

    function collectBlocks() {
        var blocks = [];
        $canvas.find('.builder-block-card').each(function() {
            var $el = $(this);
            var optionsRaw = $el.find('.field-options').val() || '';
            var options = optionsRaw ? optionsRaw.split(',').map(function(s) { return s.trim(); }).filter(Boolean) : [];

            blocks.push({
                id:          String($el.data('id')),
                type:        String($el.data('type')),
                is_custom:   String($el.data('custom')) === '1',
                label:       $el.find('.field-label').val() || '',
                placeholder: $el.find('.field-placeholder').val() || '',
                visible:     $el.find('.field-visible').is(':checked'),
                required:    $el.find('.field-required').is(':checked'),
                options:     options
            });
        });
        return blocks;
    }

    // Save Drag & Drop Layout
    $('#btnSaveReviewBlocks').on('click', function() {
        var $btn = $(this);
        var origHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Saving...');

        $.ajax({
            url: saveUrl,
            type: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            data: {
                section: 'builder',
                blocks_json: JSON.stringify(collectBlocks())
            },
            success: function(res) {
                $btn.prop('disabled', false).html(origHtml);
                notifySuccess((res && res.success) ? res.success : 'Form layout saved!');
                refreshPreview();
            },
            error: function(xhr) {
                $btn.prop('disabled', false).html(origHtml);
                notifyError((xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to save form layout.');
            }
        });
    });

    // Reset Default Blocks
    $('#btnResetReviewBlocks').on('click', function() {
        if (!confirm('Restore default review form blocks? Custom fields will be removed.')) return;
        $.ajax({
            url: resetUrl,
            type: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function(res) {
                notifySuccess((res && res.success) ? res.success : 'Defaults restored.');
                window.location.reload();
            },
            error: function() {
                notifyError('Failed to restore default blocks.');
            }
        });
    });

    // Color picker hex sync
    $('.color-sync').on('input change', function() {
        var target = $(this).data('target');
        if (target) $(target).val($(this).val());
    });

    // Branding AJAX Save
    $('#reviewBrandingForm').on('submit', function(e) {
        e.preventDefault();
        var $form = $(this);
        var $btn  = $form.find('button[type="submit"]');
        var orig  = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Saving...');

        $.ajax({
            url: $form.attr('action'),
            type: 'POST',
            data: $form.serialize(),
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function(res) {
                $btn.prop('disabled', false).html(orig);
                notifySuccess((res && res.success) ? res.success : 'Branding saved!');
                refreshPreview();
            },
            error: function(xhr) {
                $btn.prop('disabled', false).html(orig);
                var err = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to save branding.';
                notifyError(err);
            }
        });
    });
});
</script>
@endpush
