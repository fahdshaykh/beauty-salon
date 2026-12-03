<?php

namespace App\Services\Bookings;

use App\ServiceBooking;
use Illuminate\Http\Request;
use Carbon\Carbon;

class BookingQueryService
{
    /**
     * Build the filtered bookings query (index-optimized).
     */
    public function buildQuery(int $companyId, Request $request, ?int $scopedUserId = null)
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
                $query->where('is_online_booking', 1);
            } elseif ($status === '1') {
                $query->where('service_status', 1)
                      ->where('is_online_booking', 0);
            } else {
                $query->where('service_status', $status);
            }
        }

        // Apply optional booking_source filter ('online' | 'manual')
        if ($request->filled('booking_source')) {
            $source = $request->input('booking_source');
            if ($source === 'online') {
                $query->where('is_online_booking', 1);
            } elseif ($source === 'manual') {
                $query->where('is_online_booking', 0);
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

        return $query->orderBy('created_at', 'desc');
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
            SUM(CASE WHEN is_online_booking = 1 THEN 1 ELSE 0 END) as online_total,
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

                    $startDateTime = null;
                    if (!empty($value->due_date) && !empty($value->due_time)) {
                        $startDateTime = Carbon::parse($value->due_date . ' ' . $value->due_time);
                    } elseif (!empty($value->due_date)) {
                        $startDateTime = Carbon::parse($value->due_date);
                    }

                    $baseStart = $startDateTime ?? ($value->updated_at ? Carbon::parse($value->updated_at) : now());
                    $expectedEnd = (clone $baseStart)->addMinutes($serviceTime);

                    if ($value->updated_at) {
                        $updatedAt = Carbon::parse($value->updated_at);
                        if ($updatedAt->gt($baseStart)) {
                            $altEnd = (clone $updatedAt)->addMinutes($serviceTime);
                            if ($altEnd->gt($expectedEnd)) {
                                $expectedEnd = $altEnd;
                            }
                        }
                    }

                    if (now()->gt($expectedEnd)) {
                        $isOverdue = true;
                        $overdueMinutes = (int) abs(now()->diffInMinutes($expectedEnd));
                        if ($overdueMinutes >= 1440) {
                            $days = floor($overdueMinutes / 1440);
                            $overdueText = $days . 'd+';
                        } elseif ($overdueMinutes >= 60) {
                            $hours = floor($overdueMinutes / 60);
                            $mins = $overdueMinutes % 60;
                            $overdueText = $hours . 'h ' . ($mins > 0 ? $mins . 'm' : '');
                        } else {
                            $overdueText = ($overdueMinutes > 0 ? $overdueMinutes : 1) . 'm';
                        }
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
                'id'               => $value->id,
                'status'           => $value->status,
                'invoice'          => $value->invoice,
                'customer_name'    => optional($value->customer)->first_name . ' ' . optional($value->customer)->last_name,
                'primary_phone'    => optional($value->customer)->primary_phone,
                'customer_address' => optional($value->customer)->address,
                'customer_zip'     => optional($value->customer)->zip,
                'user_name'        => optional($value->user)->name,
                'price_type'       => $value->price_type,
                'total_price'      => $value->total_price,
                'vat'              => $value->vat ?? 0,
                'total_with_vat'   => $totalWithVat,
                'amount_paid'      => $amountPaid,
                'amount_pending'   => $amountPending,
                'payment_status'   => $paymentStatus,
                'payment_method'   => $value->payment_instrument,
                'payments_count'   => (int) ($value->payments_count ?? ($value->relationLoaded('payments') ? $value->payments->count() : 0)),
                'due_date'         => $value->due_date,
                'due_time'         => $value->due_time,
                'service_time'     => $value->service_time,
                'service_status'   => $value->service_status,
                'is_online_booking'=> (bool) ($value->is_online_booking ?? false),
                'is_home_service'  => (int) ($value->is_home_service ?? 0),
                'booking_address'  => $value->booking_address,
                'services'         => $servicesWithColor,
                'payment_days'     => $value->payment_days,
                'is_overdue'       => $isOverdue,
                'overdue_text'     => $overdueText,
                'overdue_minutes'  => $overdueMinutes,
                'updated_at'       => $value->updated_at,
            ];
        }

        return $dataArray;
    }
}

