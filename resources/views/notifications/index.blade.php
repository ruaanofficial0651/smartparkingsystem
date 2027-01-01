@extends('layouts.app')

@section('title', 'Notifications')

@section('content')
<section class="page-shell narrow-shell">
    <div class="page-intro">
        <div>
            <div class="eyebrow">ACTIVITY UPDATES</div>
            <h1>Notifications<span class="heading-period">.</span></h1>
            <p>Recent booking updates and operational alerts for your account.</p>
        </div>
        @if(auth()->user()->unreadNotifications->isNotEmpty())
            <form method="POST" action="{{ route('notifications.readAll') }}">
                @csrf
                <button class="button button-outline button-small" type="submit">Mark all as read</button>
            </form>
        @endif
    </div>

    @if($notifications->isEmpty())
        <div class="empty-state">
            <span class="empty-icon">✉</span>
            <h3>No notifications yet</h3>
            <p>We’ll keep you posted when your booking is confirmed, arriving soon, or completed.</p>
            <a class="button button-primary" href="{{ route('parking.index') }}">Find parking <span>↗</span></a>
        </div>
    @else
        <div class="booking-list">
            @foreach($notifications as $notification)
                @php($isUnread = $notification->unread())
                @php($data = $notification->data)
                <div class="booking-row" style="{{ $isUnread ? 'background:#f8fafc; border-left:4px solid #2563eb;' : '' }}; padding:1rem 1.25rem;">
                    <span class="booking-date">
                        <strong>{{ $notification->created_at->format('d') }}</strong>
                        <small>{{ $notification->created_at->format('M') }}</small>
                    </span>
                    <span class="booking-main" style="flex:1;">
                        <strong style="display:flex; align-items:center; gap:0.5rem;">
                            {{ $data['title'] ?? 'Notification' }}
                            @if($isUnread)
                                <span class="status-pill status-blue" style="font-size:0.65rem; padding:0.1rem 0.4rem;">NEW</span>
                            @endif
                        </strong>
                        <small style="color:#475569; margin-top:0.25rem; display:block;">
                            {{ $data['message'] ?? '' }}
                        </small>
                    </span>
                    <span class="booking-time">
                        <small>{{ $notification->created_at->diffForHumans() }}</small>
                    </span>
                    <div style="display:flex; align-items:center; gap:0.5rem;">
                        @if($isUnread)
                            <form method="POST" action="{{ route('notifications.read', $notification->id) }}?redirect=back" style="display:inline;">
                                @csrf
                                <button type="submit" class="button button-quiet button-small">Mark read</button>
                            </form>
                        @endif
                        @if(isset($data['url']))
                            <form method="POST" action="{{ route('notifications.read', $notification->id) }}" style="display:inline;">
                                @csrf
                                <button type="submit" class="button button-outline button-small" style="text-decoration:none;">View ↗</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="pagination-wrap">
            {{ $notifications->links() }}
        </div>
    @endif
</section>
@endsection
