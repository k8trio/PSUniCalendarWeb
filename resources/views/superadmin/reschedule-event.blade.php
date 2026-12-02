@extends('layouts.planning-office')

@section('title', 'Reschedule Event')
@section('heading', 'Reschedule approved event')
@section('subheading', $event->title)

@section('topbar-actions')
    <a href="{{ route('planning_office.events.index') }}" class="od-btn od-btn--ghost od-btn--sm">Back to Events</a>
@endsection

@section('content')
    @if($errors->any())
        <div class="od-alert od-alert--error">{{ $errors->first() }}</div>
    @endif

    <section class="od-card">
        <div class="od-card__head">
            <div>
                <h2 class="od-card__title">{{ $event->title }}</h2>
                <p class="od-card__sub">Only the venue and date/time can be changed. All other event details will stay the same.</p>
            </div>
        </div>

        <dl class="po-event-details">
            <div>
                <dt>Organizing office</dt>
                <dd>{{ \App\Models\User::PLANNING_OFFICE_ACCOUNT_LABELS[$event->email] ?? $event->name }}</dd>
            </div>
            <div>
                <dt>Campus</dt>
                <dd>{{ $event->campus ?: 'All Campus' }}</dd>
            </div>
            <div>
                <dt>Current venue and date</dt>
                <dd>{{ $event->venue_name }} · {{ $event->start_datetime?->format('M j, Y g:i A') }}</dd>
            </div>
        </dl>

        <form method="POST" action="{{ route('planning_office.events.reschedule.update', $event) }}" class="od-form" style="margin-top:24px">
            @csrf
            <div class="od-form-grid">
                <label class="od-field">
                    <span class="od-label">New venue</span>
                    <input type="text" name="venue_name" value="{{ old('venue_name', $event->venue_name) }}" required class="od-input" list="venue-options" />
                    <datalist id="venue-options">
                        @foreach($venueOptions as $venueOption)
                            <option value="{{ $venueOption }}"></option>
                        @endforeach
                    </datalist>
                </label>
                <label class="od-field">
                    <span class="od-label">New start date and time</span>
                    <input type="datetime-local" name="start_datetime" value="{{ old('start_datetime', $event->start_datetime?->format('Y-m-d\TH:i')) }}" required class="od-input" />
                </label>
                <label class="od-field">
                    <span class="od-label">New end date and time</span>
                    <input type="datetime-local" name="end_datetime" value="{{ old('end_datetime', $event->end_datetime?->format('Y-m-d\TH:i')) }}" required class="od-input" />
                </label>
            </div>
            <div class="od-submit-row">
                <button type="submit" class="od-btn od-btn--primary">Save new schedule</button>
            </div>
        </form>
    </section>
@endsection
