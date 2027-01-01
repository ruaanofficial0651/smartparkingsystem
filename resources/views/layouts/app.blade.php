<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SmartPark') · SmartPark</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/overrides.css') }}">
    @stack('head')
</head>
<body>
    <div class="topline"><span class="topline-dot"></span> A calmer way to park <span class="topline-separator">·</span> Live availability across the city</div>
    <header class="site-header">
        <a class="brand" href="{{ route('parking.index') }}" aria-label="SmartPark home">
            <span class="brand-mark"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M8 25V7h8.3c5 0 7.7 2.5 7.7 6.7s-2.7 6.7-7.7 6.7h-3.6V25H8Zm4.7-8.7h3.4c2.2 0 3.2-.9 3.2-2.6s-1-2.6-3.2-2.6h-3.4v5.2Z" fill="currentColor"/><path d="M4 27.5h24" stroke="currentColor" stroke-linecap="round" opacity=".45"/></svg></span>
            <span class="brand-name">smart<span>park</span><small>Parking, in its place.</small></span>
        </a>
        <nav class="main-nav" aria-label="Main navigation">
            <a href="{{ route('parking.index') }}" class="{{ request()->routeIs('parking.index') ? 'active' : '' }}">Find parking</a>
            @auth
                <a href="{{ route('bookings.index') }}" class="{{ request()->routeIs('bookings.*') ? 'active' : '' }}">My bookings</a>
                <a href="{{ route('vehicles.index') }}" class="{{ request()->routeIs('vehicles.*') ? 'active' : '' }}">My vehicles</a>
                <a href="{{ route('notifications.index') }}" class="{{ request()->routeIs('notifications.*') ? 'active' : '' }}">Notifications</a>
                @if(auth()->user()->isParkingStaff())
                    <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard*') ? 'active' : '' }}">Operations</a>
                    <a href="{{ route('admin.scanner') }}" class="{{ request()->routeIs('admin.scanner*') ? 'active' : '' }}">QR Scanner</a>
                @endif
            @endauth
        </nav>
        <div class="header-actions">
            @guest
                <a class="nav-login" href="{{ route('login') }}">Log in</a>
                <a class="button button-small button-dark" href="{{ route('register') }}">Create account <span aria-hidden="true">↗</span></a>
            @else
                @php($unreadNotificationCount = auth()->user()->unreadNotifications()->count())
                <a href="{{ route('notifications.index') }}" class="notification-bell-link {{ request()->routeIs('notifications.*') ? 'active' : '' }}" title="Notifications ({{ $unreadNotificationCount }} unread)" aria-label="Notifications" style="position:relative; display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px; border-radius:50%; background:#f1f5f9; color:#475569; text-decoration:none; transition:background .2s, color .2s;">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                    @if($unreadNotificationCount > 0)
                        <span class="notification-badge" style="position:absolute; top:-2px; right:-2px; min-width:17px; height:17px; padding:0 4px; border-radius:10px; background:#ef4444; color:white; font-size:10px; font-weight:700; display:flex; align-items:center; justify-content:center; line-height:1; border:2px solid white;">
                            {{ $unreadNotificationCount > 9 ? '9+' : $unreadNotificationCount }}
                        </span>
                    @endif
                </a>
                <a href="{{ route('profile.edit') }}" class="user-chip" style="text-decoration:none;" title="Profile & settings"><span class="avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><span>{{ auth()->user()->name }}</span></a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="button-quiet" type="submit">Sign out</button></form>
            @endguest
        </div>
    </header>

    <main>
        @if(session('success'))<div class="flash flash-success" role="status">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="flash flash-error" role="alert">{{ session('error') }}</div>@endif
        @if($errors->any())
            <div class="flash flash-error" role="alert"><strong>Please review the details below.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </main>

    <footer class="site-footer"><a class="footer-brand" href="{{ route('parking.index') }}">smart<span>park</span></a><span>Thoughtful parking for the way you move.</span><span>© {{ now()->year }} SmartPark</span></footer>
    <script>
        window.SmartParkConfig = {
            broadcastConnection: "{{ config('broadcasting.default') }}",
            reverbKey: "{{ env('REVERB_APP_KEY') }}",
            reverbHost: "{{ env('REVERB_HOST', 'localhost') }}",
            reverbPort: {{ env('REVERB_PORT', 8080) }},
            reverbScheme: "{{ env('REVERB_SCHEME', 'http') }}"
        };
    </script>
    <script src="{{ asset('js/app.js') }}" defer></script>
    @stack('scripts')
</body>
</html>
