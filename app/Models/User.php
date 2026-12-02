<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'must_change_password', 'role', 'campus', 'parent_office_id', 'contact_person', 'contact_number'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** PSU campuses used by event forms and calendar filters. */
    public const CAMPUSES = [
        'Alaminos Campus',
        'Asingan Campus',
        'Bayambang Campus',
        'Binmaley Campus',
        'Infanta Campus',
        'Lingayen Campus',
        'San Carlos Campus',
        'Santa Maria Campus',
        'Urdaneta Campus',
    ];

    /** University offices shown in public and office event filters. */
    public const UNIVERSITY_OFFICE_ACCOUNT_LABELS = [
        'op@psu.local' => 'OFFICE OF THE PRESIDENT (OP)',
        'ovpaass@psu.local' => 'OFFICE OF THE VICE PRESIDENT FOR ACADEMICS AND STUDENT SERVICES (OVPASS)',
        'ovprei@psu.local' => 'OFFICE OF THE VICE PRESIDENT FOR RESEARCH, EXTENSION, AND INNOVATION (OVPREI)',
        'ovpafm@psu.local' => 'OFFICE OF THE VICE PRESIDENT FOR ADMINISRATION AND FINANCE MANAGEMENT (OVPAFM)',
        'ovpqa@psu.local' => 'OFFICE OF THE VICE PRESIDENT FOR QUALITY ASSURANCE (OVPQA)',
        'ovplia@psu.local' => 'OFFICE OF THE VICE PRESIDENT FOR LOCAL & INTERNATIONAL AFFAIRS (OVPLIA)',
    ];

    /** Office accounts included in Planning Office reporting and dashboard filters. */
    public const PLANNING_OFFICE_ACCOUNT_LABELS = [
        ...self::UNIVERSITY_OFFICE_ACCOUNT_LABELS,
        'alaminos@psu.local' => 'PSU Alaminos Campus',
        'binmaley@psu.local' => 'PSU Binmaley Campus',
        'lingayen@psu.local' => 'PSU Lingayen Campus',
    ];

    /** Campuses with their own office account. */
    public const MAIN_CAMPUSES = ['Alaminos Campus', 'Binmaley Campus', 'Lingayen Campus'];

    /**
     * Group for university-level offices (OP, the VP offices, SAS, OUS) that aren't tied to one campus.
     */
    public const UNIVERSITY_OFFICES = 'University Offices';

    /** Groups available when assigning an office account to a campus or university-wide group. */
    public const OFFICE_GROUPS = [self::UNIVERSITY_OFFICES, ...self::MAIN_CAMPUSES];

    /** Planning Office sidebar combines the main campus accounts into the University Offices group. */
    public const SIDEBAR_OFFICE_GROUPS = [self::UNIVERSITY_OFFICES];

    /**
     * Is this account tied to one campus? University Offices (and offices with no campus set)
     * are university-wide.
     */
    public function isCampusOffice(): bool
    {
        return in_array($this->campus, self::CAMPUSES, true);
    }

    public function parentOffice(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_office_id');
    }

    public function notifiedEvents(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(EventRequest::class, 'event_request_recipients')
            ->withPivot('read_at', 'notification_kind')
            ->withTimestamps();
    }

    public function notifiedAdvisories(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(PlanningOfficeAdvisory::class, 'planning_office_advisory_recipients')
            ->withPivot('read_at')
            ->withTimestamps();
    }

    /**
     * Can this account see an event held at the given campus?
     * University-wide offices see everything; a campus office sees its own campus
     * and university-wide ("All Campus") events only.
     */
    public function canSeeCampusEvent(?string $eventCampus): bool
    {
        if (! $this->isCampusOffice()) {
            return true;
        }

        return $eventCampus === null
            || $eventCampus === 'All Campus'
            || $eventCampus === $this->campus;
    }

    /**
     * Guess a campus from free text such as a venue name ("Lingayen Gym" → "Lingayen Campus").
     */
    public static function campusFromText(?string $text): ?string
    {
        $text = strtolower($text ?? '');
        if ($text === '') {
            return null;
        }

        foreach (self::CAMPUSES as $campus) {
            $short = strtolower(str_replace(' Campus', '', $campus));
            $aliases = [$short, str_replace(' ', '', $short)];
            if ($short === 'santa maria') {
                $aliases[] = 'sta. maria';
                $aliases[] = 'sta maria';
            }

            foreach ($aliases as $alias) {
                if (str_contains($text, $alias)) {
                    return $campus;
                }
            }
        }

        return null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }
}
