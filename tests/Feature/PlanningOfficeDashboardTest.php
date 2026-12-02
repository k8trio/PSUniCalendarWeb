<?php

use App\Models\ActivityLog;
use App\Models\EventRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoOfficeEventsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function dashboardEvent(array $attributes = []): EventRequest
{
    $start = $attributes['start_datetime'] ?? now()->addDays(3)->setTime(9, 0);

    return EventRequest::create(array_merge([
        'name' => 'Office of Student Affairs',
        'email' => 'osa@psu.local',
        'title' => 'Sample event',
        'venue_name' => 'Main Hall',
        'campus' => 'Lingayen Campus',
        'start_datetime' => $start,
        'end_datetime' => $start->copy()->addHours(2),
        'status' => 'approved',
    ], $attributes));
}

beforeEach(function () {
    $this->planning = User::factory()->create(['role' => 'planning_office', 'email' => 'planning@psu.local']);
});

test('planning office can add an approved event directly', function () {
    Storage::fake('public');

    $response = $this->actingAs($this->planning)
        ->get(route('planning_office.add-event'));

    $response->assertOk()
        ->assertSee('Add Event')
        ->assertSee('Planning Office entries are approved immediately.')
        ->assertSee('All administrative offices')
        ->assertDontSee('<textarea name="description"', false);

    $start = now()->addDays(5)->setTime(9, 0);
    $end = $start->copy()->addDay()->setTime(17, 0);

    $this->followingRedirects()->post(route('planning_office.events.store'), [
        'title' => 'Planning Office Forum',
        'venue_name' => 'University Convention Hall',
        'event_for' => 'University offices',
        'attention_to' => 'Campus officials',
        'is_university_wide' => '1',
        'start_datetime' => $start->format('Y-m-d\TH:i'),
        'end_datetime' => $end->format('Y-m-d\TH:i'),
    ])
        ->assertOk()
        ->assertSee('Event added successfully')
        ->assertSee('Planning Office Forum')
        ->assertSee('Add another event')
        ->assertSee('Done')
        ->assertDontSee('name="title"', false);

    $event = EventRequest::where('title', 'Planning Office Forum')->firstOrFail();
    expect($event->status)->toBe('approved')
        ->and($event->campus)->toBe('All Campus')
        ->and($event->is_university_wide)->toBeTrue()
        ->and($event->email)->toBe($this->planning->email)
        ->and($event->name)->toBe($this->planning->name);

    $this->get(route('planning_office.add-event'))
        ->assertOk()
        ->assertSee('name="title"', false);

    $this->get(route('planning_office.dashboard'))
        ->assertOk()
        ->assertSee('Planning Office Forum')
        ->assertSee($start->toJSON(), false)
        ->assertSee($end->toJSON(), false)
        ->assertSee('js/event-calendar.js?v=' . filemtime(public_path('js/event-calendar.js')), false);
});

test('planning office can add an event to selected offices calendars and notify them', function () {
    $recipient = User::factory()->create([
        'name' => 'ICTMO',
        'role' => 'office',
        'campus' => 'Alaminos Campus',
    ]);

    $start = now()->addDays(6)->setTime(9, 0);
    $this->actingAs($this->planning)->post(route('planning_office.events.store'), [
        'title' => 'ICTMO Calendar Notice',
        'venue_name' => 'Lingayen Hall',
        'campus' => 'Lingayen Campus',
        'is_university_wide' => '0',
        'notify_offices' => [$recipient->id],
        'start_datetime' => $start->format('Y-m-d\TH:i'),
        'end_datetime' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
    ])->assertRedirect(route('planning_office.add-event'));

    $event = EventRequest::where('title', 'ICTMO Calendar Notice')->firstOrFail();
    expect($event->email)->toBe($this->planning->email)
        ->and($event->recipients()->pluck('users.id')->all())->toBe([$recipient->id]);

    $officeResponse = $this->actingAs($recipient)->get('/office')->assertOk();
    expect($officeResponse->viewData('events')->pluck('title')->all())->toContain('ICTMO Calendar Notice')
        ->and($officeResponse->viewData('unreadNotifications')->pluck('title')->all())->toContain('ICTMO Calendar Notice')
        ->and($officeResponse->viewData('allNotifications')->first()->kind)->toBe('added');

    $this->actingAs($this->planning)->get(route('planning_office.dashboard'))
        ->assertOk()
        ->assertSee('ICTMO Calendar Notice');
});

test('planning office can select a parent office suboffice as an event recipient', function () {
    $parentOffice = User::factory()->create([
        'name' => 'Office of the President',
        'email' => 'op@psu.local',
        'role' => 'office',
    ]);
    $subOffice = User::factory()->create([
        'name' => 'Presidential Management and Liaison Office',
        'email' => 'pmlo@psu.local',
        'role' => 'office_viewer',
        'parent_office_id' => $parentOffice->id,
    ]);
    $otherParentOffice = User::factory()->create([
        'name' => 'Office of the Vice President for Research',
        'role' => 'office',
    ]);
    $otherSubOffice = User::factory()->create([
        'name' => 'Research and Development Office',
        'role' => 'office_viewer',
        'parent_office_id' => $otherParentOffice->id,
    ]);

    $this->actingAs($this->planning)
        ->get(route('planning_office.add-event'))
        ->assertOk()
        ->assertSee($parentOffice->name)
        ->assertSee($subOffice->name)
        ->assertSee($otherSubOffice->name)
        ->assertSee('Administrative Offices')
        ->assertSee('Suboffices')
        ->assertSee('All administrative offices')
        ->assertSee('All suboffices')
        ->assertSee('data-notify-all="administrative"', false)
        ->assertSee('data-notify-all="suboffices"', false)
        ->assertSee('name="notify_offices[]" value="' . $subOffice->id . '"', false);

    $start = now()->addDays(6)->setTime(9, 0);
    $this->post(route('planning_office.events.store'), [
        'title' => 'PMLO Calendar Notice',
        'venue_name' => 'Lingayen Hall',
        'campus' => 'Lingayen Campus',
        'is_university_wide' => '0',
        'notify_offices' => [$subOffice->id],
        'start_datetime' => $start->format('Y-m-d\TH:i'),
        'end_datetime' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
    ])->assertRedirect(route('planning_office.add-event'));

    $event = EventRequest::where('title', 'PMLO Calendar Notice')->firstOrFail();
    expect($event->recipients()->pluck('users.id')->all())->toBe([$subOffice->id]);
});

test('office event recipients are notified and see the event only after approval', function () {
    $presidentOffice = User::factory()->create([
        'name' => 'Office of the President',
        'role' => 'office',
        'campus' => User::UNIVERSITY_OFFICES,
    ]);
    $recipient = User::factory()->create([
        'name' => 'ICTMO',
        'role' => 'office',
        'campus' => 'Alaminos Campus',
    ]);
    $start = now()->addDays(7)->setTime(9, 0);

    $this->actingAs($presidentOffice)->post(route('office.request'), [
        'title' => 'President ICTMO Coordination',
        'venue_name' => 'Lingayen Hall',
        'campus' => 'Lingayen Campus',
        'is_university_wide' => '0',
        'notify_offices' => [$recipient->id],
        'start_datetime' => $start->format('Y-m-d\TH:i'),
        'end_datetime' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
    ])->assertRedirect(route('office.request-status'));

    $event = EventRequest::where('title', 'President ICTMO Coordination')->firstOrFail();
    expect($event->status)->toBe('pending')
        ->and($event->recipients()->pluck('users.id')->all())->toBe([$recipient->id]);

    $beforeApproval = $this->actingAs($recipient)->get('/office')->assertOk();
    expect($beforeApproval->viewData('events')->pluck('title')->all())->not->toContain('President ICTMO Coordination')
        ->and($beforeApproval->viewData('allNotifications')->pluck('title')->all())->not->toContain('President ICTMO Coordination');

    $this->actingAs($this->planning)
        ->post(route('planning_office.approve', $event))
        ->assertRedirect();

    $afterApproval = $this->actingAs($recipient)->get('/office')->assertOk();
    expect($afterApproval->viewData('events')->pluck('title')->all())->toContain('President ICTMO Coordination')
        ->and($afterApproval->viewData('unreadNotifications')->pluck('title')->all())->toContain('President ICTMO Coordination');

    $this->post(route('office.notifications.read'))->assertRedirect();
    expect($event->recipients()->first()->pivot->read_at)->not->toBeNull();

    $this->actingAs($this->planning)->get(route('planning_office.dashboard'))
        ->assertOk()
        ->assertSee('President ICTMO Coordination');
});

test('planning office search finds offices and event details', function () {
    $office = User::factory()->create([
        'name' => 'Office of the President',
        'email' => 'op@psu.local',
        'role' => 'office',
        'campus' => User::UNIVERSITY_OFFICES,
    ]);
    dashboardEvent([
        'name' => 'Alex Event Organizer',
        'email' => $office->email,
        'title' => 'Planning Symposium',
        'venue_name' => 'Innovation Hall',
    ]);

    $this->actingAs($this->planning)->get('/planning-office/search?q=President')
        ->assertOk()
        ->assertSee('Back to dashboard')
        ->assertSee('Office of the President')
        ->assertSee('Planning Symposium');

    $this->get('/planning-office/search?q=Alex+Event+Organizer')
        ->assertOk()
        ->assertSee('Planning Symposium')
        ->assertSee('Innovation Hall')
        ->assertSee('Alex Event Organizer');

    $this->get('/planning-office/search?q=Planning+Symposium')
        ->assertOk()
        ->assertSee('Planning Symposium')
        ->assertSee(route('planning_office.events.show', ['event' => EventRequest::where('title', 'Planning Symposium')->first(), 'q' => 'Planning Symposium']), false);

    $this->get('/planning-office/search?q=Innovation+Hall')
        ->assertOk()
        ->assertSee('Planning Symposium')
        ->assertSee('Innovation Hall');
});

test('planning office can open searched event details and view its submitted memo', function () {
    Storage::fake('public');
    Storage::disk('public')->put('event-documents/planning-memo.pdf', 'memo file contents');
    $event = dashboardEvent([
        'name' => 'Alex Event Organizer',
        'email' => 'op@psu.local',
        'title' => 'Student Council Forum',
        'venue_name' => 'Innovation Hall',
        'campus' => 'Lingayen Campus',
        'event_for' => 'Student Council',
        'attention_to' => 'University Officials',
        'description' => 'Annual coordination forum.',
        'digital_documents' => ['event-documents/planning-memo.pdf'],
    ]);

    $this->actingAs($this->planning)
        ->get('/planning-office/search?q=Student+Council')
        ->assertOk()
        ->assertSee('Student Council Forum')
        ->assertSee(route('planning_office.events.show', ['event' => $event, 'q' => 'Student Council']), false);

    $this->get(route('planning_office.events.show', ['event' => $event, 'q' => 'Student Council']))
        ->assertOk()
        ->assertSee('Annual coordination forum.')
        ->assertSee('Student Council')
        ->assertSee('University Officials')
        ->assertSee('Memo attachment')
        ->assertSee('Advisory Memo')
        ->assertSee('Back to search results');

    $documentResponse = $this->get(route('planning_office.events.documents.show', ['event' => $event, 'documentIndex' => 1]))
        ->assertOk();
    expect($documentResponse->headers->get('content-disposition'))
        ->toContain('inline')
        ->toContain('planning-memo.pdf');
    Storage::disk('public')->assertExists('event-documents/planning-memo.pdf');
});

test('planning office notifications include a back-to-dashboard link', function () {
    $this->actingAs($this->planning)->get('/planning-office/notifications')
        ->assertOk()
        ->assertSee('Back to dashboard');
});

test('planning office search shows one generic message when there are no results', function () {
    $this->actingAs($this->planning)->get('/planning-office/search?q=NoMatchingResult123')
        ->assertOk()
        ->assertSee('No results found.')
        ->assertDontSee('No offices match this search.')
        ->assertDontSee('No events match this search.')
        ->assertDontSee('<h2 class="od-card__title">Offices</h2>', false)
        ->assertDontSee('<h2 class="od-card__title">Events</h2>', false);
});

test('planning office can download a detailed PDF report for all offices', function () {
    Storage::fake('public');
    Storage::disk('public')->put('event-documents/signed-memo.pdf', 'signed memo');

    $office = User::factory()->create([
        'name' => 'Office of Student Affairs',
        'email' => 'osa-report@psu.local',
        'role' => 'office',
    ]);
    dashboardEvent([
        'name' => $office->name,
        'email' => $office->email,
        'title' => 'Student Leadership Forum',
        'event_for' => 'Student leaders',
        'attention_to' => 'Campus directors',
        'description' => 'Annual leadership forum.',
        'digital_documents' => ['event-documents/signed-memo.pdf'],
    ]);

    $preview = $this->actingAs($this->planning)
        ->get(route('planning_office.reports.events.preview', ['office' => $office->id]));
    $preview->assertOk()
        ->assertSee('Office Event Detailed Report')
        ->assertSee('Office of Student Affairs')
        ->assertSee('Student Leadership Forum')
        ->assertSee('Event title')
        ->assertSee('Venue')
        ->assertSee('Submitted by')
        ->assertSee('Office of Student Affairs')
        ->assertSee('Memo')
        ->assertSee('Attached memo')
        ->assertSee('Event date')
        ->assertDontSee('<dt>Start</dt>', false)
        ->assertDontSee('<dt>End</dt>', false)
        ->assertDontSee('Monday,')
        ->assertDontSee('9:00 AM')
        ->assertDontSee('Event scope')
        ->assertDontSee('Annual leadership forum.')
        ->assertDontSee('Supporting documents')
        ->assertDontSee($office->email)
        ->assertSee('report-download-button')
        ->assertSee(route('planning_office.reports.events', ['offices' => [$office->id]]));

    $response = $this->actingAs($this->planning)->get(route('planning_office.reports.events'));

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $pdf = $response->getContent();
    expect($response->headers->get('content-disposition'))
        ->toMatch('/^attachment; filename=planning-office-event-report-\d{8}-\d{6}\.pdf$/')
        ->and(substr($pdf, 0, 5))->toBe('%PDF-')
        ->and($pdf)->toContain('OldEnglishTextMT')
        ->and($pdf)->toContain('TimesNewRomanPSMT')
        ->and(strlen($pdf))->toBeLessThan(1_000_000);

    $reportEvent = dashboardEvent([
        'name' => $office->name,
        'email' => $office->email,
        'title' => 'Student Leadership Forum',
        'event_for' => 'Student leaders',
        'attention_to' => 'Campus directors',
        'description' => 'Annual leadership forum.',
        'digital_documents' => ['event-documents/signed-memo.pdf'],
    ])->setAttribute('report_office_name', $office->name);

    $html = view('reports.event-requests', [
        'reportTitle' => 'Office Event Detailed Report',
        'officeName' => null,
        'templateFonts' => app(\App\Services\ReportTemplateFonts::class)->forPdf(),
        'events' => collect([$reportEvent]),
        'includeOfficeColumn' => true,
        'showPostEndDetails' => false,
        'advisoryDocumentRouteName' => 'planning_office.events.documents.show',
    ])->render();
    $advisoryUrl = route('planning_office.events.documents.show', [
        'event' => $reportEvent,
        'documentIndex' => 1,
    ]);

    preg_match('/<thead>(.*?)<\/thead>/s', $html, $header);
    $headerColumns = ['Event No.', 'Date', 'Subject', 'Advisory'];
    $headerPositions = array_map(fn ($column) => strpos($header[1] ?? '', $column), $headerColumns);
    $sortedHeaderPositions = $headerPositions;
    sort($sortedHeaderPositions);

    expect($headerPositions)->toBe($sortedHeaderPositions)
        ->and($headerPositions)->not->toContain(false)
        ->and($html)->toContain('Student Leadership Forum')
        ->and($html)->toContain('Submitted by Office of Student Affairs')
        ->and($html)->toContain('Main Hall')
        ->and($html)->toContain('href="' . $advisoryUrl . '"')
        ->and($html)->toContain('View advisory memo')
        ->and($html)->toContain('November')
        ->and($html)->not->toContain('Monday,')
        ->and($html)->not->toContain('9:00 AM')
        ->and($html)->not->toContain('<th>Start</th>')
        ->and($html)->not->toContain('<th>End</th>')
        ->and($html)->not->toContain('<th>Office</th>')
        ->and($html)->not->toContain('<th>Event scope</th>')
        ->and($html)->not->toContain('Annual leadership forum.')
        ->and($html)->not->toContain($office->email);
});

test('planning office report shows no advisory when the event has no attachment', function () {
    $html = view('reports.event-requests', [
        'reportTitle' => 'Office Event Detailed Report',
        'officeName' => null,
        'templateFonts' => app(\App\Services\ReportTemplateFonts::class)->forPdf(),
        'events' => collect([dashboardEvent([
            'title' => 'No memo event',
            'digital_documents' => [],
        ])->setAttribute('report_office_name', 'Office of Student Affairs')]),
        'includeOfficeColumn' => true,
        'showPostEndDetails' => false,
    ])->render();

    expect($html)->toContain('<th style="width: 25%">Advisory</th>')
        ->and($html)->toContain('None attached')
        ->and($html)->not->toContain('Advisory memo');
});

test('planning office detailed report links image advisory attachments', function () {
    Storage::fake('public');
    $memoPath = 'event-documents/advisory-photo.png';
    Storage::disk('public')->put($memoPath, file_get_contents(public_path('images/psu-logo.png')));

    $office = User::factory()->create([
        'name' => 'Office of Student Affairs',
        'email' => 'osa-advisory-photo@psu.local',
        'role' => 'office',
    ]);
    $event = dashboardEvent([
        'name' => $office->name,
        'email' => $office->email,
        'title' => 'Event with advisory photo',
        'digital_documents' => [$memoPath],
    ])->setAttribute('report_office_name', $office->name);

    $html = view('reports.event-requests', [
        'reportTitle' => 'Office Event Detailed Report',
        'officeName' => null,
        'templateFonts' => app(\App\Services\ReportTemplateFonts::class)->forPdf(),
        'events' => collect([$event]),
        'includeOfficeColumn' => true,
        'showPostEndDetails' => false,
        'advisoryDocumentRouteName' => 'planning_office.events.documents.show',
    ])->render();
    $advisoryUrl = route('planning_office.events.documents.show', [
        'event' => $event,
        'documentIndex' => 1,
    ]);

    expect($html)->toContain('href="' . $advisoryUrl . '"')
        ->and($html)->toContain('View advisory memo')
        ->and($html)->not->toContain('advisory-image');

    $response = $this->actingAs($this->planning)->get(route('planning_office.reports.events'));
    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(substr($response->getContent(), 0, 5))->toBe('%PDF-')
        ->and($response->getContent())->toContain($advisoryUrl);
});

test('planning office detailed report can filter by office before download', function () {
    $office = User::factory()->create([
        'name' => 'Office of Student Affairs',
        'email' => 'osa-filter@psu.local',
        'role' => 'office',
    ]);
    $otherOffice = User::factory()->create([
        'name' => 'Office of the President',
        'email' => 'op-filter@psu.local',
        'role' => 'office',
    ]);
    $excludedOffice = User::factory()->create([
        'name' => 'Office of Research',
        'email' => 'research-filter@psu.local',
        'role' => 'office',
    ]);

    dashboardEvent([
        'email' => $office->email,
        'name' => $office->name,
        'title' => 'November 2026 selected event',
        'start_datetime' => Carbon::parse('2026-11-12 09:00:00'),
    ]);
    dashboardEvent([
        'email' => $otherOffice->email,
        'name' => $otherOffice->name,
        'title' => 'November 2026 other office event',
        'start_datetime' => Carbon::parse('2026-11-13 09:00:00'),
    ]);
    dashboardEvent([
        'email' => $excludedOffice->email,
        'name' => $excludedOffice->name,
        'title' => 'November 2026 excluded office event',
        'start_datetime' => Carbon::parse('2026-11-14 09:00:00'),
    ]);
    dashboardEvent([
        'email' => $office->email,
        'name' => $office->name,
        'title' => 'November 2025 other year event',
        'start_datetime' => Carbon::parse('2025-11-12 09:00:00'),
    ]);

    $filters = ['offices' => [$office->id, $otherOffice->id]];
    $downloadFilters = ['offices' => [$office->id, $otherOffice->id]];
    $preview = $this->actingAs($this->planning)
        ->get(route('planning_office.reports.events.preview', $filters));
    $preview->assertOk()
        ->assertSee('November 2026 selected event')
        ->assertSee('November 2026 other office event')
        ->assertSee('November 2025 other year event')
        ->assertDontSee('November 2026 excluded office event')
        ->assertSee('2 offices selected')
        ->assertSee(route('planning_office.reports.events', $downloadFilters))
        ->assertDontSee('name="year"', false)
        ->assertDontSee('name="month"', false)
        ->assertSee('Select all');

    $pdf = $this->actingAs($this->planning)
        ->get(route('planning_office.reports.events', $downloadFilters));
    $pdf->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect(substr($pdf->getContent(), 0, 5))->toBe('%PDF-');
});

test('planning office detailed report lists campus offices at the end and filters their events', function () {
    $campusOffices = collect();
    foreach (User::MAIN_CAMPUSES as $campus) {
        $office = User::factory()->create([
            'name' => 'PSU ' . str_replace(' Campus', '', $campus),
            'email' => strtolower(str_replace(' ', '-', $campus)) . '@psu.local',
            'role' => 'office',
            'campus' => $campus,
        ]);
        $campusOffices->push($office);
        dashboardEvent([
            'name' => $office->name,
            'email' => $office->email,
            'title' => 'Event from ' . $campus,
        ]);
    }

    $selectableOffice = User::factory()->create([
        'name' => 'Office of Student Affairs',
        'email' => 'osa-campus-filter@psu.local',
        'role' => 'office',
        'campus' => User::UNIVERSITY_OFFICES,
    ]);

    $response = $this->actingAs($this->planning)
        ->get(route('planning_office.reports.events.preview'))
        ->assertOk()
        ->assertSee($selectableOffice->name)
        ->assertSee('Event from Alaminos Campus')
        ->assertSee('Event from Binmaley Campus')
        ->assertSee('Event from Lingayen Campus');
    preg_match('/<div class="report-filters__checks">(.*?)<\/div>/s', $response->getContent(), $officeChecklist);
    expect($officeChecklist[0])
        ->not->toContain('All offices')
        ->not->toContain('Other offices');
    $response->assertSee('Download PDF')
        ->assertSee('Back to dashboard');

    $checkboxOrder = [];
    foreach ($campusOffices as $office) {
        $checkbox = 'value="' . $office->id . '"';
        expect($officeChecklist[0])->toContain($checkbox);
        $checkboxOrder[] = strpos($officeChecklist[0], $checkbox);

        $filtered = $this->get(route('planning_office.reports.events.preview', ['office' => $office->id]))
            ->assertOk()
            ->assertSee('Event from ' . $office->campus);

        foreach ($campusOffices->where('id', '!=', $office->id) as $otherCampusOffice) {
            $filtered->assertDontSee('Event from ' . $otherCampusOffice->campus);
        }
    }

    expect($checkboxOrder)->toBe(array_values($checkboxOrder));
    $universityOfficeCheckbox = strpos(
        $officeChecklist[0],
        'value="' . $selectableOffice->id . '"'
    );
    expect($universityOfficeCheckbox)->toBeLessThan($checkboxOrder[0])
        ->and($checkboxOrder[0])->toBeLessThan($checkboxOrder[1])
        ->and($checkboxOrder[1])->toBeLessThan($checkboxOrder[2]);
});

test('detailed report includes unassigned events in all offices without an other offices option', function () {
    dashboardEvent([
        'email' => 'unlisted@psu.local',
        'title' => 'Unassigned office event',
    ]);

    $this->actingAs($this->planning)
        ->get(route('planning_office.reports.events.preview'))
        ->assertOk()
        ->assertSee('Unassigned office event')
        ->assertDontSee('Other offices');

    $this->get(route('planning_office.reports.events.preview', ['office' => 'other']))
        ->assertSessionHasErrors('office');

    $this->get(route('planning_office.reports.events.preview', ['filter_applied' => 1]))
        ->assertOk()
        ->assertSee('Select one or more offices, or click Select all.')
        ->assertDontSee('report-download-button')
        ->assertDontSee('Unassigned office event');
});

test('office account details show approved events scheduled in the academic year', function () {
    $this->travelTo(Carbon::parse('2026-10-27 12:00:00'));
    $office = User::factory()->create([
        'name' => 'Office of the President',
        'email' => 'op@psu.local',
        'role' => 'office',
        'campus' => User::UNIVERSITY_OFFICES,
    ]);

    dashboardEvent([
        'email' => $office->email,
        'title' => 'Academic Year Approved Event',
        'start_datetime' => Carbon::parse('2027-05-28 10:00:00'),
    ]);
    dashboardEvent([
        'email' => $office->email,
        'title' => 'Outside Academic Year Approved Event',
        'start_datetime' => Carbon::parse('2027-05-29 10:00:00'),
    ]);

    $response = $this->actingAs($this->planning)
        ->get("/planning-office/offices/{$office->id}")
        ->assertOk()
        ->assertSee('Events · Academic Year 2026-2027')
        ->assertSee('Academic Year Approved Event');
    preg_match('/<section class="od-card po-academic-year-events">(.*?)<\/section>/s', $response->getContent(), $academicYearSection);
    expect($academicYearSection[1] ?? '')->not->toContain('od-badge--approved');

    expect($response->viewData('approvedAcademicYearEvents')->pluck('title')->all())
        ->toBe(['Academic Year Approved Event']);
});

test('dashboard groups event totals by submitting university office', function () {
    dashboardEvent(['title' => 'Lingayen Intrams', 'email' => 'op@psu.local']);
    dashboardEvent(['title' => 'University Meet', 'email' => 'op@psu.local', 'is_university_wide' => true, 'venue_name' => 'Plaza']);
    dashboardEvent(['title' => 'Finished Seminar', 'email' => 'ovprei@psu.local', 'start_datetime' => now()->subDays(5)->setTime(9, 0)]);
    dashboardEvent(['title' => 'Alaminos Request', 'email' => 'ovpaass@psu.local', 'campus' => 'Alaminos Campus', 'venue_name' => 'Alaminos Gym', 'status' => 'pending']);

    $response = $this->actingAs($this->planning)->get('/planning-office')->assertOk()
        ->assertSee('Planning Office Dashboard')
        ->assertSee('Alaminos Request')
        ->assertSee('Campus-specific')
        ->assertSee('Events by office')
        ->assertDontSee('SDG');

    $response->assertSee('function officeAcronym(name)')
        ->assertSee('label: officeAcronym(name)')
        ->assertSee('return officeAcronym(this.getLabelForValue(value))')
        ->assertSee('charts.trends.series[name].some')
        ->assertDontSee('Scheduling conflict overview')
        ->assertDontSee('Scheduling Conflicts');

    expect($response->viewData('charts'))->not->toHaveKey('byCategory');

    $summary = $response->viewData('summary');
    expect($summary['total'])->toBe(3)
        ->and($summary['upcoming'])->toBe(2)
        ->and($summary['completed'])->toBe(1)
        ->and($summary['pending'])->toBe(1);

    $byOffice = array_combine($response->viewData('charts')['byOffice']['labels'], $response->viewData('charts')['byOffice']['values']);
    expect($byOffice['OFFICE OF THE PRESIDENT (OP)'])->toBe(2)
        ->and($byOffice['OFFICE OF THE VICE PRESIDENT FOR RESEARCH, EXTENSION, AND INNOVATION (OVPREI)'])->toBe(1)
        ->and(array_sum($byOffice))->toBe(3);
});

test('overview breaks the numbers down by university office', function () {
    dashboardEvent(['title' => 'Lingayen Intrams', 'email' => 'op@psu.local']);
    dashboardEvent(['title' => 'University Meet', 'email' => 'op@psu.local', 'is_university_wide' => true, 'venue_name' => 'Plaza']);
    dashboardEvent(['title' => 'Alaminos Request', 'email' => 'ovpaass@psu.local', 'campus' => 'Alaminos Campus', 'venue_name' => 'Alaminos Gym', 'status' => 'pending']);

    $response = $this->actingAs($this->planning)->get('/planning-office')->assertOk()
        ->assertSee('Show by office')
        ->assertDontSee('Apply filters');

    $offices = $response->viewData('officeSummaries');
    expect($offices->keys()->all())->toBe(array_values(User::PLANNING_OFFICE_ACCOUNT_LABELS))
        ->and($offices['OFFICE OF THE PRESIDENT (OP)']['total'])->toBe(2)
        ->and($offices['OFFICE OF THE VICE PRESIDENT FOR ACADEMICS AND STUDENT SERVICES (OVPASS)']['pending'])->toBe(1)
        ->and($offices['OFFICE OF THE VICE PRESIDENT FOR QUALITY ASSURANCE (OVPQA)']['total'])->toBe(0)
        ->and($offices->sum('total'))->toBe($response->viewData('summary')['total']);
});

test('overview totals include only events in the current academic year', function () {
    $this->travelTo(Carbon::parse('2026-10-27 12:00:00'));

    dashboardEvent(['title' => 'Academic year start', 'start_datetime' => Carbon::parse('2026-08-10 09:00:00')]);
    dashboardEvent(['title' => 'Academic year end', 'start_datetime' => Carbon::parse('2027-05-28 10:00:00')]);
    dashboardEvent(['title' => 'Before academic year', 'start_datetime' => Carbon::parse('2026-08-09 09:00:00')]);
    dashboardEvent(['title' => 'After academic year', 'start_datetime' => Carbon::parse('2027-05-29 09:00:00')]);
    dashboardEvent(['title' => 'Academic year pending', 'status' => 'pending', 'start_datetime' => Carbon::parse('2027-05-27 09:00:00')]);
    dashboardEvent(['title' => 'Outside academic year pending', 'status' => 'pending', 'start_datetime' => Carbon::parse('2027-05-29 11:00:00')]);

    $response = $this->actingAs($this->planning)->get('/planning-office')->assertOk();

    expect($response->viewData('academicYear')['label'])->toBe('2026-2027')
        ->and($response->viewData('summary')['total'])->toBe(2)
        ->and($response->viewData('summary')['upcoming'])->toBe(1)
        ->and($response->viewData('summary')['completed'])->toBe(1)
        ->and($response->viewData('summary')['pending'])->toBe(1)
        ->and($response->viewData('officeSummaries')->sum('total'))->toBe(2);

    $response->assertSee('Academic Year 2026-2027')
        ->assertSee('Aug 10, 2026')
        ->assertSee('May 28, 2027');
});

test('planning office archive lists the three most recent completed academic years', function () {
    $this->travelTo(Carbon::parse('2026-10-27 12:00:00'));

    $oldestArchived = dashboardEvent([
        'title' => 'Oldest archived event',
        'email' => 'ovpaass@psu.local',
        'start_datetime' => Carbon::parse('2023-09-10 09:00:00'),
    ]);
    $previousYear = dashboardEvent([
        'title' => 'Previous year approved event',
        'email' => 'ovprei@psu.local',
        'start_datetime' => Carbon::parse('2024-09-10 09:00:00'),
    ]);
    dashboardEvent([
        'title' => 'Previous year rejected event',
        'start_datetime' => Carbon::parse('2024-09-11 09:00:00'),
        'status' => 'rejected',
    ]);
    $latestArchived = dashboardEvent([
        'title' => 'Latest archived event',
        'email' => 'op@psu.local',
        'start_datetime' => Carbon::parse('2025-09-10 09:00:00'),
    ]);
    dashboardEvent([
        'title' => 'Current academic year event',
        'start_datetime' => Carbon::parse('2026-09-10 09:00:00'),
    ]);
    dashboardEvent([
        'title' => 'Outside academic year',
        'start_datetime' => Carbon::parse('2025-07-10 09:00:00'),
    ]);
    $septemberConflict = ActivityLog::record('planning@psu.local', 'conflict_resolved', 'Resolved September conflict');
    $septemberConflict->forceFill(['created_at' => Carbon::parse('2024-09-15 12:00:00')])->save();
    $mayConflict = ActivityLog::record('planning@psu.local', 'conflict_resolved', 'Resolved May conflict');
    $mayConflict->forceFill(['created_at' => Carbon::parse('2025-05-15 12:00:00')])->save();
    $outsideYearConflict = ActivityLog::record('planning@psu.local', 'conflict_resolved', 'Outside archive year');
    $outsideYearConflict->forceFill(['created_at' => Carbon::parse('2025-06-15 12:00:00')])->save();

    $response = $this->actingAs($this->planning)->get('/planning-office/archive')->assertOk();
    $academicYears = $response->viewData('academicYears');

    expect($academicYears->pluck('label')->all())->toBe(['2025-2026', '2024-2025', '2023-2024'])
        ->and($response->viewData('selectedYear')['label'])->toBe('2025-2026')
        ->and($response->viewData('events')->pluck('id')->all())->toBe([$latestArchived->id])
        ->and($response->viewData('analytics')['total'])->toBe(1)
        ->and($response->viewData('analytics')['campusSpecific'])->toBe(1)
        ->and($response->viewData('analytics')['offices']['OFFICE OF THE PRESIDENT (OP)'])->toBe(1)
        ->and($response->viewData('analytics')['offices']['OFFICE OF THE VICE PRESIDENT FOR RESEARCH, EXTENSION, AND INNOVATION (OVPREI)'])->toBe(0);

    $response->assertSee('archive-office-chart')
        ->assertSee('archive-monthly-chart')
        ->assertSee('archive-scope-chart')
        ->assertSee('Approved events by office')
        ->assertSee('September 2025')
        ->assertDontSee('Submitting office');
    $previousYearResponse = $this->get('/planning-office/archive?year=2024-2025')
        ->assertOk()
        ->assertSee('Previous year approved event')
        ->assertSee('September 2024')
        ->assertDontSee('Previous year rejected event')
        ->assertDontSee('Current academic year event');

    expect($previousYearResponse->viewData('events')->pluck('id')->all())->toBe([$previousYear->id])
        ->and($previousYearResponse->viewData('analytics')['offices']['OFFICE OF THE VICE PRESIDENT FOR RESEARCH, EXTENSION, AND INNOVATION (OVPREI)'])->toBe(1);

    $this->get('/planning-office/archive?year=2023-2024')
        ->assertOk()
        ->assertSee('Oldest archived event');

    $this->get('/planning-office/archive?year=2022-2023')
        ->assertSessionHasErrors('year');
});

test('demo events populate the previous academic year archive', function () {
    $this->seed(DemoOfficeEventsSeeder::class);

    $response = $this->actingAs($this->planning)
        ->get('/planning-office/archive?year=2025-2026')
        ->assertOk()
        ->assertSee('University Academic Planning Summit')
        ->assertSee('Student Leadership Congress')
        ->assertSee('Research and Innovation Showcase')
        ->assertSee('Alaminos Community Engagement Day');

    expect($response->viewData('analytics')['total'])->toBe(15)
        ->and($response->viewData('analytics')['universityWide'] + $response->viewData('analytics')['campusSpecific'])->toBe(15);

    expect(EventRequest::query()
        ->where('status', 'approved')
        ->whereBetween('start_datetime', ['2025-08-10 00:00:00', '2026-05-28 23:59:59'])
        ->distinct()
        ->count('email'))->toBe(8);

    $this->seed(DemoOfficeEventsSeeder::class);
    expect(EventRequest::query()
        ->where('status', 'approved')
        ->whereBetween('start_datetime', ['2025-08-10 00:00:00', '2026-05-28 23:59:59'])
        ->count())->toBe(15);
});

test('demo events populate the other previous academic year archives', function () {
    $this->seed(DemoOfficeEventsSeeder::class);

    $academicYears = [
        '2024-2025' => [
            'University Strategic Planning Conference',
            'Academic Excellence Recognition Day',
            'Community Research Partnership Forum',
            'University Staff Development Workshop',
        ],
        '2023-2024' => [
            'Founding Anniversary University Convocation',
            'Student Wellness and Sports Festival',
            'Regional Extension and Innovation Expo',
            'Campus Teaching and Learning Symposium',
        ],
    ];

    foreach ($academicYears as $year => $titles) {
        $response = $this->actingAs($this->planning)
            ->get("/planning-office/archive?year={$year}")
            ->assertOk();

        foreach ($titles as $title) {
            $response->assertSee($title);
        }

        expect($response->viewData('analytics')['total'])->toBe(15)
            ->and($response->viewData('analytics')['universityWide'] + $response->viewData('analytics')['campusSpecific'])->toBe(15);

        $startYear = (int) substr($year, 0, 4);
        expect(EventRequest::query()
            ->where('status', 'approved')
            ->whereBetween('start_datetime', [
                "{$startYear}-08-10 00:00:00",
                ($startYear + 1) . '-05-28 23:59:59',
            ])
            ->distinct()
            ->count('email'))->toBe(8);
    }
});

test('planning office dashboard only reflects events from the current academic year', function () {
    $this->travelTo(Carbon::parse('2026-10-29 12:00:00'));
    $this->seed(DemoOfficeEventsSeeder::class);

    dashboardEvent([
        'title' => 'Current AY University Event',
        'start_datetime' => Carbon::parse('2026-12-01 09:00:00'),
        'is_university_wide' => true,
        'campus' => 'University Offices',
    ]);
    dashboardEvent([
        'title' => 'Current AY Campus Event',
        'start_datetime' => Carbon::parse('2027-02-01 09:00:00'),
        'campus' => 'Lingayen Campus',
    ]);
    $previousYearActivity = ActivityLog::record('planning@psu.local', 'approved', 'Previous AY activity');
    $previousYearActivity->forceFill(['created_at' => Carbon::parse('2026-03-01 12:00:00')])->save();
    ActivityLog::record('planning@psu.local', 'approved', 'Current AY activity');

    $response = $this->actingAs($this->planning)
        ->get('/planning-office')
        ->assertOk()
        ->assertDontSee('University Academic Planning Summit')
        ->assertDontSee('Student Leadership Congress')
        ->assertDontSee('Research and Innovation Showcase')
        ->assertDontSee('Alaminos Community Engagement Day')
        ->assertDontSee('Previous AY activity')
        ->assertSee('Current AY activity');

    expect($response->viewData('summary')['total'])->toBe(3)
        ->and($response->viewData('upcoming')->pluck('title')->all())
        ->toEqualCanonicalizing(['Campus Leadership Forum', 'Current AY University Event', 'Current AY Campus Event'])
        ->and($response->viewData('calendarEvents')->pluck('title')->all())
        ->toEqualCanonicalizing(['Campus Leadership Forum', 'Current AY University Event', 'Current AY Campus Event'])
        ->and(array_sum($response->viewData('charts')['byOffice']['values']))->toBe(3)
        ->and($response->viewData('charts')['scope']['values'])->toBe([2, 1])
        ->and($response->viewData('charts')['trends']['labels'][0])->toBe('Aug 2026')
        ->and($response->viewData('charts')['trends']['labels'][count($response->viewData('charts')['trends']['labels']) - 1])->toBe('Mar 2027');
});

test('office filter keeps requests submitted by that office regardless of event campus', function () {
    dashboardEvent(['title' => 'Lingayen Intrams', 'email' => 'op@psu.local']);
    dashboardEvent(['title' => 'Binmaley Fair', 'email' => 'ovpafm@psu.local', 'campus' => 'Binmaley Campus', 'venue_name' => 'Binmaley Hall']);
    dashboardEvent(['title' => 'University Meet', 'email' => 'ovpafm@psu.local', 'is_university_wide' => true, 'venue_name' => 'Plaza']);

    $office = User::UNIVERSITY_OFFICE_ACCOUNT_LABELS['ovpafm@psu.local'];
    $response = $this->actingAs($this->planning)->get('/planning-office?office=' . urlencode($office))->assertOk();

    expect($response->viewData('summary')['total'])->toBe(2)
        ->and($response->viewData('upcoming')->pluck('title')->all())->toEqualCanonicalizing(['Binmaley Fair', 'University Meet']);
});

test('invalid dashboard filters are rejected', function () {
    $this->actingAs($this->planning)->get('/planning-office?office=Fake+Office')->assertSessionHasErrors('office');
    $this->actingAs($this->planning)->get('/planning-office?from=2026-10-10&to=2026-10-01')->assertSessionHasErrors('to');
});

test('planning office sidebar lists main campus offices at the end of the university offices group', function () {
    User::factory()->create([
        'name' => 'Office of the President',
        'email' => 'op@psu.local',
        'role' => 'office',
        'campus' => User::UNIVERSITY_OFFICES,
    ]);
    User::factory()->create([
        'name' => 'Open University System (OUS)',
        'email' => 'ous@psu.local',
        'role' => 'office',
        'campus' => User::UNIVERSITY_OFFICES,
    ]);
    User::factory()->create([
        'name' => 'Student Affairs and Services (SAS)',
        'email' => 'sas@psu.local',
        'role' => 'office',
        'campus' => User::UNIVERSITY_OFFICES,
    ]);
    foreach (User::MAIN_CAMPUSES as $campus) {
        $email = array_search('PSU ' . str_replace(' Campus', '', $campus) . ' Campus', User::PLANNING_OFFICE_ACCOUNT_LABELS, true);
        User::factory()->create([
            'name' => User::PLANNING_OFFICE_ACCOUNT_LABELS[$email],
            'email' => $email,
            'role' => 'office',
            'campus' => $campus,
        ]);
    }

    $response = $this->actingAs($this->planning)->get('/planning-office')->assertOk();

    preg_match('/<p class="od-nav-label">Offices<\/p>(.*?)<p class="od-nav-label">Account<\/p>/s', $response->getContent(), $sidebarOffices);
    expect($sidebarOffices[1])
        ->toContain('University Offices')
        ->toContain('Office of the President')
        ->toContain('PSU Alaminos Campus')
        ->toContain('PSU Binmaley Campus')
        ->toContain('PSU Lingayen Campus')
        ->not->toContain('Open University System (OUS)')
        ->not->toContain('Student Affairs and Services (SAS)')
        ->not->toContain('po-group__name">Alaminos Campus');

    preg_match('/<span class="po-nav-count po-nav-count--muted">(\d+)<\/span>/', $sidebarOffices[1], $officeCount);
    expect((int) $officeCount[1])->toBe(4);

    $presidentPosition = strpos($sidebarOffices[1], 'Office of the President');
    $alaminosPosition = strpos($sidebarOffices[1], 'PSU Alaminos Campus');
    $binmaleyPosition = strpos($sidebarOffices[1], 'PSU Binmaley Campus');
    $lingayenPosition = strpos($sidebarOffices[1], 'PSU Lingayen Campus');
    expect($presidentPosition)->toBeLessThan($alaminosPosition)
        ->and($alaminosPosition)->toBeLessThan($binmaleyPosition)
        ->and($binmaleyPosition)->toBeLessThan($lingayenPosition);
});

test('database seeder provisions credentials for main campus office accounts', function () {
    $this->seed(DatabaseSeeder::class);

    foreach ([
        'alaminos@psu.local' => 'Alaminos Campus',
        'binmaley@psu.local' => 'Binmaley Campus',
        'lingayen@psu.local' => 'Lingayen Campus',
    ] as $email => $campus) {
        $account = User::where('email', $email)->firstOrFail();
        expect($account->role)->toBe('office')
            ->and($account->campus)->toBe($campus)
            ->and(Hash::check('Office@123', $account->password))->toBeTrue();

        $this->post(route('office.login.submit'), [
            'email' => $email,
            'password' => 'Office@123',
        ])->assertRedirect(route('office.dashboard'));
        $this->assertAuthenticatedAs($account);
        $this->post(route('office.logout'));
    }
});

test('planning office dashboard filters and groups events by campus office', function () {
    $campusOffice = User::factory()->create([
        'name' => 'PSU Alaminos Campus',
        'email' => 'alaminos@psu.local',
        'role' => 'office',
        'campus' => 'Alaminos Campus',
    ]);
    dashboardEvent([
        'email' => $campusOffice->email,
        'name' => $campusOffice->name,
        'title' => 'Alaminos Campus event',
        'campus' => 'Alaminos Campus',
    ]);

    $label = User::PLANNING_OFFICE_ACCOUNT_LABELS[$campusOffice->email];
    $response = $this->actingAs($this->planning)
        ->get('/planning-office?office=' . urlencode($label))
        ->assertOk()
        ->assertSee($label)
        ->assertSee('Alaminos Campus event');

    expect($response->viewData('summary')['total'])->toBe(1)
        ->and($response->viewData('charts')['byOffice']['values'])->toContain(1);
});

test('conflicting submissions are listed as scheduling conflicts', function () {
    dashboardEvent(['title' => 'Approved Booking']);
    dashboardEvent(['title' => 'Clashing Request', 'status' => 'conflict']);

    $response = $this->actingAs($this->planning)->get('/planning-office')->assertOk();

    expect($response->viewData('summary')['conflicts'])->toBe(1)
        ->and($response->viewData('conflicts')->first()['type'])->toBe('Overlaps an approved event');
});

test('planning office can return a request for revision and it is logged', function () {
    $request = dashboardEvent(['status' => 'pending', 'title' => 'Needs Changes']);

    $this->actingAs($this->planning)->post("/planning-office/return/{$request->id}", ['planning_note' => ''])
        ->assertSessionHasErrors('planning_note');

    $this->actingAs($this->planning)->post("/planning-office/return/{$request->id}", ['planning_note' => 'Please attach the program.'])
        ->assertSessionHas('success');

    $request->refresh();
    expect($request->status)->toBe('returned')
        ->and($request->planning_note)->toBe('Please attach the program.')
        ->and(ActivityLog::where('action', 'returned')->where('email', 'planning@psu.local')->exists())->toBeTrue();
});

test('approving a conflict request records a conflict resolution', function () {
    $request = dashboardEvent(['status' => 'conflict', 'title' => 'Was Clashing']);

    $this->actingAs($this->planning)->post("/planning-office/approve/{$request->id}")->assertRedirect();

    expect($request->refresh()->status)->toBe('approved')
        ->and(ActivityLog::where('action', 'conflict_resolved')->exists())->toBeTrue();
});

test('approval and rejection cannot change requests that are no longer awaiting review', function () {
    $approved = dashboardEvent([
        'status' => 'approved',
        'google_event_id' => 'existing-google-event',
    ]);
    $rejected = dashboardEvent(['status' => 'rejected']);

    $this->actingAs($this->planning)
        ->post("/planning-office/approve/{$approved->id}")
        ->assertSessionHas('error', 'Only requests awaiting review can be approved.');
    $this->post("/planning-office/reject/{$approved->id}")
        ->assertSessionHas('error', 'Only requests awaiting review can be rejected.');
    $this->post("/planning-office/approve/{$rejected->id}")
        ->assertSessionHas('error', 'Only requests awaiting review can be approved.');
    $this->post("/planning-office/reject/{$rejected->id}")
        ->assertSessionHas('error', 'Only requests awaiting review can be rejected.');

    expect($approved->refresh()->status)->toBe('approved')
        ->and($approved->google_event_id)->toBe('existing-google-event')
        ->and($rejected->refresh()->status)->toBe('rejected');
});

test('only the planning office can return requests', function () {
    $request = dashboardEvent(['status' => 'pending']);
    $office = User::factory()->create(['role' => 'office']);

    $this->actingAs($office)->post("/planning-office/return/{$request->id}", ['planning_note' => 'x'])
        ->assertRedirect('/login');
    expect($request->refresh()->status)->toBe('pending');
});

test('the planning office calendar shows approved events only', function () {
    $approved = dashboardEvent([
        'title' => 'Approved On Calendar',
        'digital_documents' => ['event-documents/signed-advisory.pdf'],
    ]);
    dashboardEvent(['title' => 'Pending Off Calendar', 'status' => 'pending']);
    dashboardEvent(['title' => 'Conflict Off Calendar', 'status' => 'conflict']);

    $response = $this->actingAs($this->planning)->get('/planning-office')->assertOk();
    $calendarEvents = $response->viewData('calendarEvents');

    expect($calendarEvents->pluck('title')->all())->toBe(['Approved On Calendar'])
        ->and($calendarEvents->first()['documents'])->toBe([
            [
                'label' => 'Advisory Memo',
                'url' => route('planning_office.events.documents.show', [
                    'event' => $approved,
                    'documentIndex' => 1,
                ]),
            ],
        ]);
});

test('the home page opens the shared staff login and legacy login pages redirect to it', function () {
    $this->get('/')
        ->assertRedirect(route('login'));

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Login')
        ->assertDontSee('Staff Portal')
        ->assertDontSee('Checking account...')
        ->assertSee('Signing in')
        ->assertDontSee('Planning Office?')
        ->assertDontSee('University Offices?')
        ->assertSee(route('login.submit'), false);

    $this->get(route('office.login'))
        ->assertRedirect(route('login'));

    $this->get(route('planning_office.login'))
        ->assertRedirect(route('login'));
});

test('shared staff login routes office and Planning Office accounts by role', function () {
    $office = User::factory()->create([
        'role' => 'office',
        'email' => 'shared-office@psu.local',
        'password' => Hash::make('Office@123'),
    ]);

    $this->post(route('login.submit'), [
        'email' => $office->email,
        'password' => 'Office@123',
    ])->assertRedirect(route('office.dashboard'));
    $this->assertAuthenticatedAs($office);

    $this->post(route('office.logout'))->assertRedirect(route('login'));

    $this->post(route('login.submit'), [
        'email' => $this->planning->email,
        'password' => 'password',
    ])->assertRedirect(route('planning_office.dashboard'));
    $this->assertAuthenticatedAs($this->planning);

    $this->post(route('planning_office.logout'));
    $nonStaff = User::factory()->create(['role' => 'user']);
    $this->post(route('login.submit'), [
        'email' => $nonStaff->email,
        'password' => 'password',
    ])->assertRedirect(route('login'))
        ->assertSessionHasErrors('email', 'This account does not have staff portal access.');
    $this->assertGuest();
});

test('the home page sends signed-in staff to their own dashboard', function () {
    $this->actingAs($this->planning)
        ->get('/')
        ->assertRedirect(route('planning_office.dashboard'));

    $office = User::factory()->create(['role' => 'office']);
    $this->actingAs($office)
        ->get('/')
        ->assertRedirect(route('office.dashboard'));
});

test('an office can edit a request returned for revision', function () {
    $office = User::factory()->create(['role' => 'office', 'email' => 'osa@psu.local']);
    $request = dashboardEvent(['status' => 'returned']);

    $this->actingAs($office)->get("/office/requests/{$request->id}/edit")
        ->assertSessionHas('info')
        ->assertSessionMissing('error');
    $this->actingAs($office)->get('/office')->assertOk()->assertSee('Returned for revision');
});

test('Planning Office event advisory number and series are saved and shown in the added events report', function () {
    $start = now()->addDays(10)->setTime(9, 0);

    $this->actingAs($this->planning)
        ->get(route('planning_office.add-event'))
        ->assertOk()
        ->assertSee('Office Advisory No.')
        ->assertSee('name="office_advisory_no"', false)
        ->assertSee('Series')
        ->assertSee('name="series_text"', false);

    $this->actingAs($this->planning)
        ->post(route('planning_office.events.store'), [
            'office_advisory_no' => 'PO-2026-123',
            'series_text' => 'Series A',
            'title' => 'Planning Office Test Event',
            'venue_name' => 'Planning Office Test Venue',
            'campus' => 'Lingayen Campus',
            'is_university_wide' => '0',
            'start_datetime' => $start->format('Y-m-d\TH:i'),
            'end_datetime' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'description' => 'Test event memo text.',
        ])
        ->assertRedirect(route('planning_office.add-event'));

    $event = EventRequest::where('title', 'Planning Office Test Event')->firstOrFail();

    expect($event->office_advisory_no)->toBe('PO-2026-123')
        ->and($event->series_text)->toBe('Series A');

    // An event submitted by an office must not appear in the Planning Office report.
    dashboardEvent([
        'email' => 'office-submitted@psu.local',
        'title' => 'Office Submitted Event Must Not Appear',
        'venue_name' => 'Different Test Venue',
    ]);

    $this->actingAs($this->planning)
        ->get(route('planning_office.reports.added-events.preview'))
        ->assertOk()
        ->assertSee('Planning Office Added Events Report')
        ->assertSee('PO-2026-123')
        ->assertSee('Series A')
        ->assertSee('Planning Office Test Event')
        ->assertSee('Test event memo text.')
        ->assertDontSee('Office Submitted Event Must Not Appear');

    $this->get(route('planning_office.reports.added-events'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});