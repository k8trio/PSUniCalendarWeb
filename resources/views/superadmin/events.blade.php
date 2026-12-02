@extends('layouts.planning-office')

@section('title', 'Events')
@section('heading', 'Events')
@section('subheading', 'Approved events managed by the Planning Office.')

@section('topbar-actions')
    <a href="{{ route('planning_office.add-event') }}" class="od-btn od-btn--primary od-btn--sm">Add Event</a>
@endsection

@section('content')
    <section class="od-card">
        <form method="GET" action="{{ route('planning_office.events.index') }}" class="po-event-filters">
            <label class="od-field">
                <span class="od-label">From date</span>
                <input type="date" name="from" value="{{ old('from', $filters['from'] ?? '') }}" class="od-input od-input--sm">
            </label>
            <label class="od-field">
                <span class="od-label">To date</span>
                <input type="date" name="to" value="{{ old('to', $filters['to'] ?? '') }}" class="od-input od-input--sm">
            </label>
            <label class="od-field">
                <span class="od-label">Office</span>
                <select name="office" class="od-input od-input--sm">
                    <option value="">All offices</option>
                    @foreach($officeOptions as $email => $label)
                        <option value="{{ $email }}" @selected(($filters['office'] ?? '') === $email)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="po-event-filters__actions">
                <button type="submit" class="od-btn od-btn--primary od-btn--sm">Filter</button>
                @if($filters)
                    <a href="{{ route('planning_office.events.index') }}" class="od-btn od-btn--ghost od-btn--sm">Clear</a>
                @endif
            </div>
        </form>

        @if($errors->any())
            <div class="od-alert od-alert--error">{{ $errors->first() }}</div>
        @endif

        @if($events->isEmpty())
            <p class="od-empty">{{ $filters ? 'No events match these filters.' : 'No approved events yet.' }}</p>
        @else
            <div class="od-table-wrap">
                <table class="od-table">
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Office</th>
                            <th>Venue</th>
                            <th>Date and time</th>
                            <th>Campus</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($events as $event)
                            @php($eventFinished = ($event->end_datetime ?? $event->start_datetime)?->isPast() ?? false)
                            <tr>
                                <td class="od-table__title">
                                    <a class="od-link" href="{{ route('planning_office.events.show', $event) }}">{{ $event->title }}</a>
                                </td>
                                <td>{{ \App\Models\User::PLANNING_OFFICE_ACCOUNT_LABELS[$event->email] ?? $event->name }}</td>
                                <td>{{ $event->venue_name }}</td>
                                <td>
                                    {{ $event->start_datetime?->format('M j, Y') }}
                                    @if($event->start_datetime)
                                        <small>{{ $event->start_datetime->format('g:i A') }}@if($event->end_datetime) – {{ $event->end_datetime->format('g:i A') }}@endif</small>
                                    @endif
                                </td>
                                <td>{{ $event->campus ?: 'All Campus' }}</td>
                                <td class="no-print">
                                    @if($event->start_datetime?->isFuture())
                                        <div class="od-table__actions">
                                            <a href="{{ route('planning_office.events.reschedule', $event) }}" class="od-link">Reschedule</a>
                                            <span class="od-table__sep">·</span>
                                            <form method="POST" action="{{ route('planning_office.events.cancel', $event) }}" onsubmit="return confirm('Cancel this approved event? It will be removed from the calendar.');">
                                                @csrf
                                                <button type="submit" class="od-link od-link--danger">Cancel</button>
                                            </form>
                                        </div>
                                    @elseif($eventFinished)
                                        <span class="od-muted">Finished</span>
                                    @else
                                        <span class="od-muted">Not available</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
