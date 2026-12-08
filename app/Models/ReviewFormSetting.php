<?php

namespace App\Models;

use App\Company;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ReviewFormSetting extends Model
{
    use HasFactory;

    protected $table = 'review_form_settings';

    protected $fillable = [
        'company_id',
        'is_active',
        'page_title',
        'subtitle',
        'thank_you_title',
        'thank_you_message',
        'primary_color',
        'secondary_color',
        'show_company_logo',
        'show_booking_summary',
        'form_blocks',
    ];

    protected $casts = [
        'is_active'            => 'boolean',
        'show_company_logo'    => 'boolean',
        'show_booking_summary' => 'boolean',
        'form_blocks'          => 'array',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /**
     * Default ordered drag-and-drop blocks for a tenant's review page.
     */
    public static function defaultBlocks(): array
    {
        return [
            [
                'id'          => 'booking_summary',
                'type'        => 'system_summary',
                'label'       => 'Appointment & Staff Summary',
                'placeholder' => 'Shows invoice number, appointment date, services & specialist name.',
                'visible'     => true,
                'required'    => false,
                'is_custom'   => false,
                'options'     => [],
            ],
            [
                'id'          => 'overall_rating',
                'type'        => 'system_overall_rating',
                'label'       => 'How would you rate your overall experience?',
                'placeholder' => 'Tap a star from 1 (Poor) to 5 (Excellent)',
                'visible'     => true,
                'required'    => true,
                'is_custom'   => false,
                'options'     => [],
            ],
            [
                'id'          => 'staff_rating',
                'type'        => 'system_staff_rating',
                'label'       => 'How was the service provided by your specialist?',
                'placeholder' => 'Rate the team member who performed your service',
                'visible'     => true,
                'required'    => false,
                'is_custom'   => false,
                'options'     => [],
            ],
            [
                'id'          => 'service_ratings',
                'type'        => 'system_service_ratings',
                'label'       => 'Rate the Services You Received',
                'placeholder' => 'Individual star rating for each service in this booking',
                'visible'     => true,
                'required'    => false,
                'is_custom'   => false,
                'options'     => [],
            ],
            [
                'id'          => 'recommend_toggle',
                'type'        => 'system_recommend',
                'label'       => 'Would you recommend us to friends or family?',
                'placeholder' => '',
                'visible'     => true,
                'required'    => false,
                'is_custom'   => false,
                'options'     => [],
            ],
            [
                'id'          => 'comment_box',
                'type'        => 'system_comment',
                'label'       => 'Share Your Feedback',
                'placeholder' => 'Tell us what you loved or how we can improve...',
                'visible'     => true,
                'required'    => false,
                'is_custom'   => false,
                'options'     => [],
            ],
        ];
    }

    /**
     * Get the ordered blocks normalized with defaults if empty.
     */
    public function getOrderedBlocks(): array
    {
        if (is_array($this->form_blocks) && count($this->form_blocks) > 0) {
            return array_values($this->form_blocks);
        }

        return self::defaultBlocks();
    }

    /**
     * Ensure a ReviewFormSetting record exists for the given company.
     */
    public static function getOrCreateForCompany(int $companyId): self
    {
        $bookingPage = BookingPageSetting::where('company_id', $companyId)->first();

        return self::firstOrCreate(
            ['company_id' => $companyId],
            [
                'is_active'            => true,
                'page_title'           => "We'd Love Your Feedback",
                'subtitle'             => 'Your review helps us celebrate our team and serve you even better.',
                'thank_you_title'      => 'Thank You for Your Review!',
                'thank_you_message'    => 'We truly appreciate you taking the time to share your experience with us.',
                'primary_color'        => $bookingPage->primary_color ?? '#4b49ac',
                'secondary_color'      => $bookingPage->secondary_color ?? '#7978e9',
                'show_company_logo'    => true,
                'show_booking_summary' => true,
                'form_blocks'          => self::defaultBlocks(),
            ]
        );
    }

    /**
     * Resolve (or auto-provision with a collision-safe slug) BookingPageSetting for tenant URLs.
     */
    public static function resolveTenantBookingSetting(int $companyId): BookingPageSetting
    {
        $existing = BookingPageSetting::where('company_id', $companyId)->first();
        if ($existing) {
            return $existing;
        }

        $company  = Company::find($companyId);
        $baseSlug = Str::slug(($company && $company->company_name) ? $company->company_name : ('company-' . $companyId));
        if ($baseSlug === '') {
            $baseSlug = 'company-' . $companyId;
        }

        $slug = $baseSlug;
        if (BookingPageSetting::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $companyId;
        }
        while (BookingPageSetting::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $companyId . '-' . Str::lower(Str::random(4));
        }

        return BookingPageSetting::create([
            'company_id'               => $companyId,
            'slug'                     => $slug,
            'page_title'               => ($company && $company->company_name) ? $company->company_name : 'Service Booking',
            'tagline'                  => 'Book your appointment online in minutes',
            'about_text'               => 'Choose your preferred service, specialist, and time slot. Quality guaranteed.',
            'primary_color'            => '#4b49ac',
            'secondary_color'          => '#7978e9',
            'allowed_service_modes'    => 'both',
            'enable_technician_picker' => true,
            'enable_advance_payment'   => false,
            'enable_ai_assistant'      => true,
            'enable_customer_notes'    => true,
            'is_published'             => true,
        ]);
    }
}
