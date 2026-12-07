<?php

namespace App\Services\Bookings;

use App\ServiceBooking;
use Illuminate\Http\Request;
use Carbon\Carbon;

class BookingQueryService
{
    public const SORT_FIELDS = [
        'created_at'     => 'Created Date',
        'invoice'        => 'Invoice',
        'assigned_user'  => 'Assign To',
        'customer_name'  => 'Customer',
        'customer_phone' => 'Phone',
        'total_price'    => 'Price',
        'due_date'       => 'Book Date',
        'due_time'       => 'Book Time',
        'service_status' => 'Status',
        'progress'       => 'Progress',
    ];

    /**
     * Build the filtered bookings query (index-optimized).
     */
    public function buildQuery(
        int $companyId,
        Request $request,
        ?int $scopedUserId = null,
        string $sortBy = 'created_at',
        string $sortDir = 'desc'
    )
    {
        $query = ServiceBooking::with([
                'customer:id,first_name,last_name,primary_phone,secondary_phone,address,zip',
                'user:id,name',
                'services',
            ])
            ->withCount('payments')
            ->where('company_id', $companyId);

        if ($scopedUserId !== null) {
            $query->where('user_id', $scopedUserId);
        }

        // Apply service filter using indexed EXISTS subquery
        if ($request->filled('service_id')) {
            $serviceId = $request->input('service_id');
            $query->whereExists(function ($sub) use ($serviceId) {
                $sub->selectRaw('1')
                    ->from('booking_details')
                    ->whereColumn('booking_details.booking_id', 'service_bookings.id')
                    ->where('booking_details.service_id', $serviceId);
            });
        }

        // Apply staff user filter
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->input('user_id'));
        }

        // Apply index-friendly date range filter (avoids DATE() function on indexed column)
        if ($request->filled('start_date')) {
            $query->where('due_date', '>=', Carbon::parse($request->input('start_date'))->format('Y-m-d'));
        }
        if ($request->filled('end_date')) {
            $query->where('due_date', '<=', Carbon::parse($request->input('end_date'))->format('Y-m-d'));
        }

        // Apply customer name or phone search filter
        $customerSearch = $request->input('customer_search') ?? $request->input('customer_name');
        if (!empty($customerSearch)) {
            $term = trim($customerSearch);
            $query->whereHas('customer', function ($q) use ($term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('first_name', 'LIKE', '%' . $term . '%')
                        ->orWhere('last_name', 'LIKE', '%' . $term . '%')
                        ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", ['%' . $term . '%'])
                        ->orWhere('primary_phone', 'LIKE', '%' . $term . '%')
                        ->orWhere('secondary_phone', 'LIKE', '%' . $term . '%');
                });
            });
        } elseif ($request->filled('primary_phone')) {
            $phone = trim($request->input('primary_phone'));
            $query->whereHas('customer', function ($q) use ($phone) {
                $q->where('primary_phone', 'LIKE', '%' . $phone . '%')
                  ->orWhere('secondary_phone', 'LIKE', '%' . $phone . '%');
            });
        }

        // Apply status / online-booking filter
        if ($request->filled('status')) {
            $status = (string) $request->input('status');
            if ($status === 'online' || $status === '5') {
                $query->where('service_status', 1)
                      ->where('is_online_booking', 1);
            } elseif ($status === '1') {
                $query->where('service_status', 1)
                      ->where('is_online_booking', 0);
            } else {
                $query->where('service_status', $status);
            }
        }

        // Apply optional booking_source filter ('online' | 'manual')
        $source = $request->input('booking_source');
        if ($source !== null && $source !== '' && !in_array((string) $source, ['no', 'all'], true)) {
            if ($source === 'online') {
                $query->where('is_online_booking', 1);
            } elseif ($source === 'manual') {
                $query->where('is_online_booking', 0);
            }
        }

        // Apply optional is_home_service filter ('1' = Home Service, '0' = At Shop / Office)
        $isHomeService = $request->input('is_home_service');
        if ($isHomeService !== null && $isHomeService !== '' && !in_array((string) $isHomeService, ['no', 'all'], true)) {
            if (in_array((string) $isHomeService, ['1', 'true', 'home'], true)) {
                $query->where('is_home_service', 1);
            } elseif (in_array((string) $isHomeService, ['0', 'false', 'shop'], true)) {
                $query->where('is_home_service', 0);
            }
        }

        // Apply optional delayed_only filter ('1' = Delayed In-Progress Only, '0' = On-Time In-Progress Only)
        $delayedOnly = $request->input('delayed_only');
        if ($delayedOnly !== null && $delayedOnly !== '' && !in_array((string) $delayedOnly, ['no', 'all'], true)) {
            $nowStr = now()->format('Y-m-d H:i:s');
            $query->where('service_status', ServiceBooking::STATUS_IN_PROGRESS);
            if ((string) $delayedOnly === '1') {
                $query->whereRaw(
                    "DATE_ADD(COALESCE(in_progress_at, updated_at), INTERVAL COALESCE(NULLIF(service_time, 0), 30) MINUTE) < ?",
                    [$nowStr]
                );
            } elseif ((string) $delayedOnly === '0') {
                $query->whereRaw(
                    "DATE_ADD(COALESCE(in_progress_at, updated_at), INTERVAL COALESCE(NULLIF(service_time, 0), 30) MINUTE) >= ?",
                    [$nowStr]
                );
            }
        }

        // Apply invoice filter
        if ($request->filled('invoice')) {
            $invoice = trim($request->input('invoice'));
            $query->where(function ($q) use ($invoice) {
                $q->where('invoice', 'LIKE', '%' . $invoice . '%');
                if (is_numeric($invoice)) {
                    $q->orWhere('id', (int)$invoice);
                }
            });
        }

        // Apply customer_id filter
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }

        // Apply payment_status filter ('paid' | 'unpaid' | 'partial')
        $paymentStatus = $request->input('payment_status');
        if ($paymentStatus !== null && $paymentStatus !== '' && !in_array((string) $paymentStatus, ['no', 'all'], true)) {
            $statusKey = strtolower(trim((string) $paymentStatus));
            if ($statusKey === 'paid') {
                $query->where('payment_status', 'paid');
            } elseif ($statusKey === 'unpaid') {
                $query->where(function ($q) {
                    $q->where('payment_status', 'unpaid')
                      ->orWhereNull('payment_status')
                      ->orWhere('payment_status', '');
                });
            } elseif (in_array($statusKey, ['partial', 'partially_paid'], true)) {
                $query->whereIn('payment_status', ['partial', 'partially_paid']);
            }
        }

        $direction = strtolower($sortDir) === 'asc' ? 'asc' : 'desc';

        switch ($sortBy) {
            case 'invoice':
                $query->orderByRaw("CAST(NULLIF(invoice, '') AS UNSIGNED) {$direction}")
                      ->orderBy('invoice', $direction);
                break;
            case 'assigned_user':
                $query->orderByRaw("(SELECT users.name FROM users WHERE users.id = service_bookings.user_id LIMIT 1) {$direction}");
                break;
            case 'customer_name':
                $query->orderByRaw("(SELECT CONCAT(COALESCE(customers.first_name, ''), ' ', COALESCE(customers.last_name, '')) FROM customers WHERE customers.id = service_bookings.customer_id LIMIT 1) {$direction}");
                break;
            case 'customer_phone':
                $query->orderByRaw("(SELECT customers.primary_phone FROM customers WHERE customers.id = service_bookings.customer_id LIMIT 1) {$direction}");
                break;
            case 'total_price':
                $query->orderBy('total_price', $direction);
                break;
            case 'due_date':
                $query->orderBy('due_date', $direction)
                      ->orderBy('due_time', $direction);
                break;
            case 'due_time':
                $query->orderBy('due_time', $direction);
                break;
            case 'service_status':
                $query->orderBy('service_status', $direction)
                      ->orderBy('is_online_booking', $direction);
                break;
            case 'progress':
                $query->orderByRaw("COALESCE(in_progress_at, completed_at, updated_at) {$direction}");
                break;
            case 'created_at':
            default:
                $query->orderBy('created_at', $direction);
                break;
        }

        return $query->orderBy('id', $direction);
    }

    /**
     * Compute single-query status & online-booking counts for quick-filter pills.
     */
    public function getStatusCounts(int $companyId, ?int $scopedUserId = null): array
    {
        $query = ServiceBooking::where('company_id', $companyId);
        if ($scopedUserId !== null) {
            $query->where('user_id', $scopedUserId);
        }

        $row = $query->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN service_status = 1 AND is_online_booking = 1 THEN 1 ELSE 0 END) as online_total,
            SUM(CASE WHEN service_status = 1 AND is_online_booking = 0 THEN 1 ELSE 0 END) as booked_total,
            SUM(CASE WHEN service_status = 2 THEN 1 ELSE 0 END) as in_progress_total,
            SUM(CASE WHEN service_status = 3 THEN 1 ELSE 0 END) as completed_total,
            SUM(CASE WHEN service_status = 4 THEN 1 ELSE 0 END) as cancelled_total
        ")->first();

        return [
            'all'         => (int) ($row->total ?? 0),
            'online'      => (int) ($row->online_total ?? 0),
            '1'           => (int) ($row->booked_total ?? 0),
            '2'           => (int) ($row->in_progress_total ?? 0),
            '3'           => (int) ($row->completed_total ?? 0),
            '4'           => (int) ($row->cancelled_total ?? 0),
        ];
    }

    /**
     * Format bookings into presentation data structure with overdue detection.
     * Preserves exact HTML keys and overdue warning flags.
     */
    public function formatBookingsForIndex($bookings): array
    {
        $dataArray = [];

        foreach ($bookings as $key => $value) {
            // 1. Fetch services with color via relationship or relational booking_details
            $servicesWithColor = $value->services->map(function ($service) {
                return [
                    'name'  => $service->name,
                    'color' => $service->service_color ?? '#6c757d',
                ];
            })->toArray();

            // Fallback to bookingdetail.service if hasManyThrough returned empty
            if (empty($servicesWithColor) && $value->relationLoaded('bookingdetail')) {
                $servicesWithColor = $value->bookingdetail->map(function ($detail) {
                    if ($detail->service) {
                        return [
                            'name'  => $detail->service->name,
                            'color' => $detail->service->service_color ?? '#6c757d',
                        ];
                    }
                    return null;
                })->filter()->values()->toArray();
            }

            $isOverdue = false;
            $overdueText = '';
            $overdueMinutes = 0;
            $startedAtDisplay = null;
            $startedAtFull = null;
            $expectedEndDisplay = null;
            $remainingText = '';
            $finishedAtDisplay = null;
            $finishedAtFull = null;
            $actualDurationMinutes = null;
            $actualDurationText = null;

            // Always expose recorded start time when present (e.g. In-Progress or Completed)
            if (!empty($value->in_progress_at)) {
                try {
                    $recordedStart = Carbon::parse($value->in_progress_at);
                    $startedAtDisplay = $recordedStart->format('h:i A');
                    $startedAtFull = $recordedStart->format('M d, Y h:i A');
                } catch (\Exception $e) {
                    $recordedStart = null;
                }
            } else {
                $recordedStart = null;
            }

            if ((int)$value->service_status === 3) {
                try {
                    $finishedAt = !empty($value->completed_at)
                        ? Carbon::parse($value->completed_at)
                        : ($value->updated_at ? Carbon::parse($value->updated_at) : null);

                    if ($finishedAt) {
                        $finishedAtDisplay = $finishedAt->format('h:i A');
                        $finishedAtFull = $finishedAt->format('M d, Y h:i A');

                        if ($value->actual_duration_minutes !== null) {
                            $actualDurationMinutes = (int) $value->actual_duration_minutes;
                            $actualDurationText = $actualDurationMinutes === 0
                                ? '<1m'
                                : $this->formatDurationText($actualDurationMinutes);
                        } elseif ($recordedStart) {
                            $actualDurationMinutes = max(0, (int) $recordedStart->diffInMinutes($finishedAt));
                            $actualDurationText = $actualDurationMinutes === 0
                                ? '<1m'
                                : $this->formatDurationText($actualDurationMinutes);
                        }
                    }
                } catch (\Exception $e) {
                    // Ignore parse errors
                }
            }

            if ((int)$value->service_status === 2) {
                try {
                    // Use booking's total service_time or sum service_times from linked services
                    $serviceTime = (int)$value->service_time;
                    if ($serviceTime <= 0) {
                        $sumTime = $value->services->sum('service_time');
                        if ($sumTime <= 0 && $value->relationLoaded('bookingdetail')) {
                            $sumTime = $value->bookingdetail->sum(fn($d) => (int)($d->service?->service_time ?? 0));
                        }
                        $serviceTime = $sumTime > 0 ? $sumTime : 30;
                    }

                    // Track actual start from in_progress_at column (fallback to updated_at for legacy rows)
                    $startedAt = $recordedStart ?? ($value->updated_at ? Carbon::parse($value->updated_at) : now());
                    $startedAtDisplay = $startedAt->format('h:i A');
                    $startedAtFull = $startedAt->format('M d, Y h:i A');

                    $expectedEnd = (clone $startedAt)->addMinutes($serviceTime);
                    $expectedEndDisplay = $expectedEnd->format('h:i A');

                    $now = now();
                    if ($now->gt($expectedEnd)) {
                        $isOverdue = true;
                        $overdueMinutes = max(1, (int) $expectedEnd->diffInMinutes($now));
                        $overdueText = $this->formatDurationText($overdueMinutes);
                    } else {
                        $remainingMinutes = max(0, (int) $now->diffInMinutes($expectedEnd));
                        $remainingText = $remainingMinutes > 0 ? $this->formatDurationText($remainingMinutes) : '<1m';
                    }
                } catch (\Exception $e) {
                    // Ignore parse errors
                }
            }

            $totalWithVat = (float)($value->total_price ?? 0) + (float)($value->vat ?? 0);
            $amountPaid = (float)($value->amount_paid ?? 0);
            $amountPending = (float)($value->amount_pending ?? max(0, $totalWithVat - $amountPaid));
            $paymentStatus = $value->payment_status ?? ($amountPending <= 0 ? 'paid' : ($amountPaid > 0 ? 'partial' : 'unpaid'));

            $dataArray[$key] = [
                'id'                   => $value->id,
                'status'               => $value->status,
                'invoice'              => $value->invoice,
                'customer_name'        => optional($value->customer)->first_name . ' ' . optional($value->customer)->last_name,
                'primary_phone'        => optional($value->customer)->primary_phone,
                'customer_address'     => optional($value->customer)->address,
                'customer_zip'         => optional($value->customer)->zip,
                'user_id'              => $value->user_id,
                'user_name'            => optional($value->user)->name,
                'price_type'           => $value->price_type,
                'total_price'          => $value->total_price,
                'vat'                  => $value->vat ?? 0,
                'total_with_vat'       => $totalWithVat,
                'amount_paid'          => $amountPaid,
                'amount_pending'       => $amountPending,
                'payment_status'       => $paymentStatus,
                'payment_method'       => $value->payment_instrument,
                'payments_count'       => (int) ($value->payments_count ?? ($value->relationLoaded('payments') ? $value->payments->count() : 0)),
                'due_date'             => $value->due_date,
                'due_time'             => $value->due_time,
                'service_time'         => $value->service_time,
                'service_status'       => $value->service_status,
                'in_progress_at'          => $value->in_progress_at,
                'started_at_display'      => $startedAtDisplay,
                'started_at_full'         => $startedAtFull,
                'expected_end_display'    => $expectedEndDisplay,
                'remaining_text'          => $remainingText,
                'completed_at'            => $value->completed_at,
                'finished_at_display'     => $finishedAtDisplay,
                'finished_at_full'        => $finishedAtFull,
                'actual_duration_minutes' => $actualDurationMinutes,
                'actual_duration_text'    => $actualDurationText,
                'is_online_booking'    => (bool) ($value->is_online_booking ?? false),
                'is_home_service'      => (int) ($value->is_home_service ?? 0),
                'booking_address'      => $value->booking_address,
                'services'             => $servicesWithColor,
                'payment_days'         => $value->payment_days,
                'is_overdue'           => $isOverdue,
                'overdue_text'         => $overdueText,
                'overdue_minutes'      => $overdueMinutes,
                'updated_at'           => $value->updated_at,
            ];
        }

        return $dataArray;
    }

    protected function formatDurationText(int $minutes): string
    {
        if ($minutes >= 1440) {
            $days = (int) floor($minutes / 1440);
            $hours = (int) floor(($minutes % 1440) / 60);
            return $hours > 0 ? "{$days}d {$hours}h" : "{$days}d";
        }

        if ($minutes >= 60) {
            $hours = (int) floor($minutes / 60);
            $mins = $minutes % 60;
            return $mins > 0 ? "{$hours}h {$mins}m" : "{$hours}h";
        }

        return ($minutes > 0 ? $minutes : 1) . 'm';
    }
}

