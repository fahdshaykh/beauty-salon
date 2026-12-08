<?php

namespace App\Http\Controllers;

use App\Company;
use App\Models\BookingPageSetting;
use App\Models\ReviewFormSetting;
use App\Models\ServiceReview;
use App\Models\ServiceReviewItem;
use App\ServiceBooking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PublicReviewController extends Controller
{
    /**
     * Show the multi-tenant customer review page for a booking token.
     */
    public function show(string $slug, string $token)
    {
        $context = $this->resolveTenantContext($slug, $token);
        if (!$context) {
            abort(404, 'Review link is invalid or no longer active.');
        }

        return view('public_reviews.show', array_merge($context, [
            'isPreview' => false,
            'slug'      => $slug,
            'token'     => $token,
        ]));
    }

    /**
     * Store customer review submission scoped strictly to the tenant and booking.
     */
    public function submit(Request $request, string $slug, string $token)
    {
        $context = $this->resolveTenantContext($slug, $token);
        if (!$context) {
            abort(404, 'Review link is invalid or no longer active.');
        }

        /** @var Company $company */
        $company = $context['company'];
        /** @var ReviewFormSetting $formSetting */
        $formSetting = $context['formSetting'];
        /** @var ServiceBooking $booking */
        $booking = $context['booking'];
        $bookingServices = $context['bookingServices'];
        $blocks = $context['blocks'];

        if (!$formSetting->is_active) {
            return back()->with('error', 'Reviews are currently paused for this salon.');
        }

        if ($context['existingReview']) {
            return redirect()
                ->route('public_review.show', ['slug' => $slug, 'token' => $token])
                ->with('info', 'You have already submitted a review for this appointment.');
        }

        $rules = [];
        $attributes = [];

        $hasOverallBlock  = false;
        $hasStaffBlock    = false;
        $hasServicesBlock = false;
        $hasRecommend     = false;
        $hasComment       = false;

        foreach ($blocks as $block) {
            if (empty($block['visible'])) {
                continue;
            }

            $type       = $block['type'] ?? '';
            $isRequired = !empty($block['required']);
            $label      = $block['label'] ?? 'Field';

            if ($type === 'system_overall_rating') {
                $hasOverallBlock = true;
                $rules['overall_rating'] = ($isRequired ? 'required' : 'nullable') . '|integer|min:1|max:5';
                $attributes['overall_rating'] = $label;
            } elseif ($type === 'system_staff_rating') {
                $hasStaffBlock = true;
                $rules['staff_rating'] = ($isRequired ? 'required' : 'nullable') . '|integer|min:1|max:5';
                $attributes['staff_rating'] = $label;
            } elseif ($type === 'system_service_ratings' && $bookingServices->isNotEmpty()) {
                $hasServicesBlock = true;
                foreach ($bookingServices as $svc) {
                    $key = 'service_ratings.' . $svc->id;
                    $rules[$key] = ($isRequired ? 'required' : 'nullable') . '|integer|min:1|max:5';
                    $attributes[$key] = $svc->name . ' rating';
                }
            } elseif ($type === 'system_recommend') {
                $hasRecommend = true;
                $rules['would_recommend'] = ($isRequired ? 'required' : 'nullable') . '|in:0,1';
                $attributes['would_recommend'] = $label;
            } elseif ($type === 'system_comment') {
                $hasComment = true;
                $rules['comment'] = ($isRequired ? 'required' : 'nullable') . '|string|max:2000';
                $attributes['comment'] = $label;
            } elseif (!empty($block['is_custom'])) {
                $fieldId = $block['id'];
                $key     = 'custom_fields.' . $fieldId;
                $attributes[$key] = $label;

                if ($type === 'custom_rating') {
                    $rules[$key] = ($isRequired ? 'required' : 'nullable') . '|integer|min:1|max:5';
                } elseif ($type === 'custom_select') {
                    $options = $block['options'] ?? [];
                    $inRule  = !empty($options) ? ('|in:' . implode(',', array_map(fn ($o) => str_replace(',', '\,', (string) $o), $options))) : '';
                    $rules[$key] = ($isRequired ? 'required' : 'nullable') . '|string|max:255';
                } elseif ($type === 'custom_checkbox') {
                    $rules[$key] = $isRequired ? 'accepted' : 'nullable|in:0,1,on,true';
                } elseif ($type === 'custom_textarea') {
                    $rules[$key] = ($isRequired ? 'required' : 'nullable') . '|string|max:2000';
                } else {
                    $rules[$key] = ($isRequired ? 'required' : 'nullable') . '|string|max:500';
                }
            }
        }

        $validator = Validator::make($request->all(), $rules, [], $attributes);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $overallRating = $hasOverallBlock && $request->filled('overall_rating')
            ? (int) $request->input('overall_rating')
            : null;

        $staffRating = ($hasStaffBlock && $request->filled('staff_rating'))
            ? (int) $request->input('staff_rating')
            : null;

        $serviceRatingsInput = $hasServicesBlock ? (array) $request->input('service_ratings', []) : [];
        $validServiceIds     = $bookingServices->pluck('id')->map(fn ($id) => (int) $id)->all();

        $normalizedServiceRatings = [];
        foreach ($validServiceIds as $svcId) {
            if (isset($serviceRatingsInput[$svcId]) && is_numeric($serviceRatingsInput[$svcId])) {
                $val = (int) $serviceRatingsInput[$svcId];
                if ($val >= 1 && $val <= 5) {
                    $normalizedServiceRatings[$svcId] = $val;
                }
            }
        }

        // Compute fallback overall_rating when overall block was hidden or optional and left blank.
        if ($overallRating === null) {
            $pool = array_values($normalizedServiceRatings);
            if ($staffRating !== null) {
                $pool[] = $staffRating;
            }
            $overallRating = count($pool) > 0 ? (int) round(array_sum($pool) / count($pool)) : 5;
        }

        $customResponses = [];
        $customInput     = (array) $request->input('custom_fields', []);
        foreach ($blocks as $block) {
            if (empty($block['visible']) || empty($block['is_custom'])) {
                continue;
            }
            $fid  = $block['id'];
            $type = $block['type'] ?? 'custom_text';
            $val  = $customInput[$fid] ?? null;

            if ($type === 'custom_checkbox') {
                $val = !empty($val) ? 'Yes' : 'No';
            }

            if ($val !== null && $val !== '') {
                $customResponses[] = [
                    'id'    => $fid,
                    'label' => $block['label'] ?? $fid,
                    'type'  => $type,
                    'value' => is_scalar($val) ? (string) $val : json_encode($val),
                ];
            }
        }

        DB::transaction(function () use (
            $company,
            $booking,
            $overallRating,
            $staffRating,
            $hasRecommend,
            $hasComment,
            $request,
            $customResponses,
            $normalizedServiceRatings
        ) {
            $review = ServiceReview::create([
                'company_id'       => (int) $company->id,
                'booking_id'       => (int) $booking->id,
                'customer_id'      => $booking->customer_id ?: null,
                'user_id'          => $booking->user_id ?: null,
                'overall_rating'   => $overallRating,
                'staff_rating'     => $staffRating,
                'would_recommend'  => $hasRecommend && $request->has('would_recommend')
                    ? (bool) ((int) $request->input('would_recommend'))
                    : null,
                'comment'          => $hasComment ? $request->input('comment') : null,
                'custom_responses' => count($customResponses) > 0 ? $customResponses : null,
                'is_published'     => true,
                'submitted_at'     => now(),
            ]);

            foreach ($normalizedServiceRatings as $serviceId => $rating) {
                ServiceReviewItem::create([
                    'company_id'        => (int) $company->id,
                    'service_review_id' => $review->id,
                    'service_id'        => $serviceId,
                    'user_id'           => $booking->user_id ?: null,
                    'rating'            => $rating,
                ]);
            }
        });

        return redirect()
            ->route('public_review.show', ['slug' => $slug, 'token' => $token])
            ->with('review_submitted', true);
    }

    /**
     * Resolve booking & company ensuring slug and token belong to the same active tenant.
     */
    protected function resolveTenantContext(string $slug, string $token): ?array
    {
        $pageSetting = BookingPageSetting::where('slug', $slug)->first();
        if (!$pageSetting) {
            return null;
        }

        $company = Company::find($pageSetting->company_id);
        if (!$company || !$company->is_active || $company->is_deleted) {
            return null;
        }

        $booking = ServiceBooking::with(['customer', 'user', 'bookingdetail.service', 'services', 'review.items.service'])
            ->where('review_token', $token)
            ->where('company_id', $company->id)
            ->first();

        if (!$booking) {
            return null;
        }

        $formSetting    = ReviewFormSetting::getOrCreateForCompany((int) $company->id);
        $companySetting = DB::table('company_settings')->where('company_id', $company->id)->first();

        $bookingServices = $booking->bookingdetail
            ->map(fn ($detail) => $detail->service)
            ->filter()
            ->unique('id')
            ->values();

        if ($bookingServices->isEmpty() && $booking->services->isNotEmpty()) {
            $bookingServices = $booking->services->unique('id')->values();
        }

        return [
            'company'         => $company,
            'pageSetting'     => $pageSetting,
            'formSetting'     => $formSetting,
            'companySetting'  => $companySetting,
            'booking'         => $booking,
            'bookingServices' => $bookingServices,
            'blocks'          => $formSetting->getOrderedBlocks(),
            'existingReview'  => $booking->review,
        ];
    }
}
