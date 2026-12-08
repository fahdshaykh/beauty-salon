<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\ServiceBooking;

use Illuminate\Http\Request;
use App\ServiceBooking;
use App\Services\Bookings\ServiceBookingActivityService;

class BookingController extends Controller
{
    public function changeStatus(Request $request, ServiceBookingActivityService $activityService)
    {
        $booking = ServiceBooking::where('id', $request->id)
            ->where('company_id', auth()->user()->company_id)
            ->firstOrFail();
        $oldStatus = $booking->status;
        $booking->status = $request->status;
        $booking->save();

        $actor = auth()->user();
        $inv = $booking->invoice ?: $booking->id;
        $activityService->record(
            (int) $booking->company_id,
            \App\Models\ServiceBookingActivity::ACTION_STATUS_CHANGED,
            ($actor?->name ?? 'Admin') . " updated booking #{$inv} status",
            "Status changed: {$oldStatus} → {$request->status}",
            (int) $booking->id,
            (string) $inv,
            $actor?->id,
            $actor?->name,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$actor?->id, $booking->user_id]))),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Booking status updated successfully.'
        ]);
    }
}