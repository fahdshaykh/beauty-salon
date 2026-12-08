@extends('layouts.admin')

@section('title', 'Booking Activity | ' . (auth()->user()->companySetting->site_name ?? Session::get('site_name')))

@section('content')
<div class="main-panel">
    <div class="content-wrapper">
        <div class="page-header d-flex justify-content-between align-items-center">
            <div>
                <h3 class="page-title font-weight-bold mb-1">
                    Booking Activity
                </h3>
                <p class="text-muted small mb-0">Track every creation, status update, staff assignment, payment, and cancellation across service bookings.</p>
            </div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb bg-transparent p-0 mb-0">
                    <li class="breadcrumb-item"><a href="{{ url('/home') }}">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('service-bookings.index') }}">Service Bookings</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Activity</li>
                </ol>
            </nav>
        </div>

        <!-- Filters Card -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('service-bookings.activity') }}" class="row g-3 align-items-end">
                    <div class="col-md-3 mb-2 mb-md-0">
                        <label for="user_id" class="form-label small font-weight-bold text-muted mb-1">User / Staff</label>
                        <select name="user_id" id="user_id" class="js-example-basic-single w-100">
                            <option value="">All Users</option>
                            @foreach($users as $u)
                                <option value="{{ $u->id }}" {{ (string) request('user_id') === (string) $u->id ? 'selected' : '' }}>
                                    {{ $u->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 mb-2 mb-md-0">
                        <label for="action" class="form-label small font-weight-bold text-muted mb-1">Action Type</label>
                        <select name="action" id="action" class="js-example-basic-single w-100">
                            <option value="">All Actions</option>
                            @foreach($actionLabels as $actionKey => $actionLabel)
                                <option value="{{ $actionKey }}" {{ request('action') === $actionKey ? 'selected' : '' }}>
                                    {{ $actionLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 mb-2 mb-md-0">
                        <label for="start-date" class="form-label small font-weight-bold text-muted mb-1">Start Date</label>
                        <div id="datepicker-popup-new" class="input-group date datepicker">
                            <input type="text" name="start_date" id="start-date" class="form-control" value="{{ request('start_date') }}" placeholder="YYYY-MM-DD" autocomplete="off">
                            <span class="input-group-addon input-group-append border-left">
                                <span class="far fa-calendar input-group-text"></span>
                            </span>
                        </div>
                    </div>

                    <div class="col-md-2 mb-2 mb-md-0">
                        <label for="end-date" class="form-label small font-weight-bold text-muted mb-1">End Date</label>
                        <div id="datepicker-popup-new2" class="input-group date datepicker">
                            <input type="text" name="end_date" id="end-date" class="form-control" value="{{ request('end_date') }}" placeholder="YYYY-MM-DD" autocomplete="off">
                            <span class="input-group-addon input-group-append border-left">
                                <span class="far fa-calendar input-group-text"></span>
                            </span>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label for="search" class="form-label small font-weight-bold text-muted mb-1">Search Invoice / Keyword</label>
                        <div class="input-group">
                            <input type="text" name="search" id="search" class="form-control" value="{{ request('search') }}" placeholder="Invoice #, user, details...">
                            <div class="input-group-append">
                                <button type="submit" class="btn btn-primary btn-sm px-3">Filter</button>
                                <a href="{{ route('service-bookings.activity') }}" class="btn btn-light btn-sm border">Reset</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Activity Timeline Card (Theme Sample Layout) -->
        <div class="row">
            <div class="col-md-12 grid-margin stretch-card">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4 class="card-title mb-0">
                                <i class="far fa-futbol"></i>
                                Activity
                            </h4>
                            <span class="badge badge-light border text-muted">
                                Showing {{ $activities->count() }} of {{ $totalMatching }} events
                            </span>
                        </div>

                        @if($activities->isNotEmpty())
                            <ul class="solid-bullet-list">
                                @foreach($activities as $activity)
                                    @php
                                        $metaIds = is_array($activity->metadata['participant_user_ids'] ?? null)
                                            ? $activity->metadata['participant_user_ids']
                                            : [];
                                        $participantIds = collect(array_merge([$activity->user_id], $metaIds))
                                            ->filter()
                                            ->unique()
                                            ->values();
                                        $avatarColors = ['bg-warning', 'bg-info', 'bg-success', 'bg-primary', 'bg-danger'];
                                    @endphp
                                    <li>
                                        <h5>
                                            {{ $activity->title }}
                                            @if($activity->booking)
                                                <a href="{{ route('service-bookings.show', $activity->booking->id) }}" class="badge badge-light border text-primary ml-1" title="View Booking">
                                                    #{{ $activity->invoice ?: $activity->booking->id }}
                                                </a>
                                            @elseif(!empty($activity->invoice))
                                                <span class="badge badge-light border text-muted ml-1">#{{ $activity->invoice }}</span>
                                            @endif
                                            <span class="float-right text-muted font-weight-normal small">
                                                {{ $activity->created_at ? $activity->created_at->format('M d, Y h:i A') : '' }}
                                            </span>
                                        </h5>
                                        @if(!empty($activity->description))
                                            <p class="text-muted">{{ $activity->description }}</p>
                                        @endif

                                        @if($participantIds->isNotEmpty())
                                            <div class="image-layers">
                                                @foreach($participantIds as $idx => $pId)
                                                    @php
                                                        $pUser = $participantsById->get($pId);
                                                        $pName = $pUser?->name ?? $activity->actor_name ?? 'User';
                                                        $pInitial = strtoupper(substr(trim($pName), 0, 1)) ?: 'U';
                                                        $pColor = $avatarColors[$idx % count($avatarColors)];
                                                    @endphp
                                                    @if($pUser && !empty($pUser->image) && file_exists(public_path('profiles/' . $pUser->image)))
                                                        <img class="img-sm rounded-circle image-layer-item" src="{{ asset('profiles/' . $pUser->image) }}" alt="{{ $pName }}" title="{{ $pName }}" />
                                                    @else
                                                        <div class="img-sm profile-image-text {{ $pColor }} text-white rounded-circle image-layer-item text-center font-weight-bold" title="{{ $pName }}">
                                                            {{ $pInitial }}
                                                        </div>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @elseif(!empty($activity->actor_name))
                                            <div class="image-layers">
                                                <div class="img-sm profile-image-text bg-warning text-white rounded-circle image-layer-item text-center font-weight-bold" title="{{ $activity->actor_name }}">
                                                    {{ strtoupper(substr(trim($activity->actor_name), 0, 1)) ?: 'C' }}
                                                </div>
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <div class="text-center text-muted py-5">
                                <i class="fas fa-history fa-2x mb-2 text-light"></i>
                                <p class="mb-0">No booking activities recorded yet matching these filters.</p>
                            </div>
                        @endif

                        <div class="border-top pt-3">
                            <div class="d-flex justify-content-between align-items-center">
                                @if($hasMore)
                                    <a href="{{ route('service-bookings.activity', array_merge(request()->query(), ['limit' => $nextLimit])) }}"
                                       class="btn btn-outline-dark" id="btnMoreActivity">More</a>
                                @else
                                    <button type="button" class="btn btn-outline-dark" disabled>No more activity</button>
                                @endif
                                <span class="small text-muted">Showing latest {{ $activities->count() }} of {{ $totalMatching }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
