<?php

namespace App\Jobs;

use App\Customer;
use App\Mail\ReviewRequestMailable;
use App\Models\ReviewFormSetting;
use App\Models\ServiceReview;
use App\ServiceBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SendReviewRequestEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [30, 120, 300];

    public int $bookingId;
    public int $companyId;
    public bool $forceResend;

    public function __construct(int $bookingId, int $companyId, bool $forceResend = false)
    {
        $this->bookingId   = $bookingId;
        $this->companyId   = $companyId;
        $this->forceResend = $forceResend;
    }

    public function handle(): void
    {
        $setting = DB::table('company_settings')
            ->where('company_id', $this->companyId)
            ->first();

        if (!$setting || empty($setting->review_email_permission)) {
            return;
        }

        $booking = ServiceBooking::with(['customer', 'user'])
            ->where('id', $this->bookingId)
            ->where('company_id', $this->companyId)
            ->first();

        if (!$booking || (int) $booking->service_status !== ServiceBooking::STATUS_COMPLETED) {
            return;
        }

        if (!$this->forceResend && !empty($booking->review_email_sent_at)) {
            return;
        }

        // Skip sending if the customer has already submitted a review for this booking.
        if (ServiceReview::where('booking_id', $booking->id)->exists()) {
            return;
        }

        $customer = $booking->customer ?? ($booking->customer_id ? Customer::find($booking->customer_id) : null);
        if (!$customer || empty($customer->email) || !filter_var($customer->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        if (empty($booking->review_token)) {
            $booking->review_token = Str::random(48);
            $booking->save();
        }

        $pageSetting = ReviewFormSetting::resolveTenantBookingSetting($this->companyId);
        $formSetting = ReviewFormSetting::getOrCreateForCompany($this->companyId);

        if (!$formSetting->is_active) {
            return;
        }

        $services = DB::table('booking_details')
            ->join('services', 'services.id', '=', 'booking_details.service_id')
            ->where('booking_details.booking_id', $booking->id)
            ->pluck('services.name')
            ->implode(', ');

        $reviewUrl = route('public_review.show', [
            'slug'  => $pageSetting->slug,
            'token' => $booking->review_token,
        ]);

        $companyTitle = $setting->site_name ?? ($pageSetting->page_title ?: 'Beauty Salon');
        $customerName = $customer->customer_name ?: trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''));
        if ($customerName === '') {
            $customerName = 'Valued Customer';
        }

        $reviewData = [
            'customer_name'  => $customerName,
            'invoice_number' => $booking->invoice ?: ('BK-' . str_pad((string) $booking->id, 5, '0', STR_PAD_LEFT)),
            'due_date'       => !empty($booking->due_date) ? date('d/m/Y', strtotime($booking->due_date)) : '',
            'due_time'       => $booking->due_time ?? '',
            'services'       => $services,
            'performer_name' => optional($booking->user)->name ?? '',
            'company_title'  => $companyTitle,
            'form_title'     => $formSetting->page_title ?: "We'd Love Your Feedback!",
            'primary_color'  => $formSetting->primary_color ?: '#4b49ac',
            'review_url'     => $reviewUrl,
        ];

        $fromAddress = !empty($setting->from_email)
            ? $setting->from_email
            : config('mail.from.address', 'noreply@salon.com');

        Mail::to($customer->email)->send(new ReviewRequestMailable(
            $reviewData,
            'How was your visit at ' . $companyTitle . '? Leave a Review',
            $fromAddress,
            $companyTitle
        ));

        DB::table('service_bookings')
            ->where('id', $booking->id)
            ->where('company_id', $this->companyId)
            ->update([
                'review_email_sent_at' => now(),
                'updated_at'           => now(),
            ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SendReviewRequestEmailJob failed', [
            'booking_id' => $this->bookingId,
            'company_id' => $this->companyId,
            'error'      => $exception->getMessage(),
        ]);
    }
}
