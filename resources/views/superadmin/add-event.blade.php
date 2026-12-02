@extends('layouts.planning-office')

@section('title', isset($editingAdvisory) ? 'Edit Advisory' : 'Add Event or Advisory')
@section('heading', isset($editingAdvisory) ? 'Edit Advisory' : 'Add Event or Advisory')
@section('subheading', isset($editingAdvisory) ? 'Update this advisory and its recipients.' : 'Create an event for the calendar or publish an official advisory to selected offices and suboffices.')

@section('topbar-actions')
    <a href="{{ route('planning_office.dashboard') }}" class="od-btn od-btn--ghost od-btn--sm">Back to dashboard</a>
@endsection

@section('content')
    @if(session()->has('event_added') || session()->has('advisory_added'))
        @php($isAdvisory = session()->has('advisory_added'))
        @php($addedTitle = session('event_added') ?? session('advisory_added'))
        <section class="od-card" aria-labelledby="event-added-title">
            <div class="od-alert od-alert--success" role="status">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <div>
                    <h2 id="event-added-title" class="od-card__title">{{ $isAdvisory ? 'Advisory published successfully' : 'Event added successfully' }}</h2>
                    <p><strong>{{ $addedTitle }}</strong> {{ $isAdvisory ? 'has been published to the selected offices and suboffices.' : 'has been added to the calendar.' }}</p>
                </div>
            </div>

            <div class="od-submit-row">
                <a href="{{ route('planning_office.add-event') }}" class="od-btn od-btn--primary">Add another entry</a>
                <a href="{{ route('planning_office.dashboard') }}" class="od-btn od-btn--ghost">Done</a>
            </div>
        </section>
    @else
        <section class="od-card">
            <div class="od-card__head">
                <div>
                    <h2 class="od-card__title">{{ isset($editingAdvisory) ? 'Edit Advisory' : 'Add an Event or Advisory' }}</h2>
                    <p class="od-card__sub">{{ isset($editingAdvisory) ? 'Update the advisory details and selected recipients.' : 'Choose an entry type. Events appear on the calendar; advisories are published to selected offices and suboffices.' }}</p>
                </div>
            </div>

            <form action="{{ isset($editingAdvisory) ? route('planning_office.advisories.update', $editingAdvisory) : route('planning_office.events.store') }}" method="POST" enctype="multipart/form-data" class="od-form">
                @csrf
                @isset($editingAdvisory)
                    @method('PUT')
                @endisset
                @if($errors->any())
                    <div class="od-alert od-alert--error" role="alert">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                        </svg>
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <fieldset class="od-audience">
                    <legend class="od-label">What would you like to add?</legend>
                    <div class="od-audience__options">
                        <label class="od-audience__option">
                            <input type="radio" name="entry_type" value="event" required {{ isset($editingAdvisory) ? '' : (old('entry_type', 'event') === 'event' ? 'checked' : '') }}>
                            <span><strong>Event</strong><small>A scheduled activity with a venue and time, shown on the calendar.</small></span>
                        </label>
                        <label class="od-audience__option">
                            <input type="radio" name="entry_type" value="advisory" {{ isset($editingAdvisory) || old('entry_type') === 'advisory' ? 'checked' : '' }}>
                            <span><strong>Advisory</strong><small>An official notice or memo shared with selected recipients; it will not appear as a calendar event.</small></span>
                        </label>
                    </div>
                </fieldset>

                <div id="planning-advisory-fields" hidden>
                    <div class="od-form-grid">
                        <label class="od-field">
                            <span class="od-label">Office Advisory No.</span>
                            <input type="text" name="office_advisory_no" value="{{ old('office_advisory_no', $editingAdvisory->office_advisory_no ?? '') }}" maxlength="255" class="od-input">
                        </label>
                        <label class="od-field">
                            <span class="od-label">Series</span>
                            <input type="text" name="series_text" value="{{ old('series_text', $editingAdvisory->series_text ?? '') }}" maxlength="255" class="od-input">
                        </label>
                    </div>
                    <div class="od-form-grid">
                        <label class="od-field">
                            <span class="od-label">Subject</span>
                            <input type="text" name="subject" value="{{ old('subject', $editingAdvisory->subject ?? '') }}" required class="od-input">
                        </label>
                        <label class="od-field">
                            <span class="od-label">Advisory Memo</span>
                            <input type="file" name="advisory_memo" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="od-file">
                            <span class="od-hint">Optional. PDF, JPG, JPEG, PNG, DOC, or DOCX; maximum 10 MB.</span>
                            @isset($editingAdvisory)
                                @if($editingAdvisory->memo_path)
                                    <span class="od-hint">Current memo: {{ $editingAdvisory->memo_original_name ?: basename($editingAdvisory->memo_path) }}</span>
                                @endif
                            @endisset
                        </label>
                    </div>
                    <div class="od-form-grid">
                        <label class="od-field">
                            <span class="od-label">Start Date</span>
                            <input type="date" name="start_date" value="{{ old('start_date', isset($editingAdvisory) ? $editingAdvisory->effectiveStartDate()->toDateString() : '') }}" required class="od-input">
                        </label>
                        <label class="od-field">
                            <span class="od-label">End Date</span>
                            <input type="date" name="end_date" value="{{ old('end_date', isset($editingAdvisory) ? $editingAdvisory->effectiveEndDate()->toDateString() : '') }}" required class="od-input">
                        </label>
                    </div>
                    <div class="od-form-grid">
                        <label class="od-field">
                            <span class="od-label">For (Offices/Officials)</span>
                            <textarea name="event_for" rows="3" maxlength="5000" class="od-input" placeholder="Separate offices or officials with semicolons">{{ old('event_for', $editingAdvisory->event_for ?? '') }}</textarea>
                        </label>
                        <label class="od-field">
                            <span class="od-label">Attention (Persons/Units)</span>
                            <textarea name="attention_to" rows="3" maxlength="5000" class="od-input" placeholder="Separate persons or units with semicolons">{{ old('attention_to', $editingAdvisory->attention_to ?? '') }}</textarea>
                        </label>
                    </div>
                </div>

                <div id="planning-event-fields">
            <div class="od-form-grid">
                <label class="od-field">
                    <span class="od-label">Event Title</span>
                    <input type="text" name="title" value="{{ old('title') }}" required class="od-input">
                </label>
                <label class="od-field">
                    <span class="od-label">Venue Name</span>
                    <input type="text" name="venue_name" value="{{ old('venue_name') }}" required autocomplete="off" list="planning-venue-options" class="od-input">
                    <datalist id="planning-venue-options">
                        @foreach($venueOptions as $venueOption)
                            <option value="{{ $venueOption }}"></option>
                        @endforeach
                    </datalist>
                </label>
            </div>

            <div class="od-form-grid">
                <label class="od-field">
                    <span class="od-label">For (Offices/Officials)</span>
                    <textarea name="event_for" rows="3" maxlength="5000" class="od-input" placeholder="Separate offices or officials with semicolons">{{ old('event_for') }}</textarea>
                </label>
                <label class="od-field">
                    <span class="od-label">Attention (Persons/Units)</span>
                    <textarea name="attention_to" rows="3" maxlength="5000" class="od-input" placeholder="Separate persons or units with semicolons">{{ old('attention_to') }}</textarea>
                </label>
            </div>

            <fieldset class="od-audience">
                <legend class="od-label">Who is this event for?</legend>
                <div class="od-audience__options">
                    <label class="od-audience__option">
                        <input type="radio" name="is_university_wide" value="0" {{ old('is_university_wide', '0') !== '1' ? 'checked' : '' }}>
                        <span><strong>Specific Campus Only</strong><small>Visible to offices in the selected campus.</small></span>
                    </label>
                    <label class="od-audience__option">
                        <input type="radio" name="is_university_wide" value="1" {{ old('is_university_wide') === '1' ? 'checked' : '' }}>
                        <span><strong>University Wide</strong><small>Visible to all university offices and campuses.</small></span>
                    </label>
                </div>
            </fieldset>

            <div class="od-form-grid">
                <label class="od-field" id="planning-campus-field">
                    <span class="od-label">Campus</span>
                    <select name="campus" id="planning-campus-select" required class="od-input">
                        <option value="">Select campus</option>
                        @foreach(\App\Models\User::CAMPUSES as $campus)
                            <option value="{{ $campus }}" {{ old('campus') === $campus ? 'selected' : '' }}>{{ $campus }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <div class="od-form-grid">
                <label class="od-field">
                    <span class="od-label">Start Date &amp; Time</span>
                    <input type="datetime-local" name="start_datetime" value="{{ old('start_datetime') }}" required class="od-input">
                </label>
                <label class="od-field">
                    <span class="od-label">End Date &amp; Time</span>
                    <input type="datetime-local" name="end_datetime" value="{{ old('end_datetime') }}" required class="od-input">
                </label>
            </div>

            <label class="od-field">
                <span class="od-label">Supporting Documents</span>
                <p class="od-hint">Optional files. Allowed: pdf, jpg, jpeg, png, doc, docx. Maximum size: 10 MB per file.</p>
                <input type="file" name="digital_documents[]" multiple class="od-file">
            </label>
                </div>

                <fieldset class="od-audience" data-notify-offices>
                    <legend class="od-label">Notify offices</legend>
                    <p class="od-hint">Advisories are published immediately to selected recipients. Events are shared with selected offices after Planning Office approval. Select at least one recipient for an advisory.</p>
                    <div class="od-audience__options">
                        <section class="od-audience__section" aria-label="Administrative Offices">
                            <h3 class="od-audience__section-title">Administrative Offices</h3>
                            @php($recipientIds = old('notify_offices', $selectedRecipientIds ?? []))
                            <label class="od-audience__option">
                                <input type="checkbox" data-notify-all="administrative">
                                <span><strong>All administrative offices</strong><small>Select every administrative office.</small></span>
                            </label>
                            <div class="od-audience__options">
                                @foreach($offices as $office)
                                    <label class="od-audience__option">
                                        <input type="checkbox" name="notify_offices[]" value="{{ $office->id }}" data-notify-office="administrative" {{ in_array((string) $office->id, array_map('strval', (array) $recipientIds), true) ? 'checked' : '' }}>
                                        <span><strong>{{ $office->name }}</strong><small>{{ $office->email }}</small></span>
                                    </label>
                                @endforeach
                            </div>
                        </section>
                        <section class="od-audience__section" aria-label="Suboffices">
                            <h3 class="od-audience__section-title">Suboffices</h3>
                            <label class="od-audience__option">
                                <input type="checkbox" data-notify-all="suboffices">
                                <span><strong>All suboffices</strong><small>Select every suboffice.</small></span>
                            </label>
                            <div class="od-audience__options">
                                @foreach($subOffices as $subOffice)
                                    <label class="od-audience__option">
                                        <input type="checkbox" name="notify_offices[]" value="{{ $subOffice->id }}" data-notify-office="suboffices" {{ in_array((string) $subOffice->id, array_map('strval', (array) $recipientIds), true) ? 'checked' : '' }}>
                                        <span><strong>{{ $subOffice->name }}</strong><small>{{ $subOffice->email }} · {{ $subOffice->parentOffice->name }}</small></span>
                                    </label>
                                @endforeach
                            </div>
                        </section>
                    </div>
                </fieldset>

                <div class="od-submit-row">
                    <button type="submit" class="od-btn od-btn--primary" id="planning-entry-submit">{{ isset($editingAdvisory) ? 'Update Advisory' : 'Add Event' }}</button>
                </div>
            </form>
        </section>
    @endif
@endsection

@push('scripts')
@unless(session()->has('event_added') || session()->has('advisory_added'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    var entryTypeRadios = document.querySelectorAll('input[name="entry_type"]');
    var entryPanels = {
        event: document.getElementById('planning-event-fields'),
        advisory: document.getElementById('planning-advisory-fields')
    };
    var submitButton = document.getElementById('planning-entry-submit');

    function updateEntryType() {
        var entryType = Array.from(entryTypeRadios).find(function (radio) {
            return radio.checked;
        });
        var selectedType = entryType ? entryType.value : 'event';

        Object.keys(entryPanels).forEach(function (type) {
            var panel = entryPanels[type];
            var isActive = type === selectedType;
            panel.hidden = !isActive;
            panel.querySelectorAll('input, select, textarea, button').forEach(function (field) {
                field.disabled = !isActive;
            });
        });
        submitButton.textContent = selectedType === 'advisory'
            ? {{ isset($editingAdvisory) ? "'Update Advisory'" : "'Save Advisory'" }}
            : 'Add Event';
    }

    var campusField = document.getElementById('planning-campus-field');
    var campusSelect = document.getElementById('planning-campus-select');
    var radios = document.querySelectorAll('input[name="is_university_wide"]');

    document.querySelectorAll('[data-notify-offices]').forEach(function (group) {
        group.querySelectorAll('[data-notify-all]').forEach(function (selectAll) {
            var category = selectAll.getAttribute('data-notify-all');
            var officeCheckboxes = Array.from(group.querySelectorAll('[data-notify-office="' + category + '"]'));

            function updateSelectAll() {
                selectAll.checked = officeCheckboxes.length > 0
                    && officeCheckboxes.every(function (checkbox) { return checkbox.checked; });
                selectAll.disabled = officeCheckboxes.length === 0;
            }

            selectAll.addEventListener('change', function () {
                officeCheckboxes.forEach(function (checkbox) {
                    checkbox.checked = selectAll.checked;
                });
            });
            officeCheckboxes.forEach(function (checkbox) {
                checkbox.addEventListener('change', updateSelectAll);
            });
            updateSelectAll();
        });
    });

    function updateCampus() {
        var selectedEntryType = Array.from(entryTypeRadios).find(function (radio) {
            return radio.checked;
        });
        var isEvent = !selectedEntryType || selectedEntryType.value === 'event';
        var universityWide = isEvent && Array.from(radios).some(function (radio) {
            return radio.checked && radio.value === '1';
        });
        campusField.classList.toggle('hidden', !isEvent || universityWide);
        campusSelect.disabled = !isEvent || universityWide;
        campusSelect.required = isEvent && !universityWide;
    }

    radios.forEach(function (radio) { radio.addEventListener('change', updateCampus); });
    entryTypeRadios.forEach(function (radio) {
        radio.addEventListener('change', function () {
            updateEntryType();
            updateCampus();
        });
    });
    updateEntryType();
    updateCampus();
});
</script>
@endunless
@endpush
