<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $viewer->name }} Calendar · UniCalendar</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=UnifrakturCook:wght@700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.css" rel="stylesheet">
    <link href="{{ asset('css/office-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/event-calendar.css') }}" rel="stylesheet">
    <style>
        body{margin:0;background:#f4f6fb;color:#20243a;font-family:Inter,system-ui,sans-serif}
        .viewer-page{width:min(1440px,calc(100% - 32px));margin:28px auto}
        .viewer-header,.viewer-calendar{border:1px solid #e1e5ef;border-radius:14px;background:#fff;box-shadow:0 12px 32px rgba(27,39,86,.07)}
        .viewer-header{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:18px;padding:18px 22px}
        .viewer-brand{display:flex;align-items:center;gap:12px}
        .viewer-brand img{width:48px;height:48px;object-fit:contain}
        .viewer-brand__name{margin:0;color:#26336b;font-size:16px;font-weight:700}
        .viewer-brand__office{margin:4px 0 0;color:#64708c;font-size:13px}
        .viewer-header__actions{display:flex;align-items:center;gap:12px}
        .viewer-notification-menu{position:relative}
        .viewer-logout{padding:9px 14px;border:0;border-radius:8px;background:#0927d8;color:#fff;font:inherit;font-weight:600;cursor:pointer}
        .viewer-calendar{padding:20px}
        #office-viewer-calendar{min-height:400px}
        .viewer-advisories{margin-top:18px;padding:20px;border:1px solid #e1e5ef;border-radius:14px;background:#fff;box-shadow:0 12px 32px rgba(27,39,86,.07)}
        .viewer-advisories h2{margin:0 0 14px;color:#26336b;font-size:18px}
        .viewer-advisory{padding:14px 0;border-top:1px solid #e1e5ef}
        .viewer-advisory:first-of-type{border-top:0}
        .viewer-advisory h3{margin:0 0 6px;font-size:15px}
        .viewer-advisory p{margin:5px 0;color:#52607a;font-size:13px}
        .viewer-advisory a{color:#174ea6;font-weight:600}
        @media(max-width:600px){.viewer-page{width:calc(100% - 20px);margin:10px auto}.viewer-header{padding:14px}.viewer-header__actions{gap:8px}.viewer-calendar,.viewer-advisories{padding:12px}.viewer-brand__name{font-size:14px}.viewer-brand__office{font-size:11px}}
    </style>
</head>
<body>
    <main class="viewer-page">
        <header class="viewer-header">
            <div class="viewer-brand">
                <img src="{{ asset('images/psu-logo.png') }}" alt="Pangasinan State University seal">
                <div>
                    <p class="viewer-brand__name">Pangasinan State University</p>
                    <p class="viewer-brand__office">{{ $viewer->name }} · View-only calendar</p>
                </div>
            </div>
            <div class="viewer-header__actions">
                <div class="viewer-notification-menu">
                    <button
                        type="button"
                        id="notif-bell-btn"
                        class="od-icon-btn"
                        aria-label="Notifications{{ $unreadAdvisoryNotifications->isNotEmpty() ? ' (' . $unreadAdvisoryNotifications->count() . ' unread)' : '' }}"
                        aria-controls="notif-dropdown"
                        aria-expanded="false"
                    >
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                        @if($unreadAdvisoryNotifications->isNotEmpty())
                            <span class="od-icon-btn__badge">{{ $unreadAdvisoryNotifications->count() }}</span>
                        @endif
                    </button>
                    <div id="notif-dropdown" class="od-dropdown hidden">
                        <div class="od-dropdown__head">
                            <p class="od-dropdown__title">Notifications</p>
                            @if($unreadAdvisoryNotifications->isNotEmpty())
                                <form method="POST" action="{{ route('office.viewer-calendar.advisories.notifications.read') }}">
                                    @csrf
                                    <button type="submit" class="od-link">Mark all read</button>
                                </form>
                            @endif
                        </div>
                        <div class="od-dropdown__list">
                            @forelse($advisoryNotifications as $notification)
                                <button
                                    type="button"
                                    class="od-dropdown__item {{ $notification->pivot->read_at ? '' : 'od-dropdown__item--unread' }}"
                                    data-open-notifications="{{ $notification->id }}"
                                >
                                    <p class="od-dropdown__item-title">{{ $notification->subject }}</p>
                                    <p class="od-dropdown__item-meta">
                                        Advisory sent to your suboffice · {{ $notification->created_at?->diffForHumans() }}
                                    </p>
                                </button>
                            @empty
                                <p class="od-dropdown__empty">No notifications yet.</p>
                            @endforelse
                        </div>
                        @if($advisoryNotifications->isNotEmpty())
                            <button type="button" class="od-dropdown__footer" data-open-notifications>View all notifications</button>
                        @endif
                    </div>
                </div>
                <form method="POST" action="{{ route('office.viewer-calendar.logout') }}">
                    @csrf
                    <button class="viewer-logout" type="submit">Log out</button>
                </form>
            </div>
        </header>

        <section class="viewer-calendar">
            <div id="office-viewer-calendar">
                @include('partials.calendar-masthead')
            </div>
        </section>

        <section class="viewer-advisories" aria-labelledby="viewer-advisories-title">
            <h2 id="viewer-advisories-title">Office Advisories</h2>
            @forelse($advisories as $advisory)
                <article class="viewer-advisory" id="viewer-advisory-{{ $advisory->id }}">
                    <h3>{{ $advisory->subject }}</h3>
                    <p>
                        @if($advisory->office_advisory_no){{ $advisory->office_advisory_no }}@endif
                        @if($advisory->office_advisory_no && $advisory->series_text) · @endif
                        @if($advisory->series_text){{ $advisory->series_text }}@endif
                        @if($advisory->office_advisory_no || $advisory->series_text) · @endif
                        Advisory dates: {{ $advisory->effectiveStartDate()->format('M j, Y') }}@if($advisory->effectiveStartDate()->toDateString() !== $advisory->effectiveEndDate()->toDateString()) – {{ $advisory->effectiveEndDate()->format('M j, Y') }}@endif
                        · Posted {{ $advisory->created_at?->format('M j, Y g:i A') }}
                    </p>
                    @if($advisory->event_for)<p><strong>For:</strong> {{ $advisory->event_for }}</p>@endif
                    @if($advisory->attention_to)<p><strong>Attention:</strong> {{ $advisory->attention_to }}</p>@endif
                    @if($advisory->memo_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($advisory->memo_path))
                        <p>
                            <a href="{{ route('office.viewer-calendar.advisories.memo', $advisory) }}">
                                Download {{ $advisory->memo_original_name ?: 'advisory memo' }}
                            </a>
                        </p>
                    @endif
                </article>
            @empty
                <p>No office advisories have been shared with you.</p>
            @endforelse
        </section>
    </main>
    <div id="notifications-modal" class="od-modal hidden" role="dialog" aria-modal="true" aria-labelledby="notifications-title">
        <div class="od-modal__panel od-modal__panel--wide">
            <div class="od-modal__head">
                <h2 id="notifications-title" class="od-modal__title">All notifications</h2>
                <button type="button" data-notifications-close class="od-modal__close" aria-label="Close notifications">✕</button>
            </div>
            <div class="od-modal__body">
                <div class="od-notif-summary">
                    <p class="od-muted">
                        {{ $advisoryNotifications->count() }} notification(s)@if($unreadAdvisoryNotifications->isNotEmpty()) · <strong>{{ $unreadAdvisoryNotifications->count() }} unread</strong>@endif
                    </p>
                    @if($unreadAdvisoryNotifications->isNotEmpty())
                        <form method="POST" action="{{ route('office.viewer-calendar.advisories.notifications.read') }}">
                            @csrf
                            <button type="submit" class="od-link">Mark all read</button>
                        </form>
                    @endif
                </div>
                <ul class="od-notif-list">
                    @forelse($advisoryNotifications as $notification)
                        <li id="notification-{{ $notification->id }}" class="od-notif {{ $notification->pivot->read_at ? '' : 'od-notif--unread' }}">
                            <div class="od-notif__top">
                                <p class="od-notif__title">{{ $notification->subject }}</p>
                                <span class="od-badge od-badge--approved">Advisory</span>
                            </div>
                            <p class="od-notif__meta">
                                An advisory was published to your suboffice ·
                                <time datetime="{{ $notification->created_at?->toIso8601String() }}" title="{{ $notification->created_at?->format('M j, Y g:i A') }}">{{ $notification->created_at?->diffForHumans() }}</time>
                            </p>
                            @if($notification->event_for)<p class="od-notif__event"><strong>For:</strong> {{ $notification->event_for }}</p>@endif
                            @if($notification->attention_to)<p class="od-notif__event"><strong>Attention:</strong> {{ $notification->attention_to }}</p>@endif
                            <p class="od-notif__event"><strong>Advisory dates:</strong> {{ $notification->effectiveStartDate()->format('M j, Y') }}@if($notification->effectiveStartDate()->toDateString() !== $notification->effectiveEndDate()->toDateString()) – {{ $notification->effectiveEndDate()->format('M j, Y') }}@endif</p>
                            @if($notification->memo_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($notification->memo_path))
                                <p class="od-notif__event">
                                    <a href="{{ route('office.viewer-calendar.advisories.memo', $notification) }}">
                                        Download {{ $notification->memo_original_name ?: 'advisory memo' }}
                                    </a>
                                </p>
                            @endif
                        </li>
                    @empty
                        <li class="od-empty">No notifications yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
    <script src="{{ asset('js/event-calendar.js') }}?v={{ @filemtime(public_path('js/event-calendar.js')) }}"></script>
    <script>
        var bellBtn = document.getElementById('notif-bell-btn');
        var notifDropdown = document.getElementById('notif-dropdown');
        var notifModal = document.getElementById('notifications-modal');

        if (bellBtn && notifDropdown) {
            bellBtn.addEventListener('click', function (event) {
                event.stopPropagation();
                var opening = notifDropdown.classList.contains('hidden');
                notifDropdown.classList.toggle('hidden', !opening);
                bellBtn.setAttribute('aria-expanded', opening ? 'true' : 'false');
            });

            document.addEventListener('click', function (event) {
                if (!notifDropdown.contains(event.target) && !bellBtn.contains(event.target)) {
                    notifDropdown.classList.add('hidden');
                    bellBtn.setAttribute('aria-expanded', 'false');
                }
            });
        }

        if (notifDropdown && notifModal) {
            var closeNotifModal = function () {
                notifModal.classList.add('hidden');
                bellBtn.focus();
            };

            notifDropdown.querySelectorAll('[data-open-notifications]').forEach(function (trigger) {
                trigger.addEventListener('click', function () {
                    notifDropdown.classList.add('hidden');
                    bellBtn.setAttribute('aria-expanded', 'false');
                    notifModal.classList.remove('hidden');
                    notifModal.querySelectorAll('.od-notif--focused').forEach(function (item) {
                        item.classList.remove('od-notif--focused');
                    });

                    var target = trigger.dataset.openNotifications && document.getElementById('notification-' + trigger.dataset.openNotifications);
                    if (target) {
                        target.classList.add('od-notif--focused');
                        target.scrollIntoView({ block: 'nearest' });
                    }
                    notifModal.querySelector('.od-modal__close').focus();
                });
            });

            notifModal.querySelectorAll('[data-notifications-close]').forEach(function (button) {
                button.addEventListener('click', closeNotifModal);
            });
            notifModal.addEventListener('click', function (event) {
                if (event.target === notifModal) closeNotifModal();
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && !notifModal.classList.contains('hidden')) closeNotifModal();
            });
        }

        UniEventCalendar.init({
            calendarEl: document.getElementById('office-viewer-calendar'),
            events: @js($events),
        });
    </script>
</body>
</html>
