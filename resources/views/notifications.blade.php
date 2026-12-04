@extends('layouts.admin')

@section('title', 'Notifications | '.Session::get('site_name'))

@section('content')

<div class="main-panel">
    <div class="content-wrapper">
        <div class="page-header">
            <h3 class="page-title">All Notifications</h3>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{url('/home')}}">Dashboard</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Notifications Listing</li>
                </ol>
            </nav>
        </div>

        <div class="card">
            <div class="card-body">
                <h4 class="card-title">Notifications</h4>

                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Message</th>
                                <th>Received</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($notifications as $notification)
                                @php
                                    $notifUrl = $notification->data['url']
                                        ?? (!empty($notification->data['booking_id'])
                                            ? route('service-bookings.show', $notification->data['booking_id'], false)
                                            : (!empty($notification->data['customer_id'])
                                                ? route('customers.edit', $notification->data['customer_id'], false)
                                                : null));
                                @endphp
                                <tr>
                                    <td>
                                        @if($notifUrl)
                                            <a href="{{ url($notifUrl) }}" class="text-dark font-weight-medium">
                                                {{ $notification->data['message'] ?? '' }}
                                            </a>
                                        @else
                                            {{ $notification->data['message'] ?? '' }}
                                        @endif
                                    </td>
                                    <td>{{ $notification->created_at->diffForHumans() }}</td>
                                    <td>
                                        @if(is_null($notification->read_at))
                                            <form method="POST" action="{{ route('notifications.markAsRead', $notification->id) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-sm btn-success">Mark as Read</button>
                                            </form>
                                        @else
                                            <span class="badge badge-secondary">Read</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted">No new notifications</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="mt-3">
                    {{ $notifications->links() }}
                </div>

            </div>
        </div>

    </div>
</div>

@endsection
