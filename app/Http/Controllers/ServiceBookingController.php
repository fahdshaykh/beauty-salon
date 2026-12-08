<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\ServiceBooking;
use App\Services;
use App\Customer;
use App\Category;
use App\BookingDetail;
use App\Inventory;
use App\InventoryBook;
use App\InventoryRemain;
use App\User;
use App\Models\PaymentMethod;
use App\Models\ServiceBookingActivity;
use App\Helpers\LimitHelper;
use App\Services\Bookings\BookingQueryService;
use App\Services\Bookings\BookingActionService;
use App\Services\Bookings\BookingAvailabilityService;
use App\Services\Bookings\BookingNotificationService;
use App\Services\Bookings\ServiceBookingActivityService;

class ServiceBookingController extends Controller
{
    public function __construct(
        protected BookingQueryService $queryService,
        protected BookingActionService $actionService,
        protected BookingAvailabilityService $availabilityService,
        protected BookingNotificationService $notificationService,
        protected ServiceBookingActivityService $activityService
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', ServiceBooking::class);

        $settingsToSave = [];

        if ($request->filled('rows')) {
            $rows = max(5, min(500, (int)$request->rows));
            $settingsToSave['service_bookings_rows_per_page'] = $rows;
        }

        $allowedSortFields = array_keys(BookingQueryService::SORT_FIELDS);
        if ($request->filled('sort_by') && in_array($request->sort_by, $allowedSortFields, true)) {
            $settingsToSave['service_bookings_sort_by'] = $request->sort_by;
        }
        if ($request->filled('sort_dir') && in_array(strtolower((string)$request->sort_dir), ['asc', 'desc'], true)) {
            $settingsToSave['service_bookings_sort_dir'] = strtolower((string)$request->sort_dir);
        }

        if (!empty($settingsToSave)) {
            Auth::user()->setSettings($settingsToSave);
        }

        $rows = Auth::user()->getSetting('service_bookings_rows_per_page', auth()->user()->default_rows ?? 15);
        $sortBy = Auth::user()->getSetting('service_bookings_sort_by', 'created_at');
        $sortDir = Auth::user()->getSetting('service_bookings_sort_dir', 'desc');

        if (!in_array($sortBy, $allowedSortFields, true)) {
            $sortBy = 'created_at';
        }
        if (!in_array($sortDir, ['asc', 'desc'], true)) {
            $sortDir = 'desc';
        }

        $sortFields = BookingQueryService::SORT_FIELDS;

        $companyId = auth()->user()->company_id;
        $scopedUserId = auth()->user()->hasRole('admin') ? null : auth()->user()->id;

        $bookings = $this->queryService
            ->buildQuery($companyId, $request, $scopedUserId, $sortBy, $sortDir)
            ->paginate($rows)
            ->withQueryString();
        $data_array = $this->queryService->formatBookingsForIndex($bookings);
        $statusCounts = $this->queryService->getStatusCounts($companyId, $scopedUserId);

        $services = Services::where('company_id', $companyId)->where('is_active', 1)->get(['id', 'name']);
        $users    = User::where('company_id', $companyId)->where('is_active', 1)->get(['id', 'name']);
        $payment_methods = PaymentMethod::where('is_active', 1)->get();

        return view('service_bookings.index', compact('data_array', 'bookings', 'rows', 'sortBy', 'sortDir', 'sortFields', 'services', 'users', 'payment_methods', 'statusCounts'));
    }

    public function create($date = null)
    {
        $this->authorize('create', ServiceBooking::class);

        $companyId = auth()->user()->company_id;

        $inventories = Inventory::where('company_id', $companyId)
            ->whereHas('purchases')
            ->get();

        $booking_detail = '';

        $services = Category::whereHas('services_booking')
            ->where('company_id', $companyId)
            ->where('is_active', 1)
            ->get();

        $customers = Customer::where('is_active', 1)
            ->where('company_id', $companyId)
            ->where('is_deleted', 0)
            ->orderBy('created_at', 'desc')
            ->get();

        $users = User::activeInCompany()
            ->when(!auth()->user()->hasRole('admin'), fn($q) => $q->where('id', auth()->user()->id))
            ->get();

        $tax_info = DB::table('company_settings')
            ->select('tax_status', 'vat', 'amount')
            ->where('company_id', $companyId)
            ->get();

        $countries = DB::table('countries')->get();

        $referreds = DB::table('referred_customers')
            ->where('is_active', true)
            ->where(function ($q) use ($companyId) {
                $q->where('company_id', $companyId)->orWhereNull('company_id');
            })
            ->get();

        $payment_methods = PaymentMethod::where('is_active', 1)->get();

        return view('service_bookings.create', compact(
            'date',
            'countries',
            'referreds',
            'customers',
            'services',
            'booking_detail',
            'tax_info',
            'inventories',
            'users',
            'payment_methods'
        ));
    }

    public function store(Request $request)
    {
        $this->authorize('create', ServiceBooking::class);

        if (!LimitHelper::canCreate('bookings')) {
            return back()->with('warning', 'You have reached your monthly bookings creation limit.');
        }

        $this->validate($request, [
            'due_date'        => 'required',
            'due_time'        => 'required',
            'service_time'    => 'required|numeric',
            'customer_id'     => 'required|numeric',
            'service_id'      => 'required',
            'user_id'         => 'required|numeric',
            'total_price'     => 'required_if:survey,Yes',
            'inventory_id'    => 'nullable|array',
            'inventory_id.*'  => 'nullable|exists:inventories,id',
            'is_home_service' => 'nullable|integer|in:0,1',
            'booking_address' => 'nullable|string|max:500|required_if:is_home_service,1',
            'advance_amount'  => 'nullable|numeric|min:0',
            'is_discount'     => 'nullable',
            'discount_amount' => 'nullable|numeric|min:0',
            'payment_file'    => 'nullable|file|mimes:jpeg,png,jpg,gif,svg,pdf,doc,docx|max:2048',
        ], [
            'payment_file.max'   => 'Payment document must not exceed 2MB in size.',
            'payment_file.mimes' => 'Payment document must be a valid file (jpg, png, pdf, doc, docx).',
        ]);

        $companyId = auth()->user()->company_id;
        $data = $request->all();

        if ($request->hasFile('payment_file')) {
            $file = $request->file('payment_file');
            $filename = 'proof_' . time() . '_' . Str::random(8) . '.' . $file->getClientOriginalExtension();
            $file->move(public_path('payment_proofs'), $filename);
            $data['payment_file_name'] = $filename;
        }

        $result = $this->actionService->createBooking($companyId, $data, auth()->user());

        if (!$result['success']) {
            return redirect()->back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    public function check_if_financial_year($financial_year)
    {
        return $this->actionService->checkIfFinancialYear($financial_year);
    }

    public function checkAvailability(Request $request)
    {
        $userId      = (int)$request->user_id;
        $dueDate     = $request->due_date;
        $dueTime     = $request->due_time;
        $serviceTime = (int)($request->service_time ?? 30);

        $check = $this->availabilityService->checkAvailability(
            auth()->user()->company_id,
            $userId,
            $dueDate,
            $dueTime,
            $serviceTime
        );

        if (!$check['available']) {
            return response()->json([
                'error'        => 'You already have a booking in this time range.',
                'booked_slots' => $check['conflicts']
            ]);
        }

        return response()->json(['success' => true]);
    }

    public function edit(ServiceBooking $serviceBooking, $id)
    {
        $booking = ServiceBooking::where('id', $id)
            ->where('company_id', auth()->user()->company_id)
            ->firstOrFail();

        $this->authorize('update', $booking);

        $companyId = auth()->user()->company_id;

        $selectedServices = DB::table('booking_details')
            ->join('services', 'services.id', '=', 'booking_details.service_id')
            ->where('booking_details.booking_id', $id)
            ->pluck('services.id')
            ->toArray();

        $inventories = Inventory::where('company_id', $companyId)->get();
        $customers   = Customer::where('company_id', $companyId)->where('is_active', 1)->get();
        $users       = User::where('is_active', 1)->where('company_id', $companyId)->where('is_deleted', 0)->orderBy('created_at', 'desc')->get();
        $services    = Category::whereHas('services_booking')->where('company_id', $companyId)->where('is_active', 1)->get();

        $booking_detail = ServiceBooking::with(['customer', 'user', 'inventory_books.inventory'])->where('id', $id)->get();
        $tax_info = DB::table('company_settings')->select('tax_status', 'vat', 'amount')->where('company_id', $companyId)->get();

        $services_ids = [];
        foreach ($booking_detail as $value) {
            $servicenames = DB::table('booking_details')
                ->join('services', 'services.id', '=', 'booking_details.service_id')
                ->where('booking_details.booking_id', $value->id)
                ->pluck('services.id')
                ->toArray();
            $services_ids[$value->id] = $servicenames;
        }

        return view('service_bookings.edit', compact(
            'selectedServices',
            'booking_detail',
            'inventories',
            'customers',
            'users',
            'services',
            'services_ids',
            'tax_info'
        ));
    }

    public function update(Request $request, ServiceBooking $serviceBooking)
    {
        $bookingId = $request->booking_id ?? $request->id;
        $booking = ServiceBooking::where('id', $bookingId)
            ->where('company_id', auth()->user()->company_id)
            ->firstOrFail();

        $this->authorize('update', $booking);

        $this->validate($request, [
            'due_date'        => 'required',
            'due_time'        => 'required',
            'customer_id'     => 'required|numeric',
            'service_id'      => 'required',
            'total_price'     => 'required',
            'is_home_service' => 'nullable|integer|in:0,1',
            'booking_address' => 'nullable|string|max:500|required_if:is_home_service,1',
        ]);

        $companyId = auth()->user()->company_id;
        $data = $request->all();

        $oldUserId = $booking->user_id;
        $oldDueDate = $booking->due_date;
        $oldDueTime = $booking->getRawOriginal('due_time') ?: $booking->due_time;
        $oldTotalPrice = (float) $booking->total_price;

        DB::transaction(function () use ($booking, $data, $companyId, $request) {
            $taxInfo = DB::table('company_settings')->select('tax_status', 'vat', 'amount')->where('company_id', $companyId)->first();
            $vat = 0;
            if ($taxInfo && $taxInfo->tax_status == 1 && !empty($taxInfo->amount)) {
                $vat = $taxInfo->vat == 1
                    ? ($data['total_price'] + ($data['total_price'] * $taxInfo->amount / 100))
                    : ($data['total_price'] + $taxInfo->amount);
            }

            $numdays = $request->days ? 0 : ($data['num_days'] ?? 0);
            $dueTime = Carbon::parse($request->due_time)->format('H:i:s');

            $booking->update([
                'user_id'         => $data['user_id'],
                'customer_id'     => $data['customer_id'],
                'total_price'     => $data['total_price'],
                'due_date'        => $data['due_date'],
                'due_time'        => $dueTime,
                'service_time'    => $data['service_time'] ?? 30,
                'comment'         => $data['comment'] ?? null,
                'payment_days'    => $numdays,
                'vat'             => $vat,
                'is_home_service' => $request->has('is_home_service') ? 1 : 0,
                'booking_address' => $request->has('is_home_service') ? ($data['booking_address'] ?? null) : null,
            ]);

            // Sync booking details
            BookingDetail::where('booking_id', $booking->id)->delete();
            if (!empty($request->service_id)) {
                $detailsToInsert = [];
                foreach ((array)$request->service_id as $service) {
                    if (empty($service)) continue;
                    $detailsToInsert[] = [
                        'booking_id' => $booking->id,
                        'service_id' => $service,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                if (!empty($detailsToInsert)) {
                    DB::table('booking_details')->insert($detailsToInsert);
                }
            }

            // Sync inventory books if provided
            if (!empty($request->inventory_id)) {
                $oldBooks = InventoryBook::where('booking_id', $booking->id)->get()->keyBy('inventory_id');
                InventoryBook::where('booking_id', $booking->id)->delete();

                $newInventories = [];
                foreach ((array)$request->inventory_id as $index => $invId) {
                    if (empty($invId)) continue;
                    $quantity = $request->quantity[$index] ?? null;
                    if (!$quantity || !is_numeric($quantity) || $quantity <= 0) continue;
                    $quantity = (float)$quantity;
                    $newInventories[$invId] = $quantity;

                    DB::table('inventory_books')->insert([
                        'booking_id'   => $booking->id,
                        'company_id'   => $companyId,
                        'inventory_id' => $invId,
                        'quantity'     => $quantity,
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ]);
                }

                foreach ($oldBooks as $invId => $book) {
                    if (!isset($newInventories[$invId])) {
                        $remain = InventoryRemain::firstOrNew(['inventory_id' => $invId]);
                        $remain->company_id     = $companyId;
                        $remain->total_quantity = ($remain->total_quantity ?? 0) + $book->quantity;
                        $remain->save();
                    }
                }

                foreach ($newInventories as $invId => $newQty) {
                    $oldQty = $oldBooks[$invId]->quantity ?? 0;
                    $diff   = $newQty - $oldQty;
                    if ($diff !== 0) {
                        $remain = InventoryRemain::firstOrNew(['inventory_id' => $invId]);
                        $remain->company_id     = $companyId;
                        $remain->total_quantity = max(0, ($remain->total_quantity ?? 0) - $diff);
                        $remain->save();
                    }
                }
            }
        });

        $this->notificationService->syncGoogleCalendarEvent($booking->id, $companyId);

        $booking->refresh();
        $changes = [];
        if ((int) $oldUserId !== (int) $booking->user_id) {
            $changes[] = 'Staff updated';
        }
        if ($oldDueDate !== $booking->due_date || $oldDueTime !== ($booking->getRawOriginal('due_time') ?: $booking->due_time)) {
            $changes[] = "Schedule: {$booking->due_date} " . Carbon::parse($booking->due_time)->format('h:i A');
        }
        if ((float) $oldTotalPrice !== (float) $booking->total_price) {
            $changes[] = 'Price: ' . number_format((float) $booking->total_price, 2);
        }
        $actor = auth()->user();
        $inv = $booking->invoice ?: $booking->id;
        $this->activityService->record(
            (int) $companyId,
            ServiceBookingActivity::ACTION_UPDATED,
            ($actor?->name ?? 'User') . " updated booking #{$inv}",
            !empty($changes) ? implode(' • ', $changes) : 'Booking details updated.',
            (int) $booking->id,
            (string) $inv,
            $actor?->id,
            $actor?->name,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$actor?->id, $booking->user_id]))),
                'changes'              => $changes,
            ]
        );

        return redirect()->route('service-bookings.index')->with('success', 'Booking updated successfully.');
    }

    public function get_booking_orders(Request $request)
    {
        $this->authorize('viewAny', ServiceBooking::class);

        $companyId = auth()->user()->company_id;
        $userId    = $request->query('user_id', 0);
        $status    = $request->query('service_status', 0);

        $query = ServiceBooking::with(['customer', 'user', 'services', 'bookingdetail.service'])
            ->where('service_status', '!=', 4)
            ->where('company_id', $companyId);

        if (!auth()->user()->hasRole('admin')) {
            $query->where('user_id', auth()->user()->id);
        }

        if ($userId != 0) {
            $query->where('user_id', $userId);
        }

        if ($status === 'online' || $status === '5') {
            $query->where('is_online_booking', 1);
        } elseif ($status != 0) {
            if ((string) $status === '1') {
                $query->where('service_status', 1)->where('is_online_booking', 0);
            } else {
                $query->where('service_status', $status);
            }
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereDate('due_date', '>=', $request->query('start_date'))
                  ->whereDate('due_date', '<=', $request->query('end_date'));
        } elseif ($request->filled('start_date')) {
            $query->whereDate('due_date', '>=', $request->query('start_date'));
        } elseif ($request->filled('end_date')) {
            $query->whereDate('due_date', '<=', $request->query('end_date'));
        }

        $bookings = $query->orderBy('created_at', 'desc')->get();

        $calender_array = [];
        foreach ($bookings as $key => $value) {
            $services = $value->services->pluck('name')->implode(',');
            $serviceColor = optional($value->services->first())->service_color ?? '';

            $calender_array[$key] = [
                'id'               => $value->id,
                'customer_name'    => optional($value->customer)->first_name . ' ' . optional($value->customer)->last_name,
                'customer_address' => optional($value->customer)->address,
                'customer_zip'     => optional($value->customer)->zip,
                'user_name'        => optional($value->user)->name,
                'total_price'      => $value->total_price,
                'due_date'         => $value->due_date,
                'due_time'         => $value->due_time,
                'service_time'     => $value->service_time,
                'service_status'    => $value->service_status,
                'is_online_booking' => (bool) ($value->is_online_booking ?? false),
                'service_color'     => $serviceColor,
                'services'         => $services,
                'comment'          => $value->comment,
            ];
        }

        $holidays = DB::table('calendar_holidays')->where('company_id', $companyId)->get();

        return response()->json([
            'events'   => $calender_array,
            'holidays' => $holidays
        ]);
    }

    public function get_user_bookings($user_id)
    {
        $companyId = auth()->user()->company_id;

        $bookings = ServiceBooking::with(['customer', 'user', 'services'])
            ->where('user_id', $user_id)
            ->where('service_status', '!=', 4)
            ->where('company_id', $companyId)
            ->orderBy('created_at', 'desc')
            ->get();

        $calender_array = [];
        foreach ($bookings as $key => $value) {
            $services = $value->services->pluck('name')->implode(',');
            $serviceColor = optional($value->services->first())->service_color ?? '';

            $calender_array[$key] = [
                'id'               => $value->id,
                'customer_name'    => optional($value->customer)->first_name . ' ' . optional($value->customer)->last_name,
                'customer_address' => optional($value->customer)->address,
                'customer_zip'     => optional($value->customer)->zip,
                'user_name'        => optional($value->user)->name,
                'total_price'      => $value->total_price,
                'due_date'         => $value->due_date,
                'due_time'         => $value->due_time,
                'service_time'     => $value->service_time,
                'service_status'    => $value->service_status,
                'is_online_booking' => (bool) ($value->is_online_booking ?? false),
                'service_color'     => $serviceColor,
                'services'         => $services,
                'comment'          => $value->comment,
            ];
        }

        $holidays = DB::table('calendar_holidays')->where('company_id', $companyId)->get();

        return response()->json([
            'events'   => $calender_array,
            'holidays' => $holidays
        ]);
    }

    public function get_service_status_bookings($service_status)
    {
        $companyId = auth()->user()->company_id;

        $query = ServiceBooking::with(['customer', 'user', 'services'])
            ->where('company_id', $companyId);

        if (!auth()->user()->hasRole('admin')) {
            $query->where('user_id', auth()->user()->id);
        }

        if ($service_status === 'online' || (string) $service_status === '5') {
            $query->where('is_online_booking', 1);
        } elseif ($service_status != 0) {
            if ((string) $service_status === '1') {
                $query->where('service_status', 1)->where('is_online_booking', 0);
            } else {
                $query->where('service_status', $service_status);
            }
        } else {
            $query->where('service_status', '!=', 4);
        }

        $bookings = $query->orderBy('created_at', 'desc')->get();

        $calender_array = [];
        foreach ($bookings as $key => $value) {
            $services = $value->services->pluck('name')->implode(',');
            $serviceColor = optional($value->services->first())->service_color ?? '';

            $calender_array[$key] = [
                'id'               => $value->id,
                'customer_name'    => optional($value->customer)->first_name . ' ' . optional($value->customer)->last_name,
                'customer_address' => optional($value->customer)->address,
                'customer_zip'     => optional($value->customer)->zip,
                'user_name'        => optional($value->user)->name,
                'total_price'      => $value->total_price,
                'due_date'         => $value->due_date,
                'due_time'         => $value->due_time,
                'service_time'     => $value->service_time,
                'service_status'    => $value->service_status,
                'is_online_booking' => (bool) ($value->is_online_booking ?? false),
                'service_color'     => $serviceColor,
                'services'         => $services,
                'comment'          => $value->comment,
            ];
        }

        $holidays = DB::table('calendar_holidays')->where('company_id', $companyId)->get();

        return response()->json([
            'events'   => $calender_array,
            'holidays' => $holidays
        ]);
    }

    public function fetch_job_notes($booking_id)
    {
        $isAllowed = ServiceBooking::where('id', $booking_id)
            ->where('company_id', auth()->user()->company_id)
            ->exists();

        if (!$isAllowed) {
            return response()->json([], 403);
        }

        $job_notes = DB::table('booking_notes')
            ->select('id', 'details', 'booking_id', 'image')
            ->where('booking_id', $booking_id)
            ->orderBy('created_at', 'desc')
            ->get();

        $jobnotes = [];
        foreach ($job_notes as $note) {
            $jobnotes[] = [
                'id'        => $note->id,
                'details'   => $note->details,
                'img'       => !empty($note->image) ? asset('notes/' . $note->image) : asset('notes/noimage.jpg'),
                'bookingid' => $note->booking_id,
            ];
        }

        return response()->json($jobnotes);
    }

    public function show_job_detail($booking_id)
    {
        $booking = ServiceBooking::with(['customer', 'user', 'services', 'bookingdetail.service'])
            ->where('id', $booking_id)
            ->where('company_id', auth()->user()->company_id)
            ->firstOrFail();

        $invoice = $booking->invoice;
        $customer = $booking->customer;

        $servicesWithColor = $booking->services->map(function ($service) {
            return [
                'name'  => $service->name,
                'color' => $service->service_color ?? '#6c757d',
            ];
        })->toArray();

        if (empty($servicesWithColor) && $booking->relationLoaded('bookingdetail')) {
            $servicesWithColor = $booking->bookingdetail->map(function ($detail) {
                if ($detail->service) {
                    return [
                        'name'  => $detail->service->name,
                        'color' => $detail->service->service_color ?? '#6c757d',
                    ];
                }
                return null;
            })->filter()->values()->toArray();
        }

        $servicesList = collect($servicesWithColor)->pluck('name')->implode(', ');

        $booking_detail = [
            'id'                  => $booking->id,
            'customer_name'       => optional($customer)->first_name . ' ' . optional($customer)->last_name,
            'customer_address'    => optional($customer)->address,
            'customer_zip'        => optional($customer)->zip,
            'customer_mobile'     => optional($customer)->primary_phone,
            'customer_phone'      => optional($customer)->secondary_phone,
            'customer_email'      => optional($customer)->email,
            'referred_by'         => optional($customer)->referred_by,
            'user_name'           => optional($booking->user)->name,
            'total_price'         => $booking->total_price,
            'due_date'            => $booking->due_date,
            'comments'            => $booking->comment,
            'due_time'            => $booking->due_time,
            'service_time'        => $booking->service_time ?? 30,
            'service_status'      => $booking->service_status,
            'is_online_booking'   => (bool) ($booking->is_online_booking ?? false),
            'is_home_service'     => $booking->is_home_service,
            'booking_address'     => $booking->booking_address,
            'payment_instrument'  => $booking->payment_instrument,
            'payment_days'        => $booking->payment_days,
            'services'            => $servicesList,
            'services_with_color' => $servicesWithColor,
        ];

        $customerjobs_services = [];
        $alljobs_customer = collect();

        if ($customer) {
            $alljobs_customer = ServiceBooking::with(['bookingdetail.service', 'user', 'services'])
                ->where('customer_id', $customer->id)
                ->where('company_id', auth()->user()->company_id)
                ->orderBy('created_at', 'desc')
                ->get();

            foreach ($alljobs_customer as $cjob) {
                $jobColors = $cjob->services->map(function ($s) {
                    return [
                        'name'  => $s->name,
                        'color' => $s->service_color ?? '#6c757d',
                    ];
                })->toArray();

                if (empty($jobColors) && $cjob->relationLoaded('bookingdetail')) {
                    $jobColors = $cjob->bookingdetail->map(function ($bd) {
                        if ($bd->service) {
                            return [
                                'name'  => $bd->service->name,
                                'color' => $bd->service->service_color ?? '#6c757d',
                            ];
                        }
                        return null;
                    })->filter()->values()->toArray();
                }

                $customerjobs_services[$cjob->id] = $jobColors;
            }
        }

        $all_notes = DB::table('booking_notes')
            ->join('service_bookings', 'service_bookings.id', '=', 'booking_notes.booking_id')
            ->where('booking_notes.booking_id', $booking_id)
            ->where('service_bookings.company_id', auth()->user()->company_id)
            ->select('booking_notes.*')
            ->orderBy('booking_notes.created_at', 'desc')
            ->get();

        $bookings = collect([$booking]);

        return view('service_bookings.job_detail', compact(
            'booking_detail',
            'customerjobs_services',
            'alljobs_customer',
            'invoice',
            'all_notes',
            'bookings'
        ));
    }

    public function calendar_status(Request $request)
    {
        $invoice = $request->input('invoice');

        $booking = ServiceBooking::where('invoice', $invoice)
            ->where('company_id', auth()->user()->company_id)
            ->first();

        if ($booking) {
            $oldStatus = $booking->service_status;
            $booking->update([
                'service_status'          => '4',
                'in_progress_at'          => null,
                'completed_at'            => null,
                'actual_duration_minutes' => null,
            ]);
            $this->activityService->logStatusChanged(
                (int) auth()->user()->company_id,
                (int) $booking->id,
                $booking->invoice ? (string) $booking->invoice : null,
                $oldStatus,
                4,
                (bool) ($booking->is_online_booking ?? false),
                $booking->user_id,
                'Updated from Calendar'
            );
            $this->notificationService->deleteGoogleCalendarEvent($booking->id, auth()->user()->company_id);
        }

        return response()->json(['success' => 'Status changed successfully.']);
    }

    public function invoice_sms(Request $request)
    {
        $booking = ServiceBooking::with(['customer', 'companysetting'])
            ->where('id', $request->invoice)
            ->where('company_id', auth()->user()->company_id)
            ->first();

        if (!$booking || !$booking->companysetting) {
            return response()->json(['error' => 'Booking not found']);
        }

        if ($booking->companysetting->sms_count <= 0) {
            return response()->json(['error' => 'Insufficient Balance to send SMS. Ask bSaloon.']);
        }

        $services = DB::table('booking_details')
            ->join('services', 'services.id', '=', 'booking_details.service_id')
            ->where('booking_details.booking_id', $booking->id)
            ->pluck('services.name')
            ->implode(', ');

        $customer = $booking->customer ? ($booking->customer->first_name . ' ' . $booking->customer->last_name) : '';
        $companyFrom = $booking->companysetting->smart_name ?: ($booking->companysetting->company_name ?? 'Salon');

        $msg = "Dear {$customer}\n Total Amount for {$services} is £{$booking->total_price} against invoice {$booking->invoice}-" . optional($booking->customer)->zip . " .Click to view invoice " . url("sms-invoice-mail/{$booking->id}/{$booking->company_id}");

        $response = $this->notificationService->checkCredits(auth()->user()->company_id);
        if (!isset($response->amount)) {
            return response()->json(['error' => $response->error->msg ?? 'Credit check failed']);
        }

        $settings = DB::table('company_settings')->where('company_id', auth()->user()->company_id)->first();
        $apiKey   = $settings->voodoosms_api_key ?? '';

        $body = json_encode([
            'to'           => optional($booking->customer)->primary_phone,
            'from'         => $companyFrom,
            'country_code' => optional($booking->customer)->country_code ?? '44',
            'msg'          => $msg,
            'sandbox'      => false
        ]);

        $curl = curl_init('https://api.voodoosms.com/sendsms');
        curl_setopt($curl, CURLOPT_HTTPHEADER, [
            'Authorization: ' . $apiKey,
            'Content-Type: application/json'
        ]);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        $res = curl_exec($curl);
        curl_close($curl);

        $result = json_decode($res);
        if (isset($result->error)) {
            return response()->json(['error' => $result->error->msg]);
        }

        DB::table('company_settings')->where('company_id', auth()->user()->company_id)->decrement('sms_count');

        return response()->json(['success' => 'SMS invoice sent to customer']);
    }

    public function send_message($bookingID, $action)
    {
        return $this->notificationService->sendMessage($bookingID, $action, auth()->user()->company_id);
    }

    public function show(ServiceBooking $serviceBooking, $id)
    {
        $booking = ServiceBooking::where('id', $id)
            ->where('company_id', auth()->user()->company_id)
            ->firstOrFail();

        $this->authorize('view', $booking);

        $booking_detail = ServiceBooking::with(['customer', 'user'])->where('id', $id)->get();

        $services_names = [];
        foreach ($booking_detail as $value) {
            $services = DB::table('booking_details')
                ->join('services', 'services.id', '=', 'booking_details.service_id')
                ->where('booking_details.booking_id', $value->id)
                ->select('services.name', 'services.price')
                ->get();

            foreach ($services as $ser) {
                $services_names[$value->id][] = $ser->name . ',' . $ser->price;
            }
        }

        $company_email = DB::table('email_settings')->where('company_id', auth()->user()->company_id)->first();
        $header = $company_email->header ?? '';
        $footer = $company_email->footer ?? '';
        $company_logo = $company_email->image ?? '';

        return view('service_bookings.show', compact(
            'booking_detail',
            'footer',
            'header',
            'company_logo',
            'services_names'
        ));
    }

    public function book_status(Request $request)
    {
        $invoice        = $request->input('invoice');
        $status         = $request->input('service_status');
        $payment_method = $request->input('payment_method');
        $paymentDetails = $request->input('payment_details', []);

        $booking = DB::table('service_bookings')
            ->where('id', $invoice)
            ->where('company_id', auth()->user()->company_id)
            ->first();

        if (!$booking) {
            return response()->json(['error' => 'Booking not found'], 404);
        }

        $timing = $this->resolveTimingColumns($booking, (int) $status);
        $update = array_merge([
            'service_status' => $status,
            'updated_at'     => now(),
        ], $timing);

        if (!empty($payment_method)) {
            $totalWithVat = (float)($booking->total_price ?? 0) + (float)($booking->vat ?? 0);
            $amountPending = (float)($booking->amount_pending ?? max(0, $totalWithVat - (float)$booking->amount_paid));

            $submittedAmount = $request->input('payment_amount');
            $payAmount = ($submittedAmount !== null && is_numeric($submittedAmount) && (float)$submittedAmount > 0)
                ? (float)$submittedAmount
                : $amountPending;

            $paymentFileName = null;
            if ($request->hasFile('payment_file')) {
                $file = $request->file('payment_file');
                $paymentFileName = 'proof_' . time() . '_' . Str::random(8) . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('payment_proofs'), $paymentFileName);
            }

            if ($payAmount > 0) {
                DB::table('booking_payments')->insert([
                    'company_id'      => auth()->user()->company_id,
                    'booking_id'      => $booking->id,
                    'amount'          => $payAmount,
                    'payment_method'  => $payment_method,
                    'payment_details' => !empty($paymentDetails) ? (is_array($paymentDetails) ? json_encode($paymentDetails) : $paymentDetails) : null,
                    'payment_file'    => $paymentFileName,
                    'payment_date'    => !empty($request->payment_date) ? date('Y-m-d', strtotime($request->payment_date)) : date('Y-m-d'),
                    'payment_type'    => ($payAmount >= $amountPending) ? 'final' : 'installment',
                    'notes'           => $request->input('payment_notes', 'Payment collected upon service completion'),
                    'created_by'      => auth()->id(),
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);

                $newPaid = (float)$booking->amount_paid + $payAmount;
                $newPending = max(0.0, $amountPending - $payAmount);
                $paymentStatus = ($newPending <= 0.0) ? 'paid' : 'partial';

                $update['amount_paid']    = $newPaid;
                $update['amount_pending'] = $newPending;
                $update['payment_status'] = $paymentStatus;
            }

            $update['payment_instrument'] = $payment_method;
            $update['payment_details']    = !empty($paymentDetails) ? (is_array($paymentDetails) ? json_encode($paymentDetails) : $paymentDetails) : null;

            if ($payment_method === 'cheque') {
                $update['payment_instrument_number'] = $paymentDetails['cheque_number'] 
                    ?? $request->input('cheque_number');
            } elseif (!empty($paymentDetails) && is_array($paymentDetails)) {
                $firstVal = reset($paymentDetails);
                if (!empty($firstVal) && is_string($firstVal)) {
                    $update['payment_instrument_number'] = $firstVal;
                }
            }
        } elseif ((int)$status === 3 && (float)$booking->amount_pending <= 0) {
            $update['payment_status'] = 'paid';
        }

        DB::table('service_bookings')
            ->where('id', $invoice)
            ->where('company_id', auth()->user()->company_id)
            ->update($update);

        $this->activityService->logStatusChanged(
            (int) auth()->user()->company_id,
            (int) $booking->id,
            $booking->invoice ? (string) $booking->invoice : null,
            $booking->service_status,
            $status,
            (bool) ($booking->is_online_booking ?? false),
            $booking->user_id,
            !empty($payment_method) ? ('Method: ' . ucfirst($payment_method)) : null
        );

        if (!empty($payment_method) && isset($payAmount) && $payAmount > 0) {
            $this->activityService->logPaymentAdded(
                (int) auth()->user()->company_id,
                (int) $booking->id,
                $booking->invoice ? (string) $booking->invoice : null,
                (float) $payAmount,
                $payment_method,
                $update['payment_status'] ?? ($booking->payment_status ?? 'paid'),
                $booking->user_id
            );
        }

        if ((int)$status === 3) {
            $this->notificationService->sendCompletionEmail($invoice, auth()->user()->company_id);
            $this->notificationService->queueReviewRequestEmail((int) $invoice, (int) auth()->user()->company_id);
        }

        return response()->json(['success' => 'Status changed successfully']);
    }

    public function add_payment(Request $request, $id)
    {
        $this->validate($request, [
            'payment_amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|string',
            'payment_file'   => 'nullable|file|mimes:jpeg,png,jpg,gif,svg,pdf,doc,docx|max:2048',
        ], [
            'payment_file.max'   => 'Document file must not exceed 2MB in size.',
            'payment_file.mimes' => 'Document must be a valid file (jpg, png, pdf, doc, docx).',
        ]);

        $booking = DB::table('service_bookings')
            ->where('id', $id)
            ->where('company_id', auth()->user()->company_id)
            ->first();

        if (!$booking) {
            return response()->json(['error' => 'Booking not found'], 404);
        }

        $payAmount = (float)$request->payment_amount;
        $totalWithVat = (float)($booking->total_price ?? 0) + (float)($booking->vat ?? 0);
        $amountPending = (float)($booking->amount_pending ?? max(0, $totalWithVat - (float)$booking->amount_paid));

        $paymentFileName = null;
        if ($request->hasFile('payment_file')) {
            $file = $request->file('payment_file');
            $paymentFileName = 'proof_' . time() . '_' . Str::random(8) . '.' . $file->getClientOriginalExtension();
            $file->move(public_path('payment_proofs'), $paymentFileName);
        }

        $paymentDetails = $request->input('payment_details', []);

        DB::table('booking_payments')->insert([
            'company_id'      => auth()->user()->company_id,
            'booking_id'      => $booking->id,
            'amount'          => $payAmount,
            'payment_method'  => $request->payment_method,
            'payment_details' => !empty($paymentDetails) ? (is_array($paymentDetails) ? json_encode($paymentDetails) : $paymentDetails) : null,
            'payment_file'    => $paymentFileName,
            'payment_date'    => !empty($request->payment_date) ? date('Y-m-d', strtotime($request->payment_date)) : date('Y-m-d'),
            'payment_type'    => ($payAmount >= $amountPending) ? 'final' : 'installment',
            'notes'           => $request->input('notes', 'Payment recorded'),
            'created_by'      => auth()->id(),
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $newPaid = (float)$booking->amount_paid + $payAmount;
        $newPending = max(0.0, $amountPending - $payAmount);
        $paymentStatus = ($newPending <= 0.0) ? 'paid' : 'partial';
        $normalizedMethod = strtolower(trim($request->payment_method));

        $instrumentNumber = null;
        if ($normalizedMethod === 'cheque') {
            $instrumentNumber = is_array($paymentDetails) ? ($paymentDetails['cheque_number'] ?? $request->input('cheque_number')) : $request->input('cheque_number');
        } elseif (!empty($paymentDetails) && is_array($paymentDetails)) {
            $firstVal = reset($paymentDetails);
            if (!empty($firstVal) && is_string($firstVal)) {
                $instrumentNumber = $firstVal;
            }
        }

        $updateBooking = [
            'amount_paid'        => $newPaid,
            'amount_pending'     => $newPending,
            'payment_status'     => $paymentStatus,
            'payment_instrument' => $normalizedMethod,
            'updated_at'         => now(),
        ];
        if (!empty($paymentDetails)) {
            $updateBooking['payment_details'] = is_array($paymentDetails) ? json_encode($paymentDetails) : $paymentDetails;
        }
        if (!empty($instrumentNumber)) {
            $updateBooking['payment_instrument_number'] = $instrumentNumber;
        }

        DB::table('service_bookings')
            ->where('id', $booking->id)
            ->where('company_id', auth()->user()->company_id)
            ->update($updateBooking);

        $this->activityService->logPaymentAdded(
            (int) auth()->user()->company_id,
            (int) $booking->id,
            $booking->invoice ? (string) $booking->invoice : null,
            $payAmount,
            $normalizedMethod,
            $paymentStatus,
            $booking->user_id
        );

        return response()->json([
            'success'        => 'Payment recorded successfully',
            'amount_paid'    => $newPaid,
            'amount_pending' => $newPending,
            'payment_status' => $paymentStatus,
        ]);
    }

    public function payment_history($id)
    {
        $booking = ServiceBooking::with(['payments.creator', 'customer'])
            ->where('id', $id)
            ->where('company_id', auth()->user()->company_id)
            ->firstOrFail();

        return response()->json([
            'booking' => [
                'id'             => $booking->id,
                'invoice'        => $booking->invoice,
                'total_price'    => $booking->total_price,
                'vat'            => $booking->vat,
                'total_with_vat' => (float)$booking->total_price + (float)$booking->vat,
                'amount_paid'     => (float)$booking->amount_paid,
                'amount_pending'  => (float)$booking->amount_pending,
                'payment_status'  => $booking->payment_status,
                'is_discount'     => (bool)$booking->is_discount,
                'discount_amount' => (float)($booking->discount_amount ?? 0),
                'customer_name'   => optional($booking->customer)->first_name . ' ' . optional($booking->customer)->last_name,
            ],
            'payments' => $booking->payments->map(function ($p) {
                return [
                    'id'              => $p->id,
                    'amount'          => (float)$p->amount,
                    'payment_method'  => ucfirst($p->payment_method),
                    'payment_date'    => $p->payment_date ? $p->payment_date->format('Y-m-d') : '',
                    'payment_type'    => ucfirst($p->payment_type),
                    'payment_details' => is_string($p->payment_details) ? json_decode($p->payment_details, true) : $p->payment_details,
                    'payment_file'    => $p->payment_file,
                    'file_url'        => $p->payment_file ? asset('payment_proofs/' . $p->payment_file) : null,
                    'notes'           => $p->notes,
                    'created_by'      => optional($p->creator)->name ?? 'System',
                    'created_at'      => $p->created_at ? $p->created_at->format('d M Y, h:i A') : '',
                ];
            })
        ]);
    }

    public function send_review_sms($mobile_number)
    {
        $settings = DB::table('company_settings')->where('company_id', auth()->user()->company_id)->first();
        if (!$settings) return;

        $reviewSettings = DB::table('review_settings')->where('company_id', auth()->user()->company_id)->first();
        if (!$reviewSettings || empty($reviewSettings->message)) return;

        $companyFrom = $settings->smart_name ?: ($settings->site_name ?? 'Salon');
        $apiKey      = $settings->voodoosms_api_key ?? '';

        $body = json_encode([
            'to'           => $mobile_number,
            'from'         => $companyFrom,
            'country_code' => '44',
            'msg'          => $reviewSettings->message,
            'sandbox'      => false
        ]);

        $curl = curl_init('https://api.voodoosms.com/sendsms');
        curl_setopt($curl, CURLOPT_HTTPHEADER, [
            'Authorization: ' . $apiKey,
            'Content-Type: application/json'
        ]);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        $res = curl_exec($curl);
        curl_close($curl);

        return json_decode($res);
    }

    public function destroy(ServiceBooking $serviceBooking, $id)
    {
        $booking = ServiceBooking::where('id', $id)
            ->where('company_id', auth()->user()->company_id)
            ->firstOrFail();

        $this->authorize('delete', $booking);

        $inv = $booking->invoice ?: (string) $booking->id;
        $assignedUserId = $booking->user_id;
        $companyId = (int) $booking->company_id;

        $booking->delete();
        BookingDetail::where('booking_id', $id)->delete();

        $actor = auth()->user();
        $this->activityService->record(
            $companyId,
            ServiceBookingActivity::ACTION_DELETED,
            ($actor?->name ?? 'User') . " deleted booking #{$inv}",
            'Booking removed from schedule.',
            (int) $id,
            (string) $inv,
            $actor?->id,
            $actor?->name,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$actor?->id, $assignedUserId]))),
            ]
        );

        return back()->with('destroy', 'Booking deleted successfully');
    }

    public function service_price(Request $request)
    {
        $sum_total = 0;

        if ($request->service_id) {
            $sum_total = Services::where('company_id', auth()->user()->company_id)
                ->whereIn('id', (array)$request->service_id)
                ->sum('price');
        }

        return response()->json(['price' => $sum_total]);
    }

    public function update_notes(Request $request)
    {
        $existingNote = DB::table('booking_notes')
            ->join('service_bookings', 'service_bookings.id', '=', 'booking_notes.booking_id')
            ->where('booking_notes.id', $request->id)
            ->where('service_bookings.company_id', auth()->user()->company_id)
            ->select('booking_notes.image')
            ->first();

        if (!$existingNote) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = ['details' => $request->details];
        $image = !empty($existingNote->image) ? asset('notes/' . $existingNote->image) : asset('notes/noimage.jpg');

        if ($request->hasFile('img')) {
            $originalImage = $request->file('img');
            $files = is_array($originalImage) ? $originalImage : [$originalImage];
            foreach ($files as $file) {
                $notes_image = 'img_' . Str::random(15) . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('notes'), $notes_image);
                $data['image'] = $notes_image;
                $image = asset('notes/' . $notes_image);
            }
        }

        DB::table('booking_notes')->where('id', $request->id)->update($data);

        return response()->json([
            [
                'id'        => $request->id,
                'details'   => $request->details,
                'img'       => $image,
                'bookingid' => $request->booking_id
            ]
        ]);
    }

    public function delete_notes($id)
    {
        $note = DB::table('booking_notes')
            ->join('service_bookings', 'service_bookings.id', '=', 'booking_notes.booking_id')
            ->where('booking_notes.id', $id)
            ->where('service_bookings.company_id', auth()->user()->company_id)
            ->select('booking_notes.id', 'booking_notes.image')
            ->first();

        if ($note) {
            if ($note->image) {
                $imagePath = public_path('notes/' . $note->image);
                if (File::exists($imagePath)) {
                    File::delete($imagePath);
                }
            }
            DB::table('booking_notes')->where('id', $id)->delete();
        }

        return response()->json(['success' => true]);
    }

    public function change_boking_status(Request $request)
    {
        $id     = $request->id ?? $request->booking_id;
        $status = (int) ($request->service_status ?? $request->status);

        $booking = DB::table('service_bookings')
            ->where('id', $id)
            ->where('company_id', auth()->user()->company_id)
            ->first();

        if (!$booking) {
            return response()->json(['error' => 'Booking not found'], 404);
        }

        $updateData = [
            'service_status' => $status,
            'updated_at'     => now(),
        ];

        $timing = $this->resolveTimingColumns($booking, $status);
        $updateData = array_merge([
            'service_status' => $status,
            'updated_at'     => now(),
        ], $timing);

        $affected = DB::table('service_bookings')
            ->where('id', $id)
            ->where('company_id', auth()->user()->company_id)
            ->update($updateData);

        if ($affected !== false) {
            $this->activityService->logStatusChanged(
                (int) auth()->user()->company_id,
                (int) $booking->id,
                $booking->invoice ? (string) $booking->invoice : null,
                $booking->service_status,
                $status,
                (bool) ($booking->is_online_booking ?? false),
                $booking->user_id
            );

            if ((string)$status === '4') {
                $this->notificationService->deleteGoogleCalendarEvent($id, auth()->user()->company_id);
            } else {
                $this->notificationService->syncGoogleCalendarEvent($id, auth()->user()->company_id);
            }

            if ((string)$status === '3') {
                $this->notificationService->sendCompletionEmail($id, auth()->user()->company_id);
                $this->notificationService->queueReviewRequestEmail((int) $id, (int) auth()->user()->company_id);
            }

            $startedAt = !empty($timing['in_progress_at']) ? Carbon::parse($timing['in_progress_at']) : null;
            $completedAt = !empty($timing['completed_at']) ? Carbon::parse($timing['completed_at']) : null;
            $serviceTime = (int) ($booking->service_time ?? 30);
            if ($serviceTime <= 0) {
                $serviceTime = 30;
            }

            $actualMinutes = $timing['actual_duration_minutes'] ?? null;
            $actualDurationText = null;
            if ($startedAt && $completedAt) {
                $mins = $actualMinutes !== null ? (int) $actualMinutes : (int) $startedAt->diffInMinutes($completedAt);
                $actualDurationText = $mins === 0 ? '<1m' : ($mins >= 60
                    ? floor($mins / 60) . 'h' . ($mins % 60 > 0 ? ' ' . ($mins % 60) . 'm' : '')
                    : $mins . 'm');
            }

            return response()->json([
                'success'                 => 'Status changed successfully.',
                'in_progress_at'          => $startedAt ? $startedAt->toIso8601String() : null,
                'started_at_display'      => $startedAt ? $startedAt->format('h:i A') : null,
                'expected_end_display'    => $startedAt ? $startedAt->copy()->addMinutes($serviceTime)->format('h:i A') : null,
                'completed_at'            => $completedAt ? $completedAt->toIso8601String() : null,
                'completed_at_display'    => $completedAt ? $completedAt->format('h:i A') : null,
                'actual_duration_minutes' => $actualMinutes,
                'actual_duration_text'    => $actualDurationText,
                'service_time'            => $serviceTime,
            ]);
        }

        return response()->json(['error' => 'There is an error in Update. Please try again!'], 500);
    }

    /**
     * Reassign a booking to another active company user (admin role only).
     */
    public function assignUser(Request $request, $id)
    {
        if (!auth()->user()->hasRole('admin')) {
            return response()->json(['error' => 'Only administrators can reassign bookings.'], 403);
        }

        $this->validate($request, [
            'user_id' => 'required|integer',
        ]);

        $companyId = auth()->user()->company_id;

        $booking = ServiceBooking::where('id', $id)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $assignedUser = User::where('id', (int) $request->user_id)
            ->where('company_id', $companyId)
            ->where('is_active', 1)
            ->where('is_deleted', 0)
            ->first();

        if (!$assignedUser) {
            return response()->json(['error' => 'Selected employee is not valid for this company.'], 422);
        }

        $previousUserId = $booking->user_id;
        $previousUserName = optional($booking->user)->name;

        $booking->user_id = $assignedUser->id;
        $booking->save();

        $this->activityService->logUserAssigned($booking, $previousUserName, $assignedUser, $previousUserId);

        if ((int) $booking->service_status !== ServiceBooking::STATUS_CANCELLED) {
            $this->notificationService->syncGoogleCalendarEvent($booking->id, $companyId);
        }

        return response()->json([
            'success'   => 'Booking assigned to ' . $assignedUser->name . '.',
            'user_id'   => $assignedUser->id,
            'user_name' => $assignedUser->name,
        ]);
    }

    /**
     * Resolve in_progress_at, completed_at, and actual_duration_minutes across status transitions.
     */
    protected function resolveTimingColumns(object $booking, int $newStatus): array
    {
        if ($newStatus === ServiceBooking::STATUS_IN_PROGRESS) {
            $startedAt = ((int) $booking->service_status === ServiceBooking::STATUS_IN_PROGRESS && !empty($booking->in_progress_at))
                ? $booking->in_progress_at
                : now();

            return [
                'in_progress_at'          => $startedAt,
                'completed_at'            => null,
                'actual_duration_minutes' => null,
            ];
        }

        if ($newStatus === ServiceBooking::STATUS_COMPLETED) {
            $completedAt = ((int) $booking->service_status === ServiceBooking::STATUS_COMPLETED && !empty($booking->completed_at))
                ? Carbon::parse($booking->completed_at)
                : now();

            $startedAt = !empty($booking->in_progress_at) ? Carbon::parse($booking->in_progress_at) : null;
            $actualMinutes = $startedAt ? (int) $startedAt->diffInMinutes($completedAt) : null;

            return [
                'in_progress_at'          => $booking->in_progress_at ?? null,
                'completed_at'            => $completedAt,
                'actual_duration_minutes' => $actualMinutes,
            ];
        }

        return [
            'in_progress_at'          => null,
            'completed_at'            => null,
            'actual_duration_minutes' => null,
        ];
    }

    public function check_credits()
    {
        return $this->notificationService->checkCredits(auth()->user()->company_id);
    }

    public function mobile_notification($services, $user_id, $date)
    {
        // FCM push notification helper
        return true;
    }

    public function cancel(Request $request)
    {
        $bookingId = $request->input('booking_id');
        $reason    = $request->input('reason');

        try {
            $booking = ServiceBooking::where('company_id', auth()->user()->company_id)
                ->where('id', $bookingId)
                ->firstOrFail();

            $this->authorize('update', $booking);

            $this->actionService->cancelBooking($bookingId, auth()->user()->company_id, $reason);

            return response()->json([
                'success' => true,
                'message' => 'Booking cancelled successfully.'
            ]);
        } catch (\Exception $e) {
            $code = $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException ? 404 : 500;
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ], $code);
        }
    }

    public function getEmployeeServices(Request $request)
    {
        $employee_id = $request->employee_id;
        $user = User::where('company_id', auth()->user()->company_id)->where('id', $employee_id)->first();
        $services = $user ? $user->services()->where('is_active', 1)->where('services.company_id', auth()->user()->company_id)->get() : collect();

        return response()->json($services);
    }

    public function editInventory($id)
    {
        $booking = ServiceBooking::with('inventory_books.inventory')
            ->where('id', $id)
            ->where('company_id', auth()->user()->company_id)
            ->firstOrFail();

        $this->authorize('update', $booking);

        $inventories = Inventory::where('company_id', auth()->user()->company_id)
            ->whereHas('purchases')
            ->get();

        return view('service_bookings.edit_inventory', compact('booking', 'inventories'));
    }

    public function updateInventory(Request $request, $id)
    {
        $booking = ServiceBooking::where('id', $id)
            ->where('company_id', auth()->user()->company_id)
            ->firstOrFail();

        $this->authorize('update', $booking);

        $request->validate([
            'inventory_id.*' => 'nullable|exists:inventories,id',
            'quantity.*'     => 'nullable|numeric|gt:0',
        ]);

        $companyId = auth()->user()->company_id;

        $oldBooks = InventoryBook::where('booking_id', $id)->get()->keyBy('inventory_id');
        InventoryBook::where('booking_id', $id)->delete();

        $newInventories = [];
        if ($request->filled('inventory_id')) {
            foreach ($request->inventory_id as $index => $inventory_id) {
                if (empty($inventory_id)) continue;
                $quantity = $request->quantity[$index] ?? null;
                if (!$quantity || !is_numeric($quantity) || $quantity <= 0) continue;

                $quantity = (float)$quantity;
                $newInventories[$inventory_id] = $quantity;

                DB::table('inventory_books')->insert([
                    'booking_id'   => $id,
                    'company_id'   => $companyId,
                    'inventory_id' => $inventory_id,
                    'quantity'     => $quantity,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            }
        }

        foreach ($oldBooks as $inventory_id => $book) {
            if (!isset($newInventories[$inventory_id])) {
                $remain = InventoryRemain::firstOrNew(['inventory_id' => $inventory_id]);
                $remain->company_id     = $companyId;
                $remain->total_quantity = ($remain->total_quantity ?? 0) + $book->quantity;
                $remain->save();
            }
        }

        foreach ($newInventories as $inventory_id => $newQty) {
            $oldQty = $oldBooks[$inventory_id]->quantity ?? 0;
            $diff   = $newQty - $oldQty;

            if ($diff !== 0) {
                $remain = InventoryRemain::firstOrNew(['inventory_id' => $inventory_id]);
                $remain->company_id     = $companyId;
                $remain->total_quantity = max(0, ($remain->total_quantity ?? 0) - $diff);
                $remain->save();
            }
        }

        $actor = auth()->user();
        $inv = $booking->invoice ?: $booking->id;
        $this->activityService->record(
            (int) $companyId,
            ServiceBookingActivity::ACTION_INVENTORY_UPDATED,
            ($actor?->name ?? 'User') . " updated inventory for booking #{$inv}",
            'Used inventory quantities adjusted (' . count($newInventories) . ' item(s)).',
            (int) $booking->id,
            (string) $inv,
            $actor?->id,
            $actor?->name,
            [
                'participant_user_ids' => array_values(array_unique(array_filter([$actor?->id, $booking->user_id]))),
            ]
        );

        return redirect()
            ->route('service-bookings.index')
            ->with('success', 'Inventory updated successfully.');
    }
}
