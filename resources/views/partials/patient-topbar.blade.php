@php
    $user = auth()->user();
    $hasNotifTable = \Illuminate\Support\Facades\Schema::hasTable('notifications');
    $unreadNotifCount = $hasNotifTable ? $user->unreadNotifications()->count() : 0;
    $topbarNotifications = $hasNotifTable ? $user->notifications()->latest()->take(12)->get() : collect();
@endphp
<header class="site-header patient-topbar" data-topbar>
    <a class="brand" href="/" aria-label="M.O.A home"><span class="brand-mark"><i></i><i></i></span><span>M.O.A</span></a>
    <nav class="main-nav patient-topnav" id="patient-navigation" aria-label="Main navigation">
        <a class="{{ request()->is('/') ? 'active' : '' }}" href="/#home">Home</a>
        <a class="{{ request()->routeIs('patient.eyewear') ? 'active' : '' }}"
            href="{{ route('patient.eyewear', [], false) }}">Catalog</a>
        <a class="{{ request()->routeIs('patient.care-services') ? 'active' : '' }}"
            href="{{ route('patient.care-services', [], false) }}">Services</a>
        <a href="/#about">Our story</a>
        <details
            class="account-menu {{ request()->routeIs('dashboard', 'patient.appointments.*', 'patient.prescriptions', 'patient.profile') ? 'active' : '' }}"
            data-account-menu>
            <summary>My Account <i class="bx bx-chevron-down"></i></summary>
            <div class="account-menu-panel">
                <div class="account-menu-user"><span
                        class="patient-avatar">{{ strtoupper(substr($user->name, 0, 1)) }}</span><span><strong>{{ $user->name }}</strong><small>Patient
                            account</small></span></div>
                <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}"
                    href="{{ route('dashboard', [], false) }}">Dashboard</a>
                <a class="{{ request()->routeIs('patient.appointments.create') ? 'active' : '' }}"
                    href="{{ route('patient.appointments.create', [], false) }}">Book appointment</a>
                <a class="{{ request()->routeIs('patient.appointments.upcoming') ? 'active' : '' }}"
                    href="{{ route('patient.appointments.upcoming', [], false) }}">Scheduled appointments</a>
                <a class="{{ request()->routeIs('patient.prescriptions') ? 'active' : '' }}"
                    href="{{ route('patient.prescriptions', [], false) }}">Prescriptions</a>
                <a class="{{ request()->routeIs('patient.appointments.history') ? 'active' : '' }}"
                    href="{{ route('patient.appointments.history', [], false) }}">Visit history</a>
                <a class="{{ request()->routeIs('patient.profile') ? 'active' : '' }}"
                    href="{{ route('patient.profile', [], false) }}">My profile</a>
                <button type="button" data-open-logout>Log out</button>
            </div>
        </details>
        <details class="notif-bell-menu" data-notif-menu>
            <summary class="notif-bell-trigger" aria-label="Notifications{{ $unreadNotifCount > 0 ? ' (' . $unreadNotifCount . ' unread)' : '' }}" title="Notifications">
                <i class="bx bx-bell" aria-hidden="true"></i>
                @if($unreadNotifCount > 0)
                    <span class="notif-unread-dot" data-notif-unread-dot aria-hidden="true"></span>
                @endif
            </summary>
            <div class="notif-bell-panel" role="region" aria-label="Notifications">
                <div class="notif-panel-head">
                    <span>
                        <strong>Notifications</strong>
                        @if($unreadNotifCount > 0)
                            <span class="notif-count-pill">{{ $unreadNotifCount }} unread</span>
                        @endif
                    </span>
                    @if($unreadNotifCount > 0)
                        <form method="POST" action="{{ route('patient.notifications.read-all', [], false) }}" style="margin: 0;">
                            @csrf
                            <button type="submit" class="notif-mark-all-btn">Mark all read</button>
                        </form>
                    @endif
                </div>
                <div class="notif-panel-list">
                    @forelse($topbarNotifications as $alert)
                        @php
                            $data = $alert->data;
                            $isUnread = $alert->read_at === null;
                            $isCancelled = ($data['status'] ?? '') === 'cancelled';
                            $titleText = $data['title'] ?? 'Clinic Update';
                            $messageText = $data['message'] ?? '';
                            $reasonText = $data['reason'] ?? '';
                            $timeLabel = $alert->created_at
                                ? $alert->created_at->format('M j, Y · g:i A') . ' (' . $alert->created_at->diffForHumans() . ')'
                                : '';
                            $actionUrl = !empty($data['appointment_id'])
                                ? ($isCancelled ? route('patient.appointments.create', [], false) : route('patient.appointments.upcoming', [], false))
                                : route('dashboard', [], false);
                            $actionLabel = !empty($data['appointment_id'])
                                ? ($isCancelled ? 'Book New Appointment' : 'View Scheduled Appointments')
                                : 'Go to Dashboard';
                        @endphp
                        <div class="notif-item {{ $isUnread ? 'is-unread' : '' }} {{ $isCancelled ? 'is-cancelled' : 'is-approved' }}"
                             role="button"
                             tabindex="0"
                             data-notif-trigger
                             data-notif-id="{{ $alert->id }}"
                             data-notif-title="{{ $titleText }}"
                             data-notif-message="{{ $messageText }}"
                             data-notif-reason="{{ $reasonText }}"
                             data-notif-time="{{ $timeLabel }}"
                             data-notif-status="{{ $isCancelled ? 'cancelled' : 'approved' }}"
                             data-notif-unread="{{ $isUnread ? '1' : '0' }}"
                             data-notif-read-url="{{ route('patient.notifications.read', $alert->id, false) }}"
                             data-notif-action-url="{{ $actionUrl }}"
                             data-notif-action-label="{{ $actionLabel }}">
                            <div class="notif-item-icon">
                                <i class="bx {{ $isCancelled ? 'bx-calendar-x' : 'bx-calendar-check' }}"></i>
                            </div>
                            <div class="notif-item-body">
                                <div class="notif-item-title-row">
                                    <strong>{{ $titleText }}</strong>
                                    @if($isUnread)
                                        <span class="notif-item-unread-dot" data-notif-item-dot title="Unread"></span>
                                    @endif
                                </div>
                                <p class="notif-item-preview">{{ \Illuminate\Support\Str::limit($messageText, 64) }}</p>
                                <div class="notif-item-meta">
                                    <small>{{ $alert->created_at?->diffForHumans() }}</small>
                                    @if($isUnread)
                                        <form method="POST" action="{{ route('patient.notifications.read', $alert->id, false) }}" style="margin: 0;" onclick="event.stopPropagation();">
                                            @csrf
                                            <button type="submit" class="notif-mark-read-btn" onclick="event.stopPropagation();">Mark as read</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="notif-empty">
                            <i class="bx bx-bell-off" style="font-size: 20px; display: block; margin-bottom: 4px;"></i>
                            No notifications yet.
                        </div>
                    @endforelse
                </div>
            </div>
        </details>
    </nav>
    @if(request()->is('/'))
        <div class="header-actions">
            <a class="button button-teal button-small" href="{{ route('dashboard', [], false) }}">Go to Patient Portal</a>
        </div>
    @endif
    <button class="menu-button" type="button" data-menu-toggle aria-expanded="false" aria-controls="patient-navigation"
        aria-label="Open menu"><span class="menu-icon" aria-hidden="true"><i></i><i></i><i></i></span></button>
</header>