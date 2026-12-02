@extends('layouts.planning-office')

@section('title', $office->name)

@section('subheading')
    {{ $office->campus ?? 'Unassigned campus' }} · {{ $office->email }}
    @if($office->contact_person) · {{ $office->contact_person }} @endif
    @if($office->contact_number) · {{ $office->contact_number }} @endif
@endsection

@section('content')
    @if($errors->any())
        <div class="od-alert od-alert--error">{{ $errors->first() }}</div>
    @endif

    @if(session('temporary_password'))
        <section class="od-card" role="status">
            <h2 class="od-card__title">One-time temporary password</h2>
            <p class="od-card__sub">Share this securely with the office. It will not be shown again, and the office must change it at next login.</p>
            <p><code>{{ session('temporary_password') }}</code></p>
        </section>
    @endif

    <section class="od-card">
        <div class="od-card__head">
            <div>
                <h2 class="od-card__title">Account access</h2>
                <p class="od-card__sub">Resetting issues a one-time temporary password and requires the office to set a new one at next login.</p>
            </div>
            <form method="POST" action="{{ route('planning_office.offices.password-reset', $office) }}" onsubmit="return confirm('Issue a one-time temporary password for this office? Their current password will stop working immediately.')">
                @csrf
                <button type="submit" class="od-btn od-btn--primary">Reset password</button>
            </form>
        </div>
    </section>

    <section class="od-stats po-stats" aria-label="Request summary">
        @foreach([
            ['Awaiting review', $statusCounts['pending'], 'pending'],
            ['Approved', $statusCounts['approved'], 'approved'],
            ['Rejected', $statusCounts['rejected'], 'rejected'],
            ['Cancelled', $statusCounts['cancelled'], 'cancelled'],
        ] as [$label, $value, $modifier])
            <div class="od-stat od-stat--{{ $modifier }}">
                <p class="od-stat__label">{{ $label }}</p>
                <p class="od-stat__value">{{ $value }}</p>
                <div class="od-stat__bar"></div>
            </div>
        @endforeach
    </section>

    <section class="od-card po-academic-year-events">
        <div class="od-card__head">
            <div>
                <h2 class="od-card__title">Events · Academic Year {{ $academicYear['label'] }}</h2>
                <p class="od-card__sub">{{ $academicYear['start']->format('M j, Y') }} – {{ $academicYear['end']->format('M j, Y') }}</p>
            </div>
            <span class="od-pill">{{ $approvedAcademicYearEvents->count() }}</span>
        </div>
        @if($approvedAcademicYearEvents->isEmpty())
            <p class="od-empty">No events scheduled for this office in the current academic year.</p>
        @else
            <ul class="po-list">
                @foreach($approvedAcademicYearEvents as $event)
                    <li class="po-list__item">
                        <div>
                            <p class="po-list__title">{{ $event->title }}</p>
                            <p class="po-list__meta">{{ $event->venue_name }} · {{ $event->venueCampus() }}</p>
                        </div>
                        <div class="po-list__side">
                            <p class="po-list__date">{{ $event->start_datetime->format('D, M j, Y') }}</p>
                            <p>{{ $event->start_datetime->format('g:i A') }} – {{ $event->end_datetime->format('g:i A') }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="od-card po-academic-year-events">
        <div class="od-card__head">
            <div>
                <h2 class="od-card__title">Advisories · Academic Year {{ $academicYear['label'] }}</h2>
                <p class="od-card__sub">{{ $academicYear['start']->format('M j, Y') }} – {{ $academicYear['end']->format('M j, Y') }}</p>
            </div>
            <span class="od-pill">{{ $officeAdvisories->count() }}</span>
        </div>
        @if($officeAdvisories->isEmpty())
            <p class="od-empty">No advisories published to this office in the current academic year.</p>
        @else
            <ul class="po-list">
                @foreach($officeAdvisories as $advisory)
                    <li class="po-list__item">
                        <div>
                            <p class="po-list__title">{{ $advisory->subject }}</p>
                            <p class="po-list__meta">
                                @if($advisory->office_advisory_no)
                                    Advisory No. {{ $advisory->office_advisory_no }}
                                @else
                                    Planning Office Advisory
                                @endif
                                @if($advisory->series_text) · {{ $advisory->series_text }} @endif
                            </p>
                            @if($advisory->memo_path)
                                <a class="od-link" href="{{ route('planning_office.advisories.memo', $advisory) }}">{{ $advisory->memo_original_name ?: 'Download advisory memo' }}</a>
                            @else
                                <span class="od-muted">No memo attached</span>
                            @endif
                        </div>
                        <div class="po-list__side">
                            <p class="po-list__date">{{ $advisory->effectiveStartDate()->format('D, M j, Y') }}</p>
                            <p>to {{ $advisory->effectiveEndDate()->format('D, M j, Y') }}</p>
                            <div class="od-table__actions" style="justify-content: flex-end; margin-top: 8px;">
                                <a class="od-link" href="{{ route('planning_office.advisories.edit', $advisory) }}">Edit</a>
                                <span class="od-table__sep">·</span>
                                <form method="POST" action="{{ route('planning_office.advisories.destroy', $advisory) }}" onsubmit="return confirm('Remove this advisory? It will be removed from all recipients.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="od-link od-link--danger">Remove</button>
                                </form>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <div class="od-two-col">
        <section class="od-card">
            <div class="od-card__head">
                <h2 class="od-card__title">Event requests</h2>
                @if($statusCounts['pending'])
                    <a href="{{ route('planning_office.pending') }}" class="od-link">Review pending →</a>
                @endif
            </div>
            <div class="od-table-wrap">
                <table class="od-table">
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Venue</th>
                            <th>Schedule</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($requests as $eventRequest)
                            <tr>
                                <td>
                                    <span class="od-table__title">{{ $eventRequest->title }}</span>
                                    <span class="po-sub">Submitted {{ $eventRequest->created_at?->format('M j, Y') }}</span>
                                </td>
                                <td>{{ $eventRequest->venue_name }}<span class="po-sub">{{ $eventRequest->campus ?? '—' }}</span></td>
                                <td>{{ $eventRequest->start_datetime?->format('M j, Y') }}<span class="po-sub">{{ $eventRequest->start_datetime?->format('g:i A') }} – {{ $eventRequest->end_datetime?->format('g:i A') }}</span></td>
                                <td><span class="od-badge od-badge--{{ $eventRequest->status }}">{{ $eventRequest->status === 'conflict' ? 'Conflict review' : ucfirst($eventRequest->status) }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="od-table__empty">This office hasn't submitted any requests yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="od-card">
            <div class="od-card__head">
                <h2 class="od-card__title">Recent activity</h2>
            </div>
            @if($recentActivity->isEmpty())
                <p class="od-empty">No activity recorded.</p>
            @else
                <ul class="od-activity">
                    @foreach($recentActivity as $activity)
                        <li>
                            <span>{{ $activity->description }}</span>
                            <time datetime="{{ $activity->created_at?->toIso8601String() }}">{{ $activity->created_at?->diffForHumans() }}</time>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection
