<?php

namespace App\Models;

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
        'event_for',
        'attention_to',
        'memo_path',
        'memo_original_name',
    ];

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
