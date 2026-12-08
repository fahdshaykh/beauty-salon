<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>{{ $formSetting->page_title ?: "We'd Love Your Feedback" }} | {{ $company->company_name }}</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">

    <style>
        :root {
            --primary: {{ $formSetting->primary_color ?: '#4b49ac' }};
            --secondary: {{ $formSetting->secondary_color ?: '#7978e9' }};
            --dark: #1e293b;
            --muted: #64748b;
            --bg: #f8fafc;
            --border: #e2e8f0;
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg);
            color: var(--dark);
            margin: 0;
            padding-bottom: 50px;
        }
        .review-hero {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: #ffffff;
            padding: 36px 20px 56px;
            text-align: center;
        }
        .review-logo {
            max-height: 54px;
            border-radius: 10px;
            background: rgba(255,255,255,0.95);
            padding: 6px 10px;
            margin-bottom: 12px;
        }
        .review-shell {
            max-width: 680px;
            margin: -34px auto 0;
            padding: 0 14px;
        }
        .review-card {
            background: #ffffff;
            border: 1px solid var(--border);
            border-radius: 16px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
            padding: 24px 22px;
            margin-bottom: 18px;
        }
        .summary-chip {
            background: #f8fafc;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 14px 16px;
        }
        .star-picker {
            display: inline-flex;
            gap: 8px;
            align-items: center;
        }
        .star-picker .star-btn {
            background: transparent;
            border: none;
            padding: 2px 3px;
            font-size: 28px;
            color: #cbd5e1;
            cursor: pointer;
            transition: transform 0.12s ease, color 0.12s ease;
            line-height: 1;
        }
        .star-picker.sm .star-btn {
            font-size: 22px;
        }
        .star-picker .star-btn:hover {
            transform: scale(1.12);
        }
        .star-picker .star-btn.active {
            color: #f59e0b;
        }
        .recommend-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 1.5px solid var(--border);
            border-radius: 10px;
            padding: 10px 18px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            background: #ffffff;
            color: var(--dark);
            transition: all 0.15s ease;
        }
        .recommend-pill.selected-yes {
            border-color: #10b981;
            background: rgba(16, 185, 129, 0.1);
            color: #065f46;
        }
        .recommend-pill.selected-no {
            border-color: #ef4444;
            background: rgba(239, 68, 68, 0.08);
            color: #991b1b;
        }
        .btn-submit-review {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border: none;
            color: #ffffff;
            border-radius: 12px;
            padding: 14px 24px;
            font-weight: 700;
            font-size: 15px;
            width: 100%;
            box-shadow: 0 8px 20px rgba(75, 73, 172, 0.25);
        }
        .btn-submit-review:hover {
            opacity: 0.95;
            color: #ffffff;
        }
    </style>
</head>
<body>

@if(!empty($isPreview))
    <div class="bg-dark text-white text-center py-2 px-3 small font-weight-bold">
        <i class="fas fa-eye mr-1 text-warning"></i> Live Builder Preview — Sample booking data shown
    </div>
@endif

<div class="review-hero">
    @if(!empty($formSetting->show_company_logo) && !empty($companySetting->site_logo))
        <img src="{{ asset('uploads/logo/' . $companySetting->site_logo) }}" alt="{{ $company->company_name }}" class="review-logo" onerror="this.style.display='none'">
    @endif
    <h2 class="font-weight-bold mb-1" style="font-size: 24px;">
        {{ $formSetting->page_title ?: "We'd Love Your Feedback" }}
    </h2>
    <p class="mb-0 mx-auto" style="max-width: 520px; opacity: 0.92; font-size: 14px;">
        {{ $formSetting->subtitle ?: 'Share your experience with ' . ($companySetting->site_name ?? $company->company_name) }}
    </p>
</div>

<div class="review-shell">
    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm mb-3" style="border-radius: 12px;">
            <strong class="d-block mb-1"><i class="fas fa-exclamation-circle mr-1"></i> Please check the highlighted fields:</strong>
            <ul class="mb-0 pl-3 small">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-warning border-0 shadow-sm mb-3" style="border-radius: 12px;">
            {{ session('error') }}
        </div>
    @endif

    @if(!$formSetting->is_active && empty($isPreview))
        <div class="review-card text-center py-5">
            <i class="fas fa-pause-circle fa-3x text-muted mb-3"></i>
            <h4 class="font-weight-bold">Reviews Temporarily Paused</h4>
            <p class="text-muted mb-0">This business is not currently accepting new review submissions.</p>
        </div>
    @elseif(!empty($existingReview) && empty($isPreview))
        <div class="review-card text-center py-4">
            <div class="mb-3">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success text-white" style="width: 64px; height: 64px; font-size: 28px;">
                    <i class="fas fa-check"></i>
                </span>
            </div>
            <h4 class="font-weight-bold mb-2">
                {{ $formSetting->thank_you_title ?: 'Thank You for Your Review!' }}
            </h4>
            <p class="text-muted mb-4">
                {{ $formSetting->thank_you_message ?: 'Your feedback has been recorded.' }}
            </p>

            <div class="summary-chip text-left">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small font-weight-bold text-muted">Your Overall Rating</span>
                    <span class="text-warning font-weight-bold">
                        @for($i = 1; $i <= 5; $i++)
                            <i class="{{ $i <= $existingReview->overall_rating ? 'fas' : 'far' }} fa-star"></i>
                        @endfor
                        ({{ $existingReview->overall_rating }}/5)
                    </span>
                </div>
                @if(!empty($existingReview->staff_rating))
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small font-weight-bold text-muted">
                            Staff ({{ optional($booking->user)->name ?? 'Specialist' }})
                        </span>
                        <span class="text-warning font-weight-bold">{{ $existingReview->staff_rating }}/5 ★</span>
                    </div>
                @endif
                @if($existingReview->items->isNotEmpty())
                    <div class="border-top pt-2 mt-2">
                        <div class="small font-weight-bold text-muted mb-1">Rated Services</div>
                        @foreach($existingReview->items as $item)
                            <div class="d-flex justify-content-between small">
                                <span>{{ optional($item->service)->name ?? 'Service' }}</span>
                                <span class="text-warning font-weight-bold">{{ $item->rating }}/5 ★</span>
                            </div>
                        @endforeach
                    </div>
                @endif
                @if(!empty($existingReview->comment))
                    <div class="border-top pt-2 mt-2 small text-dark">
                        <em>"{{ $existingReview->comment }}"</em>
                    </div>
                @endif
            </div>
        </div>
    @else
        <form action="{{ !empty($isPreview) ? '#' : route('public_review.submit', ['slug' => $slug, 'token' => $token]) }}"
              method="POST"
              @if(!empty($isPreview)) onsubmit="event.preventDefault(); alert('Preview mode: submissions are disabled.');" @endif>
            @csrf

            @foreach($blocks as $block)
                @if(empty($block['visible']))
                    @continue
                @endif

                @php
                    $bType = $block['type'] ?? '';
                    $bId   = $block['id'] ?? '';
                    $req   = !empty($block['required']);
                @endphp

                @if($bType === 'system_summary' && !empty($formSetting->show_booking_summary))
                    <div class="review-card">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                            <span class="font-weight-bold text-dark">
                                <i class="fas fa-calendar-check mr-1" style="color: var(--primary);"></i>
                                {{ $block['label'] ?: 'Appointment Details' }}
                            </span>
                            <span class="badge badge-light border text-muted">
                                #{{ $booking->invoice ?: ('BK-' . str_pad((string) $booking->id, 5, '0', STR_PAD_LEFT)) }}
                            </span>
                        </div>
                        <div class="summary-chip">
                            <div class="row small">
                                <div class="col-sm-6 mb-2">
                                    <div class="text-muted">Appointment Date</div>
                                    <div class="font-weight-bold">
                                        {{ !empty($booking->due_date) ? date('d M Y', strtotime($booking->due_date)) : '' }}
                                        {{ !empty($booking->due_time) ? ' • ' . $booking->due_time : '' }}
                                    </div>
                                </div>
                                <div class="col-sm-6 mb-2">
                                    <div class="text-muted">Performed By</div>
                                    <div class="font-weight-bold">
                                        <i class="fas fa-user-tie mr-1 text-primary"></i>
                                        {{ optional($booking->user)->name ?? 'Salon Specialist' }}
                                    </div>
                                </div>
                                @if($bookingServices->isNotEmpty())
                                    <div class="col-12 mt-1">
                                        <div class="text-muted mb-1">Services Received</div>
                                        <div class="d-flex flex-wrap" style="gap: 6px;">
                                            @foreach($bookingServices as $svc)
                                                <span class="badge badge-pill bg-white border text-dark px-2 py-1">{{ $svc->name }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                @elseif($bType === 'system_overall_rating')
                    @php $oldVal = (int) old('overall_rating', 0); @endphp
                    <div class="review-card">
                        <label class="font-weight-bold d-block mb-1">
                            {{ $block['label'] }}
                            @if($req)<span class="text-danger">*</span>@endif
                        </label>
                        @if(!empty($block['placeholder']))
                            <p class="small text-muted mb-2">{{ $block['placeholder'] }}</p>
                        @endif
                        <div class="star-picker" data-input="overall_rating_input" data-label="overall_rating_text">
                            @for($s = 1; $s <= 5; $s++)
                                <button type="button" class="star-btn {{ $s <= $oldVal ? 'active' : '' }}" data-value="{{ $s }}">
                                    <i class="fas fa-star"></i>
                                </button>
                            @endfor
                            <span id="overall_rating_text" class="small font-weight-bold text-muted ml-2"></span>
                        </div>
                        <input type="hidden" id="overall_rating_input" name="overall_rating" value="{{ $oldVal > 0 ? $oldVal : '' }}" @if($req) required @endif>
                    </div>

                @elseif($bType === 'system_staff_rating')
                    @php $oldStaff = (int) old('staff_rating', 0); @endphp
                    <div class="review-card">
                        <label class="font-weight-bold d-block mb-1">
                            {{ $block['label'] }}
                            @if($req)<span class="text-danger">*</span>@endif
                        </label>
                        <p class="small text-muted mb-2">
                            Specialist: <strong class="text-dark">{{ optional($booking->user)->name ?? 'Assigned Specialist' }}</strong>
                        </p>
                        <div class="star-picker" data-input="staff_rating_input" data-label="staff_rating_text">
                            @for($s = 1; $s <= 5; $s++)
                                <button type="button" class="star-btn {{ $s <= $oldStaff ? 'active' : '' }}" data-value="{{ $s }}">
                                    <i class="fas fa-star"></i>
                                </button>
                            @endfor
                            <span id="staff_rating_text" class="small font-weight-bold text-muted ml-2"></span>
                        </div>
                        <input type="hidden" id="staff_rating_input" name="staff_rating" value="{{ $oldStaff > 0 ? $oldStaff : '' }}">
                    </div>

                @elseif($bType === 'system_service_ratings' && $bookingServices->isNotEmpty())
                    <div class="review-card">
                        <label class="font-weight-bold d-block mb-1">
                            {{ $block['label'] }}
                            @if($req)<span class="text-danger">*</span>@endif
                        </label>
                        @if(!empty($block['placeholder']))
                            <p class="small text-muted mb-3">{{ $block['placeholder'] }}</p>
                        @endif
                        @foreach($bookingServices as $svc)
                            @php $oldSvcVal = (int) old('service_ratings.' . $svc->id, 0); @endphp
                            <div class="d-flex flex-wrap justify-content-between align-items-center py-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                                <div class="font-weight-bold small text-dark pr-2">{{ $svc->name }}</div>
                                <div class="star-picker sm" data-input="svc_rating_{{ $svc->id }}">
                                    @for($s = 1; $s <= 5; $s++)
                                        <button type="button" class="star-btn {{ $s <= $oldSvcVal ? 'active' : '' }}" data-value="{{ $s }}">
                                            <i class="fas fa-star"></i>
                                        </button>
                                    @endfor
                                </div>
                                <input type="hidden" id="svc_rating_{{ $svc->id }}" name="service_ratings[{{ $svc->id }}]" value="{{ $oldSvcVal > 0 ? $oldSvcVal : '' }}">
                            </div>
                        @endforeach
                    </div>

                @elseif($bType === 'system_recommend')
                    @php $oldRec = old('would_recommend'); @endphp
                    <div class="review-card">
                        <label class="font-weight-bold d-block mb-2">
                            {{ $block['label'] }}
                            @if($req)<span class="text-danger">*</span>@endif
                        </label>
                        <div class="d-flex flex-wrap" style="gap: 10px;">
                            <button type="button" class="recommend-pill {{ $oldRec === '1' ? 'selected-yes' : '' }}" data-val="1">
                                <i class="fas fa-thumbs-up text-success"></i> Yes, Definitely
                            </button>
                            <button type="button" class="recommend-pill {{ $oldRec === '0' ? 'selected-no' : '' }}" data-val="0">
                                <i class="fas fa-thumbs-down text-danger"></i> Not Really
                            </button>
                        </div>
                        <input type="hidden" id="would_recommend_input" name="would_recommend" value="{{ $oldRec }}">
                    </div>

                @elseif($bType === 'system_comment')
                    <div class="review-card">
                        <label class="font-weight-bold d-block mb-2">
                            {{ $block['label'] }}
                            @if($req)<span class="text-danger">*</span>@endif
                        </label>
                        <textarea name="comment"
                                  class="form-control"
                                  rows="4"
                                  placeholder="{{ $block['placeholder'] ?: 'Share your experience...' }}"
                                  @if($req) required @endif>{{ old('comment') }}</textarea>
                    </div>

                @elseif(!empty($block['is_custom']))
                    <div class="review-card">
                        <label class="font-weight-bold d-block mb-2">
                            {{ $block['label'] }}
                            @if($req)<span class="text-danger">*</span>@endif
                        </label>

                        @if($bType === 'custom_textarea')
                            <textarea name="custom_fields[{{ $bId }}]"
                                      class="form-control"
                                      rows="3"
                                      placeholder="{{ $block['placeholder'] ?? '' }}"
                                      @if($req) required @endif>{{ old('custom_fields.' . $bId) }}</textarea>

                        @elseif($bType === 'custom_rating')
                            @php $oldCustomStar = (int) old('custom_fields.' . $bId, 0); @endphp
                            <div class="star-picker" data-input="custom_star_{{ $bId }}">
                                @for($s = 1; $s <= 5; $s++)
                                    <button type="button" class="star-btn {{ $s <= $oldCustomStar ? 'active' : '' }}" data-value="{{ $s }}">
                                        <i class="fas fa-star"></i>
                                    </button>
                                @endfor
                            </div>
                            <input type="hidden" id="custom_star_{{ $bId }}" name="custom_fields[{{ $bId }}]" value="{{ $oldCustomStar > 0 ? $oldCustomStar : '' }}">

                        @elseif($bType === 'custom_select')
                            <select name="custom_fields[{{ $bId }}]" class="form-control" @if($req) required @endif>
                                <option value="">-- {{ $block['placeholder'] ?: 'Select an option' }} --</option>
                                @foreach($block['options'] ?? [] as $opt)
                                    <option value="{{ $opt }}" {{ old('custom_fields.' . $bId) === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                @endforeach
                            </select>

                        @elseif($bType === 'custom_checkbox')
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox"
                                       class="custom-control-input"
                                       id="chk_{{ $bId }}"
                                       name="custom_fields[{{ $bId }}]"
                                       value="1"
                                       {{ old('custom_fields.' . $bId) ? 'checked' : '' }}>
                                <label class="custom-control-label" for="chk_{{ $bId }}">
                                    {{ $block['placeholder'] ?: 'Yes, I agree' }}
                                </label>
                            </div>

                        @else
                            <input type="text"
                                   name="custom_fields[{{ $bId }}]"
                                   class="form-control"
                                   value="{{ old('custom_fields.' . $bId) }}"
                                   placeholder="{{ $block['placeholder'] ?? '' }}"
                                   @if($req) required @endif>
                        @endif
                    </div>
                @endif
            @endforeach

            <div class="mt-3">
                <button type="submit" class="btn btn-submit-review">
                    <i class="fas fa-paper-plane mr-2"></i> Submit Review
                </button>
            </div>
        </form>
    @endif
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(function() {
    var ratingLabels = { 1: 'Poor', 2: 'Fair', 3: 'Good', 4: 'Very Good', 5: 'Excellent' };

    $('.star-picker').each(function() {
        var $picker = $(this);
        var inputId = $picker.data('input');
        var labelId = $picker.data('label');
        var $buttons = $picker.find('.star-btn');

        function renderStars(val) {
            $buttons.each(function() {
                var v = parseInt($(this).data('value'), 10);
                $(this).toggleClass('active', v <= val);
            });
            if (labelId && $('#' + labelId).length) {
                $('#' + labelId).text(val ? ratingLabels[val] : '');
            }
        }

        var initialVal = parseInt($('#' + inputId).val(), 10) || 0;
        if (initialVal > 0) renderStars(initialVal);

        $buttons.on('click', function() {
            var val = parseInt($(this).data('value'), 10);
            $('#' + inputId).val(val);
            renderStars(val);
        });
    });

    $('.recommend-pill').on('click', function() {
        var val = String($(this).data('val'));
        $('#would_recommend_input').val(val);
        $('.recommend-pill').removeClass('selected-yes selected-no');
        if (val === '1') {
            $(this).addClass('selected-yes');
        } else {
            $(this).addClass('selected-no');
        }
    });
});
</script>
</body>
</html>
