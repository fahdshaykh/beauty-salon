<?php

namespace App\Http\Controllers;

use App\Company;
use App\Models\ReviewFormSetting;
use App\Services;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReviewFormBuilderController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (!auth()->user() || !auth()->user()->hasRole('admin')) {
                abort(403);
            }

            return $next($request);
        });
    }

    /**
     * Show the drag-and-drop Review Form Builder.
     */
    public function index()
    {
        $companyId = (int) auth()->user()->company_id;
        $company   = Company::findOrFail($companyId);

        $pageSetting    = ReviewFormSetting::resolveTenantBookingSetting($companyId);
        $setting        = ReviewFormSetting::getOrCreateForCompany($companyId);
        $companySetting = DB::table('company_settings')->where('company_id', $companyId)->first();
        $blocks         = $setting->getOrderedBlocks();

        return view('review_builder.index', compact(
            'company',
            'pageSetting',
            'setting',
            'companySetting',
            'blocks'
        ));
    }

    /**
     * Save builder blocks (drag & drop order/config) or branding settings.
     */
    public function save(Request $request)
    {
        $companyId = (int) auth()->user()->company_id;
        $setting   = ReviewFormSetting::getOrCreateForCompany($companyId);
        $section   = $request->input('section', 'builder');

        if ($section === 'branding') {
            $validated = $request->validate([
                'page_title'           => 'required|string|max:255',
                'subtitle'             => 'nullable|string|max:500',
                'thank_you_title'      => 'nullable|string|max:255',
                'thank_you_message'    => 'nullable|string|max:2000',
                'primary_color'        => 'required|string|max:20',
                'secondary_color'      => 'required|string|max:20',
                'is_active'            => 'nullable|boolean',
                'show_company_logo'    => 'nullable|boolean',
                'show_booking_summary' => 'nullable|boolean',
            ]);

            $setting->update([
                'page_title'           => trim($validated['page_title']),
                'subtitle'             => $validated['subtitle'] ?? null,
                'thank_you_title'      => $validated['thank_you_title'] ?? 'Thank You for Your Review!',
                'thank_you_message'    => $validated['thank_you_message'] ?? null,
                'primary_color'        => $validated['primary_color'],
                'secondary_color'      => $validated['secondary_color'],
                'is_active'            => $request->boolean('is_active'),
                'show_company_logo'    => $request->boolean('show_company_logo'),
                'show_booking_summary' => $request->boolean('show_booking_summary'),
            ]);
        } else {
            $rawBlocks = $request->input('blocks_json');
            $decoded   = is_string($rawBlocks) ? json_decode($rawBlocks, true) : $request->input('blocks', []);

            if (!is_array($decoded) || count($decoded) === 0) {
                return response()->json([
                    'message' => 'Please include at least one block in your review form.',
                ], 422);
            }

            $normalized = $this->sanitizeBlocks($decoded);
            $setting->update([
                'form_blocks' => $normalized,
            ]);
        }

        $setting->refresh();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success'     => 'Review form settings saved successfully!',
                'section'     => $section,
                'blocks'      => $setting->getOrderedBlocks(),
                'preview_url' => route('review_builder.preview'),
            ]);
        }

        return back()->with('success', 'Review form settings saved successfully!');
    }

    /**
     * Reset form blocks to the default layout.
     */
    public function resetDefaults(Request $request)
    {
        $companyId = (int) auth()->user()->company_id;
        $setting   = ReviewFormSetting::getOrCreateForCompany($companyId);

        $defaults = ReviewFormSetting::defaultBlocks();
        $setting->update(['form_blocks' => $defaults]);

        return response()->json([
            'success'     => 'Review form layout restored to default blocks.',
            'blocks'      => $defaults,
            'preview_url' => route('review_builder.preview'),
        ]);
    }

    /**
     * Render live mobile preview inside the builder iframe.
     */
    public function preview()
    {
        $companyId      = (int) auth()->user()->company_id;
        $company        = Company::findOrFail($companyId);
        $pageSetting    = ReviewFormSetting::resolveTenantBookingSetting($companyId);
        $formSetting    = ReviewFormSetting::getOrCreateForCompany($companyId);
        $companySetting = DB::table('company_settings')->where('company_id', $companyId)->first();

        $sampleServices = Services::where('company_id', $companyId)
            ->where('is_active', 1)
            ->limit(2)
            ->get(['id', 'name', 'price']);

        if ($sampleServices->isEmpty()) {
            $sampleServices = collect([
                (object) ['id' => 1, 'name' => 'Signature Hair Styling', 'price' => 45.00],
                (object) ['id' => 2, 'name' => 'Deluxe Spa Facial', 'price' => 65.00],
            ]);
        }

        $samplePerformer = User::where('company_id', $companyId)
            ->where('is_active', 1)
            ->where('is_deleted', 0)
            ->first(['id', 'name', 'image', 'position']);

        $booking = (object) [
            'id'         => 0,
            'invoice'    => 'INV-1042',
            'due_date'   => now()->format('Y-m-d'),
            'due_time'   => '02:30 PM',
            'user'       => $samplePerformer ?: (object) ['name' => 'Sarah Jenkins', 'image' => null, 'position' => 'Senior Specialist'],
            'customer'   => (object) ['first_name' => 'Alex', 'last_name' => 'Morgan'],
        ];

        $blocks          = $formSetting->getOrderedBlocks();
        $bookingServices = $sampleServices;
        $existingReview  = null;
        $isPreview       = true;
        $slug            = $pageSetting->slug;
        $token           = 'preview';

        return view('public_reviews.show', compact(
            'company',
            'pageSetting',
            'formSetting',
            'companySetting',
            'booking',
            'bookingServices',
            'blocks',
            'existingReview',
            'isPreview',
            'slug',
            'token'
        ));
    }

    /**
     * Normalize and validate drag-and-drop block structure.
     */
    protected function sanitizeBlocks(array $rawBlocks): array
    {
        $systemDefaults = collect(ReviewFormSetting::defaultBlocks())->keyBy('id');
        $allowedCustomTypes = ['custom_text', 'custom_textarea', 'custom_rating', 'custom_select', 'custom_checkbox'];

        $sanitized = [];
        $seenIds   = [];

        foreach ($rawBlocks as $block) {
            if (!is_array($block)) {
                continue;
            }

            $id       = trim((string) ($block['id'] ?? ''));
            $isCustom = !empty($block['is_custom']);

            if ($systemDefaults->has($id) && !$isCustom) {
                $def = $systemDefaults->get($id);
                if (in_array($id, $seenIds, true)) {
                    continue;
                }
                $seenIds[] = $id;

                $sanitized[] = [
                    'id'          => $id,
                    'type'        => $def['type'],
                    'label'       => Str::limit(trim((string) ($block['label'] ?? $def['label'])) ?: $def['label'], 160, ''),
                    'placeholder' => Str::limit(trim((string) ($block['placeholder'] ?? $def['placeholder'])), 255, ''),
                    'visible'     => !empty($block['visible']),
                    'required'    => ($id === 'booking_summary') ? false : !empty($block['required']),
                    'is_custom'   => false,
                    'options'     => [],
                ];
                continue;
            }

            $type = (string) ($block['type'] ?? 'custom_text');
            if (!in_array($type, $allowedCustomTypes, true)) {
                $type = 'custom_text';
            }

            if ($id === '' || in_array($id, $seenIds, true) || !preg_match('/^[a-zA-Z0-9_\-]+$/', $id)) {
                $id = 'custom_' . Str::lower(Str::random(8));
            }
            $seenIds[] = $id;

            $options = [];
            if ($type === 'custom_select') {
                $rawOpts = $block['options'] ?? [];
                if (is_string($rawOpts)) {
                    $rawOpts = preg_split('/\r\n|\r|\n|,/', $rawOpts);
                }
                if (is_array($rawOpts)) {
                    $options = array_values(array_filter(array_map(fn ($o) => trim((string) $o), $rawOpts), fn ($o) => $o !== ''));
                }
                if (empty($options)) {
                    $options = ['Option 1', 'Option 2'];
                }
            }

            $sanitized[] = [
                'id'          => $id,
                'type'        => $type,
                'label'       => Str::limit(trim((string) ($block['label'] ?? 'Custom Question')) ?: 'Custom Question', 160, ''),
                'placeholder' => Str::limit(trim((string) ($block['placeholder'] ?? '')), 255, ''),
                'visible'     => !empty($block['visible']),
                'required'    => !empty($block['required']),
                'is_custom'   => true,
                'options'     => $options,
            ];
        }

        // Ensure all system blocks remain present in config even if dropped client-side.
        foreach ($systemDefaults as $sysId => $def) {
            if (!in_array($sysId, $seenIds, true)) {
                $def['visible'] = false;
                $sanitized[]    = $def;
            }
        }

        return $sanitized;
    }
}
