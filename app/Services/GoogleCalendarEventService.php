<?php

namespace App\Services;

use App\Models\EventRequest;
use DomainException;
use Google\Client;
use Google\Exception as GoogleException;
use Google\Service\Calendar;
use Google\Service\Calendar\Event;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class GoogleCalendarEventService
{
    public function isConfigured(): bool
    {
        return (bool) (config('services.google.service_account_json') && config('services.google.calendar_id'));
    }

    public function insert(EventRequest $event): string
    {
        $service = $this->service();
        $googleEvent = $service->events->insert(config('services.google.calendar_id'), $this->googleEvent($event));

        return $googleEvent->getId();
    }

    public function update(string $eventId, EventRequest $event): void
    {
        $this->service()->events->update(
            config('services.google.calendar_id'),
            $eventId,
            $this->googleEvent($event)
        );
    }

    public function delete(string $eventId): void
    {
        $this->service()->events->delete(config('services.google.calendar_id'), $eventId);
    }

    private function service(): Calendar
    {
        if (! $this->isConfigured()) {
            throw new DomainException('Google Calendar sync is not configured, so this approved event cannot be changed.');
        }

        try {
            $client = new Client();
            $client->setAuthConfig(config('services.google.service_account_json'));
            $client->addScope(Calendar::CALENDAR);

            return new Calendar($client);
        } catch (GoogleException|InvalidArgumentException $exception) {
            Log::error('Google Calendar client initialization failed for Planning Office decision history.', [
                'message' => $exception->getMessage(),
            ]);

            throw new DomainException('Google Calendar could not be reached. The decision was not changed; please try again.', previous: $exception);
        }
    }

    public function insertForHistory(EventRequest $event): string
    {
        try {
            return $this->insert($event);
        } catch (GoogleException|InvalidArgumentException $exception) {
            Log::error('Google Calendar insert failed while restoring Planning Office event history.', [
                'event_request_id' => $event->id,
                'message' => $exception->getMessage(),
            ]);

            throw new DomainException('Google Calendar could not restore this approved event. No event changes were saved; please try again.', previous: $exception);
        }
    }

    public function updateForHistory(string $eventId, EventRequest $event): void
    {
        try {
            $this->update($eventId, $event);
        } catch (GoogleException|InvalidArgumentException $exception) {
            Log::error('Google Calendar update failed while changing a Planning Office event.', [
                'event_request_id' => $event->id,
                'google_event_id' => $eventId,
                'message' => $exception->getMessage(),
            ]);

            throw new DomainException('Google Calendar could not update this approved event. No event changes were saved; please try again.', previous: $exception);
        }
    }

    public function deleteForHistory(string $eventId, int $requestId): void
    {
        try {
            $this->delete($eventId);
        } catch (GoogleException|InvalidArgumentException $exception) {
            Log::error('Google Calendar delete failed while changing Planning Office event history.', [
                'event_request_id' => $requestId,
                'google_event_id' => $eventId,
                'message' => $exception->getMessage(),
            ]);

            throw new DomainException('Google Calendar could not remove this approved event. No event changes were saved; please try again.', previous: $exception);
        }
    }

    private function googleEvent(EventRequest $event): Event
    {
        return new Event([
            'summary' => $event->title,
            'location' => $event->venue_name,
            'description' => $event->description,
            'start' => [
                'dateTime' => date('c', strtotime($event->start_datetime)),
                'timeZone' => 'Asia/Manila',
            ],
            'end' => [
                'dateTime' => date('c', strtotime($event->end_datetime)),
                'timeZone' => 'Asia/Manila',
            ],
        ]);
    }
}
