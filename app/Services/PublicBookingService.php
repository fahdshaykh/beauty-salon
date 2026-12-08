<?php

namespace App\Services;

use App\Models\BookingPageSetting;
use App\Models\BookingAutomation;
use App\Company;
use App\Category;
use App\Services as SalonService;
use App\User;
use App\Customer;
use App\ServiceBooking;
use App\BookingDetail;
use App\CompanySetting;
use App\Notifications\PublicBookingCreatedNotification;
use App\Services\Bookings\BookingAvailabilityService;
use App\Services\Bookings\ServiceBookingActivityService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PublicBookingService
{
    protected $availabilityService;
    protected $automationService;
    protected $activityService;

    public function __construct(
        BookingAvailabilityService $availabilityService,
        BookingAutomationService $automationService,
        ServiceBookingActivityService $activityService
    ) {
        $this->availabilityService = $availabilityService;
        $this->automationService   = $automationService;
        $this->activityService     = $activityService;
    }

    /**
     * Resolve public booking page data by slug.
     */
    public function resolvePageData(string $slug): ?array
    {
        $setting = BookingPageSetting::where('slug', $slug)
            ->where('is_published', true)
            ->first();

        if (!$setting) {
            return null;
        }

        $companyId = $setting->company_id;
        $company   = Company::find($companyId);

        if (!$company || !$company->is_active || $company->is_deleted) {
            return null;
        }

        // Active categories with services
        $categories = Category::where('company_id', $companyId)
            ->where('is_active', 1)
            ->with(['services_booking' => function ($q) use ($companyId) {
                $q->where('company_id', $companyId);
            }])
            ->get();

        // Active staff / technicians
        $technicians = User::where('company_id', $companyId)
            ->where('is_active', 1)
            ->where('is_deleted', 0)
            ->select('id', 'name', 'phone', 'email', 'image', 'position')
            ->get();

        // Company Settings for tax, currency, and payments
        $companySetting = DB::table('company_settings')->where('company_id', $companyId)->first();

        $services = $categories->pluck('services_booking')->flatten();

        return [
            'setting'         => $setting,
            'company'         => $company,
            'categories'      => $categories,
            'services'        => $services,
            'technicians'     => $technicians,
            'companySetting'  => $companySetting,
        ];
    }

    public const OPEN_HOUR = 9;
    public const CLOSE_HOUR = 20;

    /**
     * Compute open real-time slots for a given date and service duration (single DB query).
     */
    public function getAvailableSlots(int $companyId, string $date, ?int $userId = null, int $durationMinutes = 30): array
    {
        $durationMinutes = max(15, $durationMinutes);
        $targetDate = Carbon::parse($date)->startOfDay();
        $today = now()->startOfDay();

        if ($targetDate->lt($today)) {
            return [];
        }

        $activeStaff = $this->getActiveStaffIds($companyId);
        if (empty($activeStaff)) {
            return [];
        }

        $staffToCheck = ($userId && in_array($userId, $activeStaff, true)) ? [$userId] : $activeStaff;
        $dayBookings = $this->getDayBookings($companyId, $date, $staffToCheck);

        $slots = [];
        $now = now();

        for ($hour = self::OPEN_HOUR; $hour < self::CLOSE_HOUR; $hour++) {
            foreach ([0, 30] as $minute) {
                $slotStart = Carbon::parse($date . ' ' . sprintf('%02d:%02d:00', $hour, $minute));

                if ($targetDate->equalTo($today) && $slotStart->lte($now)) {
                    continue;
                }

                $slotEnd = $slotStart->copy()->addMinutes($durationMinutes);
                $isAvailable = false;

                foreach ($staffToCheck as $staffId) {
                    if ($this->availabilityService->findConflictsInCollection($dayBookings, $staffId, $date, $slotStart, $slotEnd)->isEmpty()) {
                        $isAvailable = true;
                        break;
                    }
                }

                if ($isAvailable) {
                    $slots[] = [
                        'time_24'   => $slotStart->format('H:i'),
                        'time_12'   => $slotStart->format('h:i A'),
                        'available' => true,
                    ];
                }
            }
        }

        return $slots;
    }

    /**
     * Check custom requested time availability with human-readable conflicts & nearest alternatives.
     */
    public function checkTimeAvailability(
        int $companyId,
        string $date,
        string $rawTime,
        ?int $userId = null,
        int $durationMinutes = 30
    ): array {
        $durationMinutes = max(15, $durationMinutes);
        $targetDate = Carbon::parse($date)->startOfDay();
        $today = now()->startOfDay();

        try {
            $parsedTime = Carbon::parse($rawTime)->format('H:i:00');
            $requestedStart = Carbon::parse($date . ' ' . $parsedTime);
        } catch (\Exception $e) {
            return [
                'available'   => false,
                'reason'      => 'invalid_time',
                'message'     => 'Please enter a valid appointment time.',
                'conflicts'   => [],
                'suggestions' => [],
            ];
        }

        $requestedEnd = $requestedStart->copy()->addMinutes($durationMinutes);
        $time12 = $requestedStart->format('h:i A');
        $endTime12 = $requestedEnd->format('h:i A');

        $activeStaff = $this->getActiveStaffIds($companyId);
        if (empty($activeStaff)) {
            return [
                'available'   => false,
                'reason'      => 'no_staff',
                'message'     => 'No specialists are currently available for online booking.',
                'time_24'     => $requestedStart->format('H:i'),
                'time_12'     => $time12,
                'end_time_12' => $endTime12,
                'conflicts'   => [],
                'suggestions' => [],
            ];
        }

        $specificStaff = ($userId && in_array($userId, $activeStaff, true)) ? $userId : null;
        $staffToCheck = $specificStaff ? [$specificStaff] : $activeStaff;
        $dayBookings = $this->getDayBookings($companyId, $date, $staffToCheck);

        // 1. Reject past dates/times
        if ($targetDate->lt($today) || ($targetDate->equalTo($today) && $requestedStart->lte(now()))) {
            return [
                'available'   => false,
                'reason'      => 'past_time',
                'message'     => "{$time12} has already passed. Please choose an upcoming time.",
                'time_24'     => $requestedStart->format('H:i'),
                'time_12'     => $time12,
                'end_time_12' => $endTime12,
                'conflicts'   => [],
                'suggestions' => $this->suggestNearestAvailableTimes($companyId, $date, $requestedStart, $staffToCheck, $dayBookings, $durationMinutes),
            ];
        }

        // 2. Enforce business hours (09:00 AM - 08:00 PM start)
        $openBound = Carbon::parse($date . ' ' . sprintf('%02d:00:00', self::OPEN_HOUR));
        $closeBound = Carbon::parse($date . ' ' . sprintf('%02d:00:00', self::CLOSE_HOUR));

        if ($requestedStart->lt($openBound) || $requestedStart->gte($closeBound)) {
            $referenceStart = $requestedStart->lt($openBound) ? $openBound : $openBound;
            return [
                'available'   => false,
                'reason'      => 'outside_hours',
                'message'     => "{$time12} is outside our booking hours (09:00 AM – 08:00 PM). Please pick an open time below.",
                'time_24'     => $requestedStart->format('H:i'),
                'time_12'     => $time12,
                'end_time_12' => $endTime12,
                'conflicts'   => [],
                'suggestions' => $this->suggestNearestAvailableTimes($companyId, $date, $referenceStart, $staffToCheck, $dayBookings, $durationMinutes),
            ];
        }

        // 3. Check if at least one candidate technician is free for [requestedStart, requestedEnd]
        $bestStaffId = null;
        $collectedConflicts = collect();

        foreach ($staffToCheck as $staffId) {
            $conflicts = $this->availabilityService->findConflictsInCollection(
                $dayBookings,
                $staffId,
                $date,
                $requestedStart,
                $requestedEnd
            );
            if ($conflicts->isEmpty()) {
                $bestStaffId = $staffId;
                break;
            }
            $collectedConflicts = $collectedConflicts->merge($conflicts);
        }

        if ($bestStaffId !== null) {
            $staffName = $specificStaff ? null : User::where('id', $bestStaffId)->value('name');
            return [
                'available'   => true,
                'reason'      => 'ok',
                'message'     => $staffName
                    ? "Available! {$time12} – {$endTime12} ({$durationMinutes} mins, {$staffName} is free)"
                    : "Available! {$time12} – {$endTime12} ({$durationMinutes} mins)",
                'time_24'     => $requestedStart->format('H:i'),
                'time_12'     => $time12,
                'end_time_12' => $endTime12,
                'duration'    => $durationMinutes,
                'conflicts'   => [],
                'suggestions' => [],
            ];
        }

        // 4. Format human-readable conflicts & nearest available suggestions
        $formattedConflicts = $collectedConflicts->map(function ($b) use ($date) {
            $rawTime = $b->getRawOriginal('due_time') ?: $b->due_time;
            $start = Carbon::parse($date . ' ' . $rawTime);
            $dur = (int) ($b->service_time ?: 30);
            $end = $start->copy()->addMinutes($dur > 0 ? $dur : 30);
            return [
                'start_24' => $start->format('H:i'),
                'start_12' => $start->format('h:i A'),
                'end_12'   => $end->format('h:i A'),
                'duration' => $dur > 0 ? $dur : 30,
            ];
        })->unique(fn ($c) => $c['start_24'] . '-' . $c['end_12'])->values()->toArray();

        $firstConflict = $formattedConflicts[0] ?? null;
        $conflictSummary = $firstConflict
            ? " ({$firstConflict['start_12']} – {$firstConflict['end_12']})"
            : '';

        return [
            'available'   => false,
            'reason'      => 'conflict',
            'message'     => "{$time12} is not available — it overlaps an existing appointment{$conflictSummary}. Try one of these open times:",
            'time_24'     => $requestedStart->format('H:i'),
            'time_12'     => $time12,
            'end_time_12' => $endTime12,
            'conflicts'   => $formattedConflicts,
            'suggestions' => $this->suggestNearestAvailableTimes($companyId, $date, $requestedStart, $staffToCheck, $dayBookings, $durationMinutes),
        ];
    }

    /**
     * Suggest up to 6 nearest open start times, combining exact gap end times & 30-min intervals.
     */
    protected function suggestNearestAvailableTimes(
        int $companyId,
        string $date,
        Carbon $requestedStart,
        array $staffToCheck,
        $dayBookings,
        int $durationMinutes,
        int $limit = 6
    ): array {
        $targetDate = Carbon::parse($date)->startOfDay();
        $today = now()->startOfDay();
        $now = now();
        $openBound = Carbon::parse($date . ' ' . sprintf('%02d:00:00', self::OPEN_HOUR));
        $closeBound = Carbon::parse($date . ' ' . sprintf('%02d:00:00', self::CLOSE_HOUR));

        $candidates = [];

        // Standard 30-minute grid points
        for ($hour = self::OPEN_HOUR; $hour < self::CLOSE_HOUR; $hour++) {
            foreach ([0, 30] as $minute) {
                $t = Carbon::parse($date . ' ' . sprintf('%02d:%02d:00', $hour, $minute));
                $candidates[$t->format('H:i')] = $t;
            }
        }

        // Exact end times of existing bookings so e.g. 10:00-10:45 suggests 10:45 AM right away!
        foreach ($dayBookings as $b) {
            $rawTime = $b->getRawOriginal('due_time') ?: $b->due_time;
            if (empty($rawTime)) {
                continue;
            }
            try {
                $bStart = Carbon::parse($date . ' ' . $rawTime);
                $dur = (int) ($b->service_time ?: 30);
                $bEnd = $bStart->copy()->addMinutes($dur > 0 ? $dur : 30);
                if ($bEnd->gte($openBound) && $bEnd->lt($closeBound)) {
                    $candidates[$bEnd->format('H:i')] = $bEnd;
                }
            } catch (\Exception $e) {
                continue;
            }
        }

        $available = [];
        foreach ($candidates as $key => $candStart) {
            if ($targetDate->equalTo($today) && $candStart->lte($now)) {
                continue;
            }
            if ($candStart->lt($openBound) || $candStart->gte($closeBound)) {
                continue;
            }
            $candEnd = $candStart->copy()->addMinutes($durationMinutes);

            $isFree = false;
            foreach ($staffToCheck as $staffId) {
                if ($this->availabilityService->findConflictsInCollection($dayBookings, $staffId, $date, $candStart, $candEnd)->isEmpty()) {
                    $isFree = true;
                    break;
                }
            }

            if ($isFree) {
                $diffSeconds = abs($candStart->timestamp - $requestedStart->timestamp);
                // Prefer same-day after/nearest times slightly ahead of far-past times on tie
                $afterPenalty = $candStart->lt($requestedStart) ? 1 : 0;
                $available[] = [
                    'time_24' => $candStart->format('H:i'),
                    'time_12' => $candStart->format('h:i A'),
                    'sort'    => [$diffSeconds, $afterPenalty, $candStart->timestamp],
                ];
            }
        }

        usort($available, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return array_map(
            fn ($item) => ['time_24' => $item['time_24'], 'time_12' => $item['time_12']],
            array_slice($available, 0, $limit)
        );
    }

    protected function getActiveStaffIds(int $companyId): array
    {
        return User::where('company_id', $companyId)
            ->where('is_active', 1)
            ->where('is_deleted', 0)
            ->pluck('id')
            ->toArray();
    }

    protected function getDayBookings(int $companyId, string $date, array $staffIds)
    {
        if (empty($staffIds)) {
            return collect();
        }

        return ServiceBooking::where('company_id', $companyId)
            ->whereIn('user_id', $staffIds)
            ->where('due_date', $date)
            ->whereNotIn('service_status', [ServiceBooking::STATUS_CANCELLED])
            ->get(['id', 'user_id', 'due_date', 'due_time', 'service_time']);
    }

    /**
     * Store a public booking, auto-resolving customer and assigning technician.
     */
    public function storePublicBooking(int $companyId, array $data): array
    {
        $services = SalonService::whereIn('id', (array)$data['service_ids'])
            ->where('company_id', $companyId)
            ->get();

        if ($services->isEmpty()) {
            return ['success' => false, 'message' => 'Please select at least one valid service.'];
        }

        $totalPrice = (float) $services->sum('price');
        $totalDuration = (int) $services->sum(fn ($srv) => (int) ($srv->service_time ?: ($srv->duration ?: 30)));
        if ($totalDuration <= 0) {
            $totalDuration = 30;
        }

        $dueDate = $data['due_date'];
        $dueTime = Carbon::parse($data['due_time'])->format('H:i:s');
        $requestedUserId = !empty($data['user_id']) ? (int) $data['user_id'] : null;

        // Validate hours + past time + overlap upfront using the same availability engine
        $availabilityCheck = $this->checkTimeAvailability(
            $companyId,
            $dueDate,
            $dueTime,
            $requestedUserId,
            $totalDuration
        );
        if (!$availabilityCheck['available']) {
            return [
                'success'     => false,
                'message'     => $availabilityCheck['message'],
                'conflicts'   => $availabilityCheck['conflicts'] ?? [],
                'suggestions' => $availabilityCheck['suggestions'] ?? [],
            ];
        }

        // 1. Assign Technician
        $userId = $requestedUserId;
        if (!$userId) {
            // Find first available technician
            $technicians = User::where('company_id', $companyId)
                ->where('is_active', 1)
                ->where('is_deleted', 0)
                ->get();

            foreach ($technicians as $tech) {
                $check = $this->availabilityService->checkAvailability(
                    $companyId,
                    $tech->id,
                    $dueDate,
                    $dueTime,
                    $totalDuration
                );
                if ($check['available']) {
                    $userId = $tech->id;
                    break;
                }
            }

            if (!$userId && $technicians->isNotEmpty()) {
                $userId = $technicians->first()->id;
            }
        }

        // Verify slot availability right before persisting
        $check = $this->availabilityService->checkAvailability(
            $companyId,
            $userId,
            $dueDate,
            $dueTime,
            $totalDuration
        );

        if (!$check['available']) {
            return [
                'success'     => false,
                'message'     => $availabilityCheck['message'] ?: 'The selected time slot is no longer available. Please pick another time.',
                'conflicts'   => $availabilityCheck['conflicts'] ?? [],
                'suggestions' => $availabilityCheck['suggestions'] ?? [],
            ];
        }

        // 2. Resolve / Create Customer
        $customer = $this->resolveOrCreateCustomer($companyId, $data);

        // 3. Create Booking Transactionally
        $booking = DB::transaction(function () use (
            $companyId,
            $customer,
            $userId,
            $dueDate,
            $dueTime,
            $totalDuration,
            $totalPrice,
            $services,
            $data
        ) {
            // Thread-safe unique numeric invoice generation (ignores non-numeric invoices)
            $nextInvoice = ServiceBooking::nextInvoiceNumber($companyId);

            $isHomeService  = !empty($data['is_home_service']) ? 1 : 0;
            $bookingAddress = $isHomeService ? ($data['booking_address'] ?? $customer->address) : null;

            $booking = ServiceBooking::create([
                'company_id'      => $companyId,
                'customer_id'     => $customer->id,
                'user_id'         => $userId,
                'invoice'         => $nextInvoice,
                'due_date'        => $dueDate,
                'due_time'        => $dueTime,
                'service_time'    => $totalDuration,
                'total_price'     => $totalPrice,
                'comment'           => $data['notes'] ?? 'Public Online Booking',
                'service_status'    => ServiceBooking::STATUS_BOOKED,
                'is_online_booking' => true,
                'is_home_service'   => $isHomeService,
                'booking_address' => $bookingAddress,
            ]);

            // Attach services to booking_details
            foreach ($services as $srv) {
                BookingDetail::create([
                    'booking_id' => $booking->id,
                    'service_id' => $srv->id,
                ]);
            }

            return $booking;
        });

        // 4. Check if Advance Payment is enabled & configured for public bookings
        $paymentSetting = \App\Models\PaymentSetting::where('company_id', $companyId)->first();

        $requiresAdvance = false;
        $advanceAmount = 0.00;

        if ($paymentSetting && $paymentSetting->is_enabled && $paymentSetting->isAnyGatewayEnabled()) {
            $advanceAmount = $paymentSetting->calculateAdvanceAmount((float)$booking->total_price);
            if ($advanceAmount > 0 || ($paymentSetting->is_pay_later_enabled && (float)$booking->total_price > 0)) {
                $requiresAdvance = true;
                $booking->update([
                    'advance_amount' => $advanceAmount,
                    'amount_pending' => (float)$booking->total_price,
                    'amount_paid'    => 0.00,
                    'payment_status' => 'unpaid',
                ]);
            }
        }

        if ($requiresAdvance) {
            $redirectUrl = url('/book/' . ($data['company_slug'] ?? '') . '/payment/' . $booking->invoice) . '?booking_id=' . $booking->id;
            $message = 'Booking registered! Please proceed to advance payment.';
        } else {
            // Trigger Instant Confirmation Automation
            $this->automationService->trigger('booking_confirmed', $booking);
            $redirectUrl = url('/book/' . ($data['company_slug'] ?? '') . '/confirmed/' . $booking->invoice) . '?booking_id=' . $booking->id;
            $message = 'Your appointment has been successfully booked!';
        }

        User::notifyCompany($companyId, new PublicBookingCreatedNotification($booking->loadMissing('customer')));
        $this->activityService->logOnlineBooked($booking);

        return [
            'success'          => true,
            'booking'          => $booking,
            'invoice'          => $booking->invoice,
            'requires_payment' => $requiresAdvance,
            'advance_amount'   => $advanceAmount,
            'redirect_url'     => $redirectUrl,
            'message'          => $message,
        ];
    }

    /**
     * Look up an existing tenant customer on the basis of phone number,
     * returning it without modifying or duplicating the customers table,
     * or create a new customer only when no matching phone exists.
     */
    protected function resolveOrCreateCustomer(int $companyId, array $data): Customer
    {
        $phone = trim((string) ($data['customer_phone'] ?? ''));
        $email = trim((string) ($data['customer_email'] ?? ''));
        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName  = trim((string) ($data['last_name'] ?? ''));
        $address   = trim((string) ($data['booking_address'] ?? ''));

        if ($phone !== '') {
            $existing = $this->findCustomerByPhone($companyId, $phone);
            if ($existing) {
                return $existing;
            }
        } elseif ($email !== '') {
            $existing = Customer::where('company_id', $companyId)
                ->where('is_deleted', 0)
                ->where('email', $email)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        return Customer::create([
            'company_id'           => $companyId,
            'first_name'           => $firstName ?: 'Client',
            'last_name'            => $lastName,
            'primary_phone'        => $phone,
            'email'                => $email ?: null,
            'address'              => $address ?: null,
            'is_active'            => 1,
            'is_deleted'           => 0,
            'show_booking_history' => 1,
        ]);
    }

    /**
     * Find an active tenant customer matching the supplied phone number,
     * handling formatting, country codes, and leading-zero variations.
     */
    protected function findCustomerByPhone(int $companyId, string $rawPhone): ?Customer
    {
        $exactMatch = Customer::where('company_id', $companyId)
            ->where('is_deleted', 0)
            ->where(function ($q) use ($rawPhone) {
                $q->where('primary_phone', $rawPhone)
                  ->orWhere('secondary_phone', $rawPhone);
            })
            ->first();

        if ($exactMatch) {
            return $exactMatch;
        }

        $inputDigits = $this->normalizePhoneDigits($rawPhone);
        if ($inputDigits === '') {
            return null;
        }

        $candidates = Customer::where('company_id', $companyId)
            ->where('is_deleted', 0)
            ->where(function ($q) {
                $q->whereNotNull('primary_phone')
                  ->orWhereNotNull('secondary_phone');
            })
            ->cursor();

        foreach ($candidates as $candidate) {
            $primaryDigits = $this->normalizePhoneDigits((string) $candidate->primary_phone);
            $fullPrimaryDigits = $this->normalizePhoneDigits(
                (string) ($candidate->country_code ?? '') . (string) $candidate->primary_phone
            );
            $secondaryDigits = $this->normalizePhoneDigits((string) $candidate->secondary_phone);

            if (
                $this->phonesMatch($inputDigits, $primaryDigits)
                || $this->phonesMatch($inputDigits, $fullPrimaryDigits)
                || $this->phonesMatch($inputDigits, $secondaryDigits)
            ) {
                return $candidate;
            }
        }

        return null;
    }

    protected function normalizePhoneDigits(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    protected function phonesMatch(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }

        if ($a === $b) {
            return true;
        }

        $aNoZero = ltrim($a, '0');
        $bNoZero = ltrim($b, '0');
        if ($aNoZero !== '' && $aNoZero === $bNoZero) {
            return true;
        }

        return strlen($a) >= 10 && strlen($b) >= 10 && substr($a, -10) === substr($b, -10);
    }
}
