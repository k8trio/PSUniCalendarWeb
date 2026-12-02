<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\ActivityLog;
use App\Models\EventRequest;
use App\Models\FavoriteVenue;
use App\Models\OfficeRequestHistory;
use App\Models\PlanningOfficeAdvisory;
use App\Services\EventConflictChecker;
use App\Services\GoogleCalendarEventService;
use App\Services\OfficeRequestHistoryService;
use App\Services\ReportTemplateFonts;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Validation\Rule;
use Illuminate\Support\Carbon;
use App\Models\Venue;
use App\Models\User;

class OfficeController extends Controller
{
    public function dashboard(
        Request $request,
        bool $addEventOnly = false,
        bool $requestStatusOnly = false,
        bool $activityOnly = false,
        bool $eventsOnly = false,
        ?OfficeRequestHistoryService $requestHistory = null
    )
    {
        $user = Auth::user();
        $email = $user->email;

        // ---- Calendar: approved events this office may see ----
        // University-wide offices see every campus; a campus office sees its own campus,
        // events open to all campuses, events addressed to it, and its own requests.
        $approvedEvents = EventRequest::where('status', 'approved')
            ->with(['recipients' => fn ($query) => $query->where('users.id', $user->id)])
            ->get()
            ->filter(fn ($event) => $event->isVisibleTo($user))
            ->values();

        $events = $approvedEvents
            ->sortBy('start_datetime')
            ->map(function ($event) {
                return [
                    'title' => $event->title,
                    'start' => $event->start_datetime,
                    'end' => $event->end_datetime,
                    'kind' => 'event',
                    'color' => '#2563eb',
                    'description' => $event->description,
                    'venue' => $event->venue_name,
                    'campus' => $event->venueCampus(),
                    'university_wide' => (bool) $event->is_university_wide,
                    'office' => $event->name,
                    'office_filter' => User::UNIVERSITY_OFFICE_ACCOUNT_LABELS[$event->email] ?? 'Other offices',
                    'documents' => collect($event->digital_documents ?? [])
                        ->keys()
                        ->map(fn ($index) => [
                            'label' => 'Advisory Memo' . ($index > 0 ? ' ' . ($index + 1) : ''),
                            'url' => route('office.events.documents.show', [
                                'event' => $event->id,
                                'documentIndex' => $index + 1,
                            ]),
                        ])
                        ->all(),
                ];
            })
            ->values();   // re-index after sortBy so it becomes a JSON list, not an object

        $calendarAdvisories = PlanningOfficeAdvisory::query()
            ->with('creator')
            ->where(fn ($query) => $query
                ->where('created_by', $user->id)
                ->orWhereHas('recipients', fn ($recipients) => $recipients->whereKey($user->id)))
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PlanningOfficeAdvisory $advisory) => [
                'title' => 'Advisory: ' . $advisory->subject,
                'start' => $advisory->effectiveStartDate()->toDateString(),
                'end' => $advisory->calendarEndExclusive(),
                'all_day' => true,
                'kind' => 'advisory',
                'description' => null,
                'venue' => null,
                'office' => $advisory->creator?->name ?? 'Planning Office',
                'office_filter' => User::UNIVERSITY_OFFICE_ACCOUNT_LABELS[$advisory->creator?->email] ?? 'Other offices',
                'event_for' => $advisory->event_for,
                'attention_to' => $advisory->attention_to,
                'advisory_no' => $advisory->office_advisory_no,
                'series' => $advisory->series_text,
                'start_date' => $advisory->effectiveStartDate()->toDateString(),
                'end_date' => $advisory->effectiveEndDate()->toDateString(),
                'color' => '#16a34a',
                'documents' => $advisory->memo_path
                    ? [[
                        'label' => 'Download advisory memo',
                        'url' => route('office.advisories.memo.show', $advisory),
                    ]]
                    : [],
            ]);
        $events = $events
            ->concat($calendarAdvisories)
            ->sortBy(fn (array $event) => Carbon::parse($event['start'])->getTimestamp())
            ->values();

        // ---- This office's own requests (unfiltered) ----
        $ownRequests = EventRequest::where('email', $email)
            ->orderBy('created_at', 'desc')
            ->get();
        $approvedOwnEvents = $ownRequests
            ->where('status', 'approved')
            ->sortByDesc('start_datetime')
            ->values();

        $officeRequests = $ownRequests; // used by the quick "Your request status" list

        // ---- Initial values for the Request Status filters (filtering runs client-side) ----
        $filterStatus = $request->query('status', 'all');
        $filterQuery = trim((string) $request->query('q', ''));
        $filterFrom = $request->query('from');
        $filterTo = $request->query('to');
        $eventsPageEvents = $approvedOwnEvents;
        $eventsPageAdvisories = collect();
        if ($eventsOnly) {
            $eventFilters = $request->validate([
                'from' => ['nullable', 'date'],
                'to' => ['nullable', 'date', 'after_or_equal:from'],
            ]);
            $filterFrom = $eventFilters['from'] ?? '';
            $filterTo = $eventFilters['to'] ?? '';

            $eventsQuery = EventRequest::where('status', 'approved')
                ->where(fn ($query) => $query
                    ->where('email', $email)
                    ->orWhereHas('recipients', fn ($recipients) => $recipients->whereKey($user->id)));
            if ($filterFrom !== '') {
                $eventsQuery->where('start_datetime', '>=', Carbon::parse($filterFrom)->startOfDay());
            }
            if ($filterTo !== '') {
                $eventsQuery->where('start_datetime', '<=', Carbon::parse($filterTo)->endOfDay());
            }
            $eventsPageEvents = $eventsQuery
                ->orderByDesc('start_datetime')
                ->orderByDesc('id')
                ->get();

            $advisoriesQuery = PlanningOfficeAdvisory::query()
                ->with('creator')
                ->whereHas('recipients', fn ($recipients) => $recipients->whereKey($user->id));
            if ($filterFrom !== '') {
                $advisoriesQuery->whereDate('start_date', '>=', Carbon::parse($filterFrom)->toDateString());
            }
            if ($filterTo !== '') {
                $advisoriesQuery->whereDate('start_date', '<=', Carbon::parse($filterTo)->toDateString());
            }
            $eventsPageAdvisories = $advisoriesQuery
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get();
        }

        // ---- Summary counts ----
        $totalEvents = $approvedEvents->count();
        $upcomingEvents = $approvedEvents
            ->filter(fn ($event) => $event->start_datetime >= now())
            ->count();

        $pendingCount = $ownRequests->whereIn('status', ['pending', 'conflict'])->count();
        $approvedCount = $ownRequests->where('status', 'approved')->count();
        $rejectedCount = $ownRequests->where('status', 'rejected')->count();
        $cancelledCount = $ownRequests->where('status', 'cancelled')->count();

        // ---- Monthly summary ----
        $monthStart = now()->startOfMonth();
        $submittedThisMonth = $ownRequests->filter(fn ($r) => $r->created_at && $r->created_at->greaterThanOrEqualTo($monthStart))->count();
        $approvedThisMonth = $ownRequests->filter(fn ($r) => $r->status === 'approved' && $r->updated_at && $r->updated_at->greaterThanOrEqualTo($monthStart))->count();

        // ---- Notifications (request decisions and events sent to this office) ----
        $statusNotifications = $ownRequests
            ->whereIn('status', EventRequest::NOTIFIABLE_STATUSES)
            ->map(fn (EventRequest $event) => (object) [
                'id' => 'request-' . $event->id,
                'kind' => 'status',
                'title' => $event->title,
                'status' => $event->status,
                'read_at' => $event->read_at,
                'updated_at' => $event->updated_at,
                'venue_name' => $event->venue_name,
                'campus' => $event->campus,
                'start_datetime' => $event->start_datetime,
                'end_datetime' => $event->end_datetime,
                'planning_note' => $event->planning_note,
            ]);
        $notifiedEvents = $user->notifiedEvents()
            ->where('status', 'approved')
            ->orderByDesc('event_requests.created_at')
            ->get();
        $addedEventNotifications = $notifiedEvents->map(fn (EventRequest $event) => (object) [
            'id' => 'event-' . $event->id,
            'kind' => $event->pivot->notification_kind ?: 'added',
            'title' => $event->title,
            'status' => 'approved',
            'read_at' => $event->pivot->read_at,
            'updated_at' => $event->updated_at,
            'venue_name' => $event->venue_name,
            'campus' => $event->campus,
            'start_datetime' => $event->start_datetime,
            'end_datetime' => $event->end_datetime,
            'planning_note' => null,
        ]);
        $advisoryNotifications = $user->notifiedAdvisories()
            ->orderByDesc('planning_office_advisories.created_at')
            ->get()
            ->map(fn (PlanningOfficeAdvisory $advisory) => (object) [
                'id' => 'advisory-' . $advisory->id,
                'kind' => 'advisory',
                'title' => $advisory->subject,
                'status' => 'approved',
                'read_at' => $advisory->pivot->read_at,
                'updated_at' => $advisory->created_at,
                'venue_name' => null,
                'campus' => null,
                'start_datetime' => null,
                'end_datetime' => null,
                'planning_note' => null,
                'event_for' => $advisory->event_for,
                'attention_to' => $advisory->attention_to,
                'start_date' => $advisory->effectiveStartDate()->toDateString(),
                'end_date' => $advisory->effectiveEndDate()->toDateString(),
                'memo_url' => $advisory->memo_path
                    ? route('office.advisories.memo.show', $advisory)
                    : null,
                'memo_name' => $advisory->memo_original_name,
            ]);
        $allNotifications = $statusNotifications
            ->concat($addedEventNotifications)
            ->concat($advisoryNotifications)
            ->sortBy([
                fn ($a, $b) => ($a->read_at === null ? 0 : 1) <=> ($b->read_at === null ? 0 : 1),
                fn ($a, $b) => $b->updated_at <=> $a->updated_at,
            ])
            ->values();
        $unreadNotifications = $allNotifications->whereNull('read_at')->values();

        // ---- Reminder banner: next approved event within 48 hours ----
        $reminder = $ownRequests
            ->where('status', 'approved')
            ->filter(fn ($r) => $r->start_datetime && $r->start_datetime->isFuture())
            ->sortBy('start_datetime')
            ->first();

        if ($reminder && now()->diffInHours($reminder->start_datetime) > 48) {
            $reminder = null;
        }

        // ---- Favorite venues ----
        $favoriteVenues = FavoriteVenue::where('email', $email)->orderBy('venue_name')->get();

        // ---- Venue names for the request form's autocomplete (exact names matter for conflict checks) ----
        $venueOptions = Venue::orderBy('name')->pluck('name')
            ->merge(EventRequest::distinct()->pluck('venue_name'))
            ->filter()
            ->unique(fn ($name) => mb_strtolower(trim($name)))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
        $offices = User::where('role', 'office')
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
        $subOffices = User::where('role', 'office_viewer')
            ->where('parent_office_id', $user->id)
            ->with('parentOffice:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'parent_office_id']);

        // ---- Recent activity log ----
        $recentActivity = ActivityLog::where('email', $email)->latest()->limit(8)->get();
        $requestHistoryControls = ($requestHistory ?? app(OfficeRequestHistoryService::class))->controlsFor($user);

        return view('office.dashboard', compact(
            'addEventOnly',
            'requestStatusOnly',
            'activityOnly',
            'eventsOnly',
            'events',
            'officeRequests',
            'approvedOwnEvents',
            'eventsPageEvents',
            'eventsPageAdvisories',
            'filterStatus',
            'filterQuery',
            'filterFrom',
            'filterTo',
            'totalEvents',
            'upcomingEvents',
            'pendingCount',
            'approvedCount',
            'rejectedCount',
            'cancelledCount',
            'submittedThisMonth',
            'approvedThisMonth',
            'unreadNotifications',
            'allNotifications',
            'reminder',
            'favoriteVenues',
            'recentActivity',
            'venueOptions',
            'offices',
            'subOffices',
            'requestHistoryControls'
        ));
    }

    public function addEvent(Request $request)
    {
        return $this->dashboard($request, true);
    }

    public function events(Request $request)
    {
        return $this->dashboard($request, false, false, false, true);
    }

    public function requestStatus(Request $request)
    {
        return $this->dashboard($request, false, true);
    }

    public function recentActivity(Request $request)
    {
        return $this->dashboard($request, false, false, true);
    }

    public function calendar(Request $request)
    {
        return $this->dashboard($request);
    }

    public function eventDocument(EventRequest $event, int $documentIndex)
    {
        $user = Auth::user();
        $isOwnRequest = $event->email === $user->email;
        abort_unless($isOwnRequest || ($event->status === 'approved' && $event->isVisibleTo($user)), 404);

        $documents = $event->digital_documents ?? [];
        abort_unless($documentIndex >= 1 && isset($documents[$documentIndex - 1]), 404);

        $path = $documents[$documentIndex - 1];
        abort_unless(
            is_string($path)
                && str_starts_with($path, 'event-documents/')
                && basename($path) === substr($path, strlen('event-documents/')),
            404
        );
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, basename($path), [], 'inline');
    }

    public function advisoryMemo(PlanningOfficeAdvisory $advisory)
    {
        $user = Auth::user();
        abort_unless(
            (int) $advisory->created_by === $user->id
                || $advisory->recipients()->whereKey($user->id)->exists(),
            404
        );
        abort_unless(
            is_string($advisory->memo_path)
                && str_starts_with($advisory->memo_path, 'advisory-memos/')
                && basename($advisory->memo_path) === substr($advisory->memo_path, strlen('advisory-memos/')),
            404
        );
        abort_unless(Storage::disk('public')->exists($advisory->memo_path), 404);

        return Storage::disk('public')->download(
            $advisory->memo_path,
            basename($advisory->memo_original_name ?: $advisory->memo_path)
        );
    }

    /**
     * Live availability check for the request form (called while the office is typing).
     * Uses the same EventConflictChecker as requestVenue(), so the result always
     * matches what happens on submit.
     */
    public function checkAvailability(Request $request, EventConflictChecker $conflictChecker)
    {
        $isUniversityWide = $request->boolean('is_university_wide');
        $validated = $request->validate([
            'venue_name' => 'required|string|max:255',
            'campus' => $isUniversityWide
                ? ['nullable', 'string', 'max:255']
                : ['required', 'string', \Illuminate\Validation\Rule::in(\App\Models\User::CAMPUSES)],
            'is_university_wide' => 'nullable|boolean',
            'start_datetime' => 'required|date',
            'end_datetime' => 'required|date|after:start_datetime',
            'edit_id' => 'nullable|integer',
        ]);

        $user = Auth::user();
        $venue = trim($validated['venue_name']);
        $campus = $isUniversityWide ? 'All Campus' : $validated['campus'];
        $start = Carbon::parse($validated['start_datetime']);
        $end = Carbon::parse($validated['end_datetime']);
        $this->validateOfficeHours($start, $end);

        // Only exclude a request this office actually owns
        $excludeId = null;
        if (! empty($validated['edit_id'])) {
            $excludeId = EventRequest::where('id', $validated['edit_id'])->where('email', $user->email)->value('id');
        }

        $present = function (EventRequest $event) use ($user) {
            $isOwn = $event->email === $user->email;

            return [
                // Other offices' unapproved requests stay private: show who, not what
                'title' => ($isOwn || $event->status === 'approved') ? $event->title : 'Reserved — awaiting review',
                'office' => $isOwn ? 'Your office' : $event->name,
                'status' => $event->status,
                'is_own' => $isOwn,
                'time' => $this->formatRange($event->start_datetime, $event->end_datetime),
            ];
        };

        $conflicts = $conflictChecker->find($venue, $campus, $start, $end, $excludeId);

        $suggestion = null;
        if ($conflicts->isNotEmpty()) {
            $slot = $conflictChecker->nextAvailableSlot($venue, $campus, $start, $end, $excludeId);
            if ($slot) {
                $suggestion = [
                    'start' => $slot[0]->format('Y-m-d\TH:i'),
                    'end' => $slot[1]->format('Y-m-d\TH:i'),
                    'label' => $this->formatRange($slot[0], $slot[1]),
                ];
            }
        }

        $daySchedule = $conflictChecker
            ->find($venue, $campus, $start->copy()->startOfDay(), $start->copy()->endOfDay(), $excludeId)
            ->sortBy('start_datetime')
            ->values();

        return response()->json([
            'state' => $conflicts->isEmpty() ? 'available' : 'conflict',
            'venue' => $venue,
            'requested' => $this->formatRange($start, $end),
            'in_past' => $start->isPast(),
            'conflicts' => $conflicts->map($present)->values(),
            'suggestion' => $suggestion,
            'day' => [
                'label' => $start->format('l, M j, Y'),
                'events' => $daySchedule->map($present)->values(),
            ],
        ]);
    }

    private function formatRange(Carbon $start, Carbon $end): string
    {
        return $start->isSameDay($end)
            ? $start->format('M j, Y g:i A') . ' – ' . $end->format('g:i A')
            : $start->format('M j, Y g:i A') . ' – ' . $end->format('M j, Y g:i A');
    }

    private function validateOfficeHours(Carbon $start, Carbon $end): void
    {
        if (! EventConflictChecker::isWithinOfficeHours($start, $end)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'start_datetime' => 'Events must start and end between 8:00 AM and 5:00 PM. Multi-day events are allowed within these hours.',
            ]);
        }
    }

    public function requestVenue(
        Request $request,
        EventConflictChecker $conflictChecker,
        OfficeRequestHistoryService $requestHistory,
        GoogleCalendarEventService $calendar
    )
    {
        $user = Auth::user();
        $editId = $request->input('edit_id');
        $request->validate([
            'entry_type' => ['sometimes', 'required', Rule::in(['event', 'advisory'])],
        ]);
        if (! $editId && $request->input('entry_type', 'event') === 'advisory') {
            return $this->publishOfficeAdvisory($request, $user);
        }

        $existingRequest = $editId
            ? EventRequest::where('id', $editId)->where('email', $user->email)->first()
            : null;
        $reschedulingApproved = $existingRequest?->status === 'approved';
        $isUniversityWide = $reschedulingApproved
            ? (bool) $existingRequest->is_university_wide
            : $request->boolean('is_university_wide');

        $rules = [
            'venue_name' => 'required|string|max:255',
            'start_datetime' => 'required|date',
            'end_datetime' => 'required|date|after:start_datetime',
        ];
        if (! $reschedulingApproved) {
            $rules += [
                'title' => 'required|string|max:255',
                'event_for' => 'nullable|string|max:5000',
                'attention_to' => 'nullable|string|max:5000',
                'campus' => $isUniversityWide
                    ? ['nullable', 'string', 'max:255']
                    : ['required', 'string', Rule::in(User::CAMPUSES)],
                'is_university_wide' => ['nullable', 'boolean'],
                'description' => 'nullable|string',
                'digital_documents' => ['nullable', 'array'],
                'digital_documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
            ];
            $rules += $this->officeRecipientRules($user);
        }
        $validated = $request->validate($rules);
        $start = Carbon::parse($validated['start_datetime']);
        $end = Carbon::parse($validated['end_datetime']);
        $this->validateOfficeHours($start, $end);

        $recipientIds = $reschedulingApproved ? [] : ($validated['notify_offices'] ?? []);
        $campus = $reschedulingApproved
            ? $existingRequest->campus
            : ($isUniversityWide ? 'All Campus' : $validated['campus']);
        $venue = trim($validated['venue_name']);

        // When editing, the request must not count as conflicting with itself
        $conflicts = $conflictChecker->find(
            $venue,
            $campus,
            $validated['start_datetime'],
            $validated['end_datetime'],
            $editId ? (int) $editId : null
        );

        if ($conflicts->isNotEmpty()) {
            return back()->withInput()->with(
                'error',
                'This venue is already booked during that time. Choose another venue or time before submitting.'
            );
        }

        $files = [];
        if (! $reschedulingApproved) {
            foreach ($request->file('digital_documents', []) as $file) {
                $files[] = $file->store('event-documents', 'public');
            }
        }

        // ---- Editing an existing manageable request ----
        if ($editId) {
            $existing = $existingRequest;

            if (! $existing) {
                return back()->withInput()->with('error', 'That request could not be found.');
            }

            if (! in_array($existing->status, EventRequest::OFFICE_MANAGEABLE_STATUSES, true)) {
                return back()->withInput()->with('error', 'Only pending requests can be edited.');
            }

            $reschedulingApproved = $existing->status === 'approved';
            if ($reschedulingApproved
                && (! $existing->start_datetime || ! $existing->start_datetime->isFuture() || $start->isPast())) {
                return back()->withInput()->with('error', 'Only future approved events can be rescheduled to a future date.');
            }

            try {
                DB::transaction(function () use ($existing, $request, $validated, $venue, $campus, $isUniversityWide, $files, $user, $requestHistory, $recipientIds, $calendar, $reschedulingApproved): void {
                    $before = $requestHistory->snapshot($existing);
                    if ($reschedulingApproved && $existing->google_event_id) {
                        $calendar->deleteForHistory($existing->google_event_id, $existing->id);
                    }
                    $updates = [
                        'venue_name' => $venue,
                        'start_datetime' => $validated['start_datetime'],
                        'end_datetime' => $validated['end_datetime'],
                        'status' => 'pending',
                        'google_event_id' => $reschedulingApproved ? null : $existing->google_event_id,
                        'read_at' => null,
                    ];
                    if (! $reschedulingApproved) {
                        $updates += [
                            'title' => $request->input('title'),
                            'event_for' => $validated['event_for'] ?? null,
                            'attention_to' => $validated['attention_to'] ?? null,
                            'campus' => $campus,
                            'is_university_wide' => $isUniversityWide,
                            'description' => $request->input('description', $existing->description ?? ''),
                            'digital_documents' => $files ?: $existing->digital_documents,
                        ];
                    }
                    $existing->update($updates);
                    if (! $reschedulingApproved) {
                        $existing->recipients()->sync($recipientIds);
                    } else {
                        DB::table('event_request_recipients')
                            ->where('event_request_id', $existing->id)
                            ->update([
                                'notification_kind' => 'edited',
                                'updated_at' => now(),
                            ]);
                    }
                    $requestHistory->record($user, $existing, 'edited', $before, $requestHistory->snapshot($existing));
                    $activityDescription = $reschedulingApproved
                        ? "Rescheduled approved event \"{$existing->title}\" to {$existing->venue_name} on {$existing->start_datetime->format('M j, Y g:i A')}"
                        : "Edited event request \"{$existing->title}\"";
                    ActivityLog::record(
                        $user->email,
                        $reschedulingApproved ? 'rescheduled' : 'edited',
                        \Illuminate\Support\Str::limit($activityDescription, 255)
                    );
                });
            } catch (\DomainException $exception) {
                return back()->withInput()->with('error', $exception->getMessage());
            }

            return redirect(route('office.request-status'))
                ->with('success', $reschedulingApproved
                    ? 'Your reschedule request has been sent to the Planning Office for review.'
                    : 'Your request has been updated.');
        }

        // ---- Creating a new request ----
        $new = DB::transaction(function () use ($user, $request, $validated, $venue, $campus, $isUniversityWide, $files, $requestHistory, $recipientIds): EventRequest {
            $event = EventRequest::create([
                'name' => $user->name,
                'email' => $user->email,
                'title' => $request->input('title'),
                'venue_name' => $venue,
                'event_for' => $validated['event_for'] ?? null,
                'attention_to' => $validated['attention_to'] ?? null,
                'campus' => $campus,
                'is_university_wide' => $isUniversityWide,
                'description' => $request->input('description', ''),
                'start_datetime' => $request->input('start_datetime'),
                'end_datetime' => $request->input('end_datetime'),
                'status' => 'pending',
                'digital_documents' => $files,
            ]);
            $event->recipients()->sync($recipientIds);

            $requestHistory->record($user, $event, 'created', null, $requestHistory->snapshot($event));
            ActivityLog::record($user->email, 'submitted', "Submitted \"{$event->title}\" for {$event->venue_name}");

            return $event;
        });

        return redirect(route('office.request-status'))
            ->with('success', 'Event request submitted. It is now awaiting Planning Office review.');
    }

    private function publishOfficeAdvisory(Request $request, User $user)
    {
        $validated = $request->validate([
            'office_advisory_no' => ['nullable', 'string', 'max:255'],
            'series_text' => ['nullable', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'event_for' => ['nullable', 'string', 'max:5000'],
            'attention_to' => ['nullable', 'string', 'max:5000'],
            'notify_offices' => ['required', 'array', 'min:1'],
            'advisory_memo' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ] + $this->officeRecipientRules($user), [
            'notify_offices.required' => 'Select at least one office or suboffice to receive the advisory.',
            'advisory_memo.uploaded' => 'The advisory memo could not be uploaded. Use a PDF, JPG, JPEG, PNG, DOC, or DOCX file no larger than 10 MB, then try again.',
        ]);

        $memoFile = $request->file('advisory_memo');
        $memoPath = $memoFile?->store('advisory-memos', 'public');
        $recipientIds = $validated['notify_offices'];

        DB::transaction(function () use ($user, $validated, $memoFile, $memoPath, $recipientIds): void {
            $advisory = PlanningOfficeAdvisory::create([
                'created_by' => $user->id,
                'office_advisory_no' => $validated['office_advisory_no'] ?? null,
                'series_text' => $validated['series_text'] ?? null,
                'subject' => $validated['subject'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'event_for' => $validated['event_for'] ?? null,
                'attention_to' => $validated['attention_to'] ?? null,
                'memo_path' => $memoPath,
                'memo_original_name' => $memoFile?->getClientOriginalName(),
            ]);
            $advisory->recipients()->sync($recipientIds);

            ActivityLog::record($user->email, 'published', "Published advisory \"{$advisory->subject}\"");
        });

        return redirect(route('office.add-event'))
            ->with('success', 'Advisory published to the selected offices and suboffices.');
    }

    private function officeRecipientRules(User $user): array
    {
        return [
            'notify_offices' => ['nullable', 'array'],
            'notify_offices.*' => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where(fn ($roles) => $roles
                    ->where('role', 'office')
                    ->orWhere(fn ($subOffices) => $subOffices
                        ->where('role', 'office_viewer')
                        ->where('parent_office_id', $user->id)))),
            ],
        ];
    }

    /**
     * Pre-fill the request form from a previous request (creates a new request on submit).
     */
    public function duplicateRequest($id)
    {
        $original = EventRequest::where('id', $id)->where('email', Auth::user()->email)->firstOrFail();

        return redirect(route('office.add-event'))->withInput([
            'title' => $original->title,
            'venue_name' => $original->venue_name,
            'event_for' => $original->event_for,
            'attention_to' => $original->attention_to,
            'campus' => $original->campus,
            'is_university_wide' => $original->is_university_wide ? '1' : '0',
            'notify_offices' => $original->recipients()->pluck('users.id')->all(),
            'description' => $original->description,
            'start_datetime' => optional($original->start_datetime)->format('Y-m-d\TH:i'),
            'end_datetime' => optional($original->end_datetime)->format('Y-m-d\TH:i'),
        ])->with('info', 'Form pre-filled from a previous request. Update the date and time, then submit.');
    }

    /**
     * Pre-fill the request form to edit a request or reschedule a future approved event.
     */
    public function editRequestForm($id)
    {
        $original = EventRequest::where('id', $id)->where('email', Auth::user()->email)->firstOrFail();

        if (! in_array($original->status, EventRequest::OFFICE_MANAGEABLE_STATUSES, true)) {
            return redirect(route('office.request-status'))
                ->with('error', 'Only requests awaiting review or future approved events can be changed.');
        }

        $reschedulingApproved = $original->status === 'approved';
        if ($reschedulingApproved && (! $original->start_datetime || ! $original->start_datetime->isFuture())) {
            return redirect(route('office.dashboard') . '#events')
                ->with('error', 'Only future approved events can be rescheduled.');
        }

        return redirect(route('office.add-event'))->withInput([
            'edit_id' => $original->id,
            'title' => $original->title,
            'venue_name' => $original->venue_name,
            'event_for' => $original->event_for,
            'attention_to' => $original->attention_to,
            'campus' => $original->campus,
            'is_university_wide' => $original->is_university_wide ? '1' : '0',
            'notify_offices' => $original->recipients()->pluck('users.id')->all(),
            'description' => $original->description,
            'start_datetime' => optional($original->start_datetime)->format('Y-m-d\TH:i'),
            'end_datetime' => optional($original->end_datetime)->format('Y-m-d\TH:i'),
        ])->with('info', $reschedulingApproved
            ? 'Rescheduling approved event #' . $original->id . '. Your changes will be reviewed by the Planning Office.'
            : 'Editing request #' . $original->id . '. Update the details and submit to save changes.')
            ->with('rescheduling_approved_event', $reschedulingApproved);
    }

    public function cancelRequest($id, GoogleCalendarEventService $calendar)
    {
        $user = Auth::user();
        $existing = EventRequest::where('id', $id)->where('email', $user->email)->firstOrFail();

        if (! in_array($existing->status, EventRequest::OFFICE_MANAGEABLE_STATUSES, true)) {
            return back()->with('error', 'Only requests awaiting review or future approved events can be cancelled.');
        }

        $cancellingApprovedEvent = $existing->status === 'approved';
        if ($cancellingApprovedEvent && (! $existing->start_datetime || ! $existing->start_datetime->isFuture())) {
            return back()->with('error', 'Only future approved events can be cancelled.');
        }

        try {
            DB::transaction(function () use ($existing, $user, $calendar, $cancellingApprovedEvent): void {
                $history = app(OfficeRequestHistoryService::class);
                $before = $history->snapshot($existing);
                if ($cancellingApprovedEvent && $existing->google_event_id) {
                    $calendar->deleteForHistory($existing->google_event_id, $existing->id);
                }
                $existing->update([
                    'status' => 'cancelled',
                    'google_event_id' => $cancellingApprovedEvent ? null : $existing->google_event_id,
                ]);
                $history->record($user, $existing, 'cancelled', $before, $history->snapshot($existing));
                $activityDescription = $cancellingApprovedEvent
                    ? "Cancelled approved event \"{$existing->title}\""
                    : "Cancelled event request \"{$existing->title}\"";
                ActivityLog::record(
                    $user->email,
                    'cancelled',
                    \Illuminate\Support\Str::limit($activityDescription, 255)
                );
            });
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect($cancellingApprovedEvent ? route('office.dashboard') . '#events' : route('office.request-status'))
            ->with('success', $cancellingApprovedEvent ? 'Approved event cancelled.' : 'Request cancelled.');
    }

    public function undoRequest(
        OfficeRequestHistoryService $requestHistory,
        GoogleCalendarEventService $calendar
    )
    {
        try {
            $requestHistory->undo(Auth::user(), $calendar);
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Your last request change was undone.');
    }

    public function redoRequest(
        OfficeRequestHistoryService $requestHistory,
        GoogleCalendarEventService $calendar
    )
    {
        try {
            $requestHistory->redo(Auth::user(), $calendar);
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Your request change was redone.');
    }

    public function deleteCancelledRequest($id)
    {
        $user = Auth::user();
        $existing = EventRequest::where('id', $id)
            ->where('email', $user->email)
            ->where('status', 'cancelled')
            ->firstOrFail();

        ActivityLog::record($user->email, 'deleted', "Deleted cancelled request \"{$existing->title}\"");
        $existing->delete();

        return redirect(route('office.request-status'))
            ->with('success', 'Cancelled request deleted.');
    }

    public function toggleFavoriteVenue(Request $request)
    {
        $request->validate([
            'venue_name' => 'required|string|max:255',
            'campus' => 'nullable|string|max:255',
        ]);

        $email = Auth::user()->email;
        $existing = FavoriteVenue::where('email', $email)->where('venue_name', $request->input('venue_name'))->first();

        if ($existing) {
            $existing->delete();
            $message = 'Removed from favorite venues.';
        } else {
            FavoriteVenue::create([
                'email' => $email,
                'venue_name' => $request->input('venue_name'),
                'campus' => $request->input('campus'),
            ]);
            $message = 'Added to favorite venues.';
        }

        return back()->with('success', $message);
    }

    public function markNotificationsRead()
    {
        $user = Auth::user();
        EventRequest::where('email', Auth::user()->email)
            ->whereIn('status', EventRequest::NOTIFIABLE_STATUSES)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        DB::table('event_request_recipients')
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);
        DB::table('planning_office_advisory_recipients')
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back();
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'contact_number' => 'nullable|string|max:50',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'profile_password' => ['required'],
        ]);

        // Credentials change: confirm it's really the account owner
        if (! Hash::check($validated['profile_password'], $user->password)) {
            return back()->withInput()->withErrors([
                'profile_password' => 'Password is incorrect.',
            ])->with('open_profile_form', true);
        }

        unset($validated['profile_password']);
        $oldEmail = $user->email;

        DB::transaction(function () use ($user, $validated, $oldEmail) {
            $user->update($validated);

            // Requests, favorites and logs are keyed by email, so carry them over
            if ($validated['email'] !== $oldEmail) {
                EventRequest::where('email', $oldEmail)->update(['email' => $validated['email']]);
                FavoriteVenue::where('email', $oldEmail)->update(['email' => $validated['email']]);
                ActivityLog::where('email', $oldEmail)->update(['email' => $validated['email']]);
                OfficeRequestHistory::where('office_email', $oldEmail)->update(['office_email' => $validated['email']]);
            }
        });

        ActivityLog::record($user->email, 'profile_updated', 'Updated office profile');

        return redirect()->route('office.dashboard')
            ->with('success', 'Office profile updated.');
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required'],
            'new_password' => ['required', 'confirmed', 'min:8'],
        ]);

        $user = Auth::user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors([
                'current_password' => 'Current password is incorrect.',
            ])->with('open_password_form', true);
        }

        $user->update(['password' => Hash::make($validated['new_password'])]);

        ActivityLog::record($user->email, 'password_changed', 'Changed account password');

        return redirect(route('office.dashboard') . '#office-profile')
            ->with('success', 'Password updated successfully.');
    }

    public function forcePasswordChange()
    {
        if (! Auth::user()->must_change_password) {
            return redirect()->route('office.dashboard');
        }

        return view('auth.force-office-password-change');
    }

    public function updateForcedPassword(Request $request)
    {
        $user = Auth::user();

        if (! $user->must_change_password) {
            return redirect()->route('office.dashboard');
        }

        $validated = $request->validate([
            'new_password' => ['required', 'confirmed', 'min:8'],
        ]);

        DB::transaction(function () use ($user, $validated): void {
            $user->update([
                'password' => $validated['new_password'],
                'must_change_password' => false,
            ]);

            ActivityLog::record(
                $user->email,
                'password_changed',
                'Completed required password change after administrator reset'
            );
        });

        return redirect()->route('office.dashboard')
            ->with('success', 'Password updated successfully.');
    }

    public function exportCsv(Request $request)
    {
        $email = Auth::user()->email;

        $query = EventRequest::where('email', $email);

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('q')) {
            $needle = $request->query('q');
            $query->where(function ($q) use ($needle) {
                $q->where('title', 'like', "%{$needle}%")->orWhere('venue_name', 'like', "%{$needle}%");
            });
        }
        if ($request->filled('from')) {
            $query->whereDate('start_datetime', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('start_datetime', '<=', $request->query('to'));
        }

        $rows = $query->orderBy('start_datetime', 'desc')->get();
        $filename = 'my-event-requests-' . now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Title', 'Venue', 'Campus', 'Start', 'End', 'Status', 'Planning Office Note']);

            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->title,
                    $r->venue_name,
                    $r->campus,
                    optional($r->start_datetime)->format('Y-m-d H:i'),
                    optional($r->end_datetime)->format('Y-m-d H:i'),
                    ucfirst($r->status),
                    $r->planning_note,
                ]);
            }

            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function detailedReport(OfficeRequestHistoryService $requestHistory)
    {
        $office = Auth::user();
        $events = EventRequest::where('email', $office->email)
            ->orderByDesc('start_datetime')
            ->get();

        return view('reports.office-preview', [
            'reportTitle' => 'Office Event Detailed Report',
            'officeName' => $office->name,
            'events' => $events,
            'includeOfficeColumn' => false,
            'showPostEndDetails' => false,
            'requestHistoryControls' => $requestHistory->controlsFor($office),
        ]);
    }

    public function downloadDetailedReport()
    {
        $office = Auth::user();
        $templateFonts = app(ReportTemplateFonts::class)->forPdf();
        $events = EventRequest::where('email', $office->email)
            ->orderByDesc('start_datetime')
            ->get();

        return Pdf::loadView('reports.event-requests', [
            'reportTitle' => 'Office Event Detailed Report',
            'officeName' => $office->name,
            'events' => $events,
            'includeOfficeColumn' => false,
            'showPostEndDetails' => false,
            'templateFonts' => $templateFonts,
            'advisoryDocumentRouteName' => 'office.events.documents.show',
        ])->setOption('chroot', $templateFonts['chroot'])
            ->setOption('enable_font_subsetting', true)
            ->setPaper([0, 0, 612, 936])
            ->download('office-event-report-' . now()->format('Ymd-His') . '.pdf');
    }
}
