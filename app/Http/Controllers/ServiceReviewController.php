<?php

namespace App\Http\Controllers;

use App\Models\ServiceReview;
use App\Models\ServiceReviewItem;
use App\ServiceBooking;
use App\Services;
use App\Services\Bookings\BookingNotificationService;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ServiceReviewController extends Controller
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
     * Admin dashboard of customer reviews grouped by reviews, services, and staff performers.
     */
    public function index(Request $request)
    {
        $companyId = (int) auth()->user()->company_id;

        $query = ServiceReview::with([
            'customer:id,first_name,last_name,email,primary_phone',
            'performer:id,name,image,position',
            'booking:id,invoice,due_date,due_time,service_status',
            'items.service:id,name',
        ])->where('company_id', $companyId);

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        if ($request->filled('service_id')) {
            $serviceId = (int) $request->input('service_id');
            $query->whereHas('items', function ($q) use ($serviceId, $companyId) {
                $q->where('company_id', $companyId)->where('service_id', $serviceId);
            });
        }

        if ($request->filled('rating')) {
            $query->where('overall_rating', (int) $request->input('rating'));
        }

        if ($request->filled('start_date')) {
            $query->whereDate('submitted_at', '>=', $request->input('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->whereDate('submitted_at', '<=', $request->input('end_date'));
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('comment', 'LIKE', '%' . $term . '%')
                    ->orWhereHas('booking', fn ($bq) => $bq->where('invoice', 'LIKE', '%' . $term . '%'))
                    ->orWhereHas('customer', function ($cq) use ($term) {
                        $cq->where('first_name', 'LIKE', '%' . $term . '%')
                            ->orWhere('last_name', 'LIKE', '%' . $term . '%')
                            ->orWhere('email', 'LIKE', '%' . $term . '%');
                    })
                    ->orWhereHas('performer', fn ($uq) => $uq->where('name', 'LIKE', '%' . $term . '%'));
            });
        }

        $reviews = $query->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->appends($request->query());

        // Company-wide KPI stats
        $kpiRow = ServiceReview::where('company_id', $companyId)
            ->selectRaw('COUNT(*) as total_reviews')
            ->selectRaw('AVG(overall_rating) as avg_overall')
            ->selectRaw('AVG(staff_rating) as avg_staff')
            ->selectRaw('SUM(CASE WHEN would_recommend = 1 THEN 1 ELSE 0 END) as recommend_yes')
            ->selectRaw('SUM(CASE WHEN would_recommend IS NOT NULL THEN 1 ELSE 0 END) as recommend_total')
            ->first();

        $recommendRate = ($kpiRow && (int) $kpiRow->recommend_total > 0)
            ? round(((int) $kpiRow->recommend_yes / (int) $kpiRow->recommend_total) * 100, 1)
            : null;

        // Per-service review breakdown
        $serviceBreakdown = DB::table('service_review_items')
            ->join('services', 'services.id', '=', 'service_review_items.service_id')
            ->where('service_review_items.company_id', $companyId)
            ->groupBy('service_review_items.service_id', 'services.name')
            ->selectRaw('service_review_items.service_id, services.name as service_name, COUNT(*) as review_count, AVG(service_review_items.rating) as avg_rating, SUM(CASE WHEN service_review_items.rating = 5 THEN 1 ELSE 0 END) as five_star_count')
            ->orderByDesc('avg_rating')
            ->orderByDesc('review_count')
            ->get();

        // Per-staff performer breakdown
        $staffBreakdown = DB::table('service_reviews')
            ->join('users', 'users.id', '=', 'service_reviews.user_id')
            ->where('service_reviews.company_id', $companyId)
            ->groupBy('service_reviews.user_id', 'users.name', 'users.image', 'users.position')
            ->selectRaw('service_reviews.user_id, users.name as staff_name, users.image as staff_image, users.position as staff_position, COUNT(*) as review_count, AVG(COALESCE(service_reviews.staff_rating, service_reviews.overall_rating)) as avg_staff_rating, AVG(service_reviews.overall_rating) as avg_overall_rating, SUM(CASE WHEN service_reviews.would_recommend = 1 THEN 1 ELSE 0 END) as recommend_yes, SUM(CASE WHEN service_reviews.would_recommend IS NOT NULL THEN 1 ELSE 0 END) as recommend_total')
            ->orderByDesc('avg_staff_rating')
            ->orderByDesc('review_count')
            ->get();

        $services = Services::where('company_id', $companyId)
            ->orderBy('name')
            ->get(['id', 'name']);

        $staffMembers = User::where('company_id', $companyId)
            ->where('is_deleted', 0)
            ->orderBy('name')
            ->get(['id', 'name']);

        $topService = $serviceBreakdown->first();
        $topStaff   = $staffBreakdown->first();

        return view('service_reviews.index', compact(
            'reviews',
            'kpiRow',
            'recommendRate',
            'serviceBreakdown',
            'staffBreakdown',
            'services',
            'staffMembers',
            'topService',
            'topStaff'
        ));
    }

    /**
     * Toggle published visibility flag on a review.
     */
    public function toggleVisibility(int $id)
    {
        $companyId = (int) auth()->user()->company_id;
        $review    = ServiceReview::where('company_id', $companyId)->findOrFail($id);

        $review->is_published = !$review->is_published;
        $review->save();

        return response()->json([
            'success'      => true,
            'is_published' => (bool) $review->is_published,
            'message'      => $review->is_published ? 'Review marked visible.' : 'Review hidden.',
        ]);
    }

    /**
     * Delete a review belonging to the current tenant.
     */
    public function destroy(int $id)
    {
        $companyId = (int) auth()->user()->company_id;
        $review    = ServiceReview::where('company_id', $companyId)->findOrFail($id);
        $review->delete();

        return back()->with('success', 'Customer review deleted successfully.');
    }

    /**
     * Manually queue/resend review invitation email for a completed booking.
     */
    public function resendEmail(int $bookingId, BookingNotificationService $notificationService)
    {
        $companyId = (int) auth()->user()->company_id;
        $booking   = ServiceBooking::where('company_id', $companyId)->findOrFail($bookingId);

        if ((int) $booking->service_status !== ServiceBooking::STATUS_COMPLETED) {
            return response()->json(['error' => 'Only completed bookings can receive a review link email.'], 422);
        }

        if (ServiceReview::where('booking_id', $booking->id)->exists()) {
            return response()->json(['error' => 'Customer has already submitted a review for this booking.'], 422);
        }

        $notificationService->queueReviewRequestEmail((int) $booking->id, $companyId, true);

        return response()->json(['success' => 'Review invitation email has been queued.']);
    }
}
