<?php

namespace App\Http\Controllers;

use App\Models\ServiceBookingActivity;
use App\User;
use Illuminate\Http\Request;

class BookingActivityController extends Controller
{
    public function index(Request $request)
    {
        if (!auth()->user() || !auth()->user()->hasRole('admin')) {
            abort(403);
        }

        $companyId = (int) auth()->user()->company_id;
        $limit = max(5, min(200, (int) $request->input('limit', 15)));

        $query = ServiceBookingActivity::with(['user:id,name,image', 'booking:id,invoice'])
            ->where('company_id', $companyId);

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        if ($request->filled('action') && array_key_exists($request->input('action'), ServiceBookingActivity::ACTION_LABELS)) {
            $query->where('action', $request->input('action'));
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('invoice', 'LIKE', '%' . $term . '%')
                  ->orWhere('actor_name', 'LIKE', '%' . $term . '%')
                  ->orWhere('title', 'LIKE', '%' . $term . '%')
                  ->orWhere('description', 'LIKE', '%' . $term . '%');
            });
        }

        $totalMatching = (clone $query)->count();
        $activities = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $hasMore = $totalMatching > $activities->count();
        $nextLimit = $limit + 15;

        // Preload participant avatars/initials in a single query for .image-layers
        $participantIds = $activities->flatMap(function ($act) {
            $metaIds = is_array($act->metadata['participant_user_ids'] ?? null)
                ? $act->metadata['participant_user_ids']
                : [];
            return array_merge([$act->user_id], $metaIds);
        })->filter()->unique()->values()->all();

        $participantsById = !empty($participantIds)
            ? User::where('company_id', $companyId)
                ->whereIn('id', $participantIds)
                ->get(['id', 'name', 'image'])
                ->keyBy('id')
            : collect();

        $users = User::where('company_id', $companyId)
            ->where('is_deleted', 0)
            ->orderBy('name')
            ->get(['id', 'name']);

        $actionLabels = ServiceBookingActivity::ACTION_LABELS;

        return view('service_bookings.activity', compact(
            'activities',
            'totalMatching',
            'limit',
            'hasMore',
            'nextLimit',
            'participantsById',
            'users',
            'actionLabels'
        ));
    }
}
