<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PlanningOfficeAdvisory extends Model
{
    protected $fillable = [
        'created_by',
        'office_advisory_no',
        'series_text',
        'subject',
        'start_date',
        'end_date',
        'event_for',
        'attention_to',
        'memo_path',
        'memo_original_name',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function effectiveStartDate(): Carbon
    {
        return Carbon::parse($this->start_date ?? $this->created_at ?? now());
    }

    public function effectiveEndDate(): Carbon
    {
        return Carbon::parse($this->end_date ?? $this->start_date ?? $this->created_at ?? now());
    }

    public function calendarEndExclusive(): string
    {
        return $this->effectiveEndDate()->addDay()->toDateString();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'planning_office_advisory_recipients')
            ->withPivot('read_at')
            ->withTimestamps();
    }
}
