<?php

namespace App\Http\Controllers;

use App\Models\EventRequest;
use App\Models\PlanningOfficeAdvisory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OfficeCalendarViewerController extends Controller
{
    public function show()
    {
        $viewer = Auth::user();
        $parentOffice = $this->parentOffice($viewer);
        $events = EventRequest::where('status', 'approved')
            ->where(fn ($query) => $query
                ->where('email', $parentOffice->email)
                ->orWhere('is_university_wide', true)
                ->orWhereHas('recipients', fn ($recipients) => $recipients->whereKey([$parentOffice->id, $viewer->id])))
            ->orderBy('start_datetime')
            ->get()
            ->map(fn (EventRequest $event) => [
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
                'documents' => collect($event->digital_documents ?? [])
                    ->keys()
                    ->map(fn ($index) => [
                        'label' => 'Advisory Memo' . ($index > 0 ? ' ' . ($index + 1) : ''),
                        'url' => route('office.viewer-calendar.documents.show', [
                            'event' => $event->id,
                            'documentIndex' => $index + 1,
                        ]),
                    ])
                    ->all(),
            ])
            ->values();
        $advisories = PlanningOfficeAdvisory::query()
            ->with('creator')
            ->whereHas('recipients', fn ($recipients) => $recipients->whereKey([$parentOffice->id, $viewer->id]))
            ->orderByDesc('created_at')
            ->get();
        $advisoryNotifications = $viewer->notifiedAdvisories()
            ->orderByDesc('planning_office_advisories.created_at')
            ->get();
        $unreadAdvisoryNotifications = $advisoryNotifications
            ->filter(fn (PlanningOfficeAdvisory $advisory) => $advisory->pivot->read_at === null)
            ->values();
        $events = $events
            ->concat($advisories->map(fn (PlanningOfficeAdvisory $advisory) => [
                'title' => 'Advisory: ' . $advisory->subject,
                'start' => $advisory->effectiveStartDate()->toDateString(),
                'end' => $advisory->calendarEndExclusive(),
                'all_day' => true,
                'kind' => 'advisory',
                'description' => null,
                'venue' => null,
                'office' => $advisory->creator?->name ?? 'Planning Office',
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
                        'url' => route('office.viewer-calendar.advisories.memo', $advisory),
                    ]]
                    : [],
            ]))
            ->sortBy(fn (array $event) => Carbon::parse($event['start'])->getTimestamp())
            ->values();

        return view('office.calendar-viewer', compact(
            'viewer',
            'parentOffice',
            'events',
            'advisories',
            'advisoryNotifications',
            'unreadAdvisoryNotifications'
        ));
    }

    public function markAdvisoryNotificationsRead()
    {
        DB::table('planning_office_advisory_recipients')
            ->where('user_id', Auth::id())
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'updated_at' => now(),
            ]);

        return redirect()->route('office.viewer-calendar');
    }

    public function eventDocument(EventRequest $event, int $documentIndex)
    {
        $parentOffice = $this->parentOffice(Auth::user());
        abort_unless(
            $event->status === 'approved'
                && ($event->email === $parentOffice->email
                    || $event->is_university_wide
                    || $event->recipients()->whereKey([$parentOffice->id, Auth::id()])->exists()),
            404
        );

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
        $parentOffice = $this->parentOffice(Auth::user());
        abort_unless(
            $advisory->recipients()->whereKey([$parentOffice->id, Auth::id()])->exists(),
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

    private function parentOffice(User $viewer): User
    {
        return $viewer->parentOffice()
            ->where('role', 'office')
            ->firstOrFail();
    }
}
