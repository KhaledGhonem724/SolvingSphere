<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** One week of a training: a topic, a sheet of problems and maybe a session. */
class TrainingWeek extends Model
{
    protected $fillable = [
        'training_id', 'title', 'opens_at', 'session_at', 'session_minutes', 'place', 'slides_url', 'recording_url', 'attendance_at',
    ];

    protected $attributes = ['session_minutes' => 120];

    protected $casts = [
        'opens_at' => 'datetime', 'session_at' => 'datetime', 'attendance_at' => 'datetime', 'session_minutes' => 'integer',
    ];

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    public function problems(): BelongsToMany
    {
        return $this->belongsToMany(Problem::class, 'training_week_problem')->withPivot('position')->orderByPivot('position');
    }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'training_attendances', 'training_week_id', 'user_id')->withTimestamps();
    }

    public function isOpen(): bool
    {
        return $this->opens_at->isPast();
    }

    /** From the day of the session on. */
    public function canMarkAttendance(): bool
    {
        return $this->session_at !== null && $this->session_at->copy()->startOfDay()->isPast();
    }

    /** The day, the time and the place of its session, or null. */
    public function session(): ?array
    {
        return $this->session_at ? ['starts_at' => $this->session_at, 'ends_at' => $this->sessionEnd(), 'place' => $this->place] : null;
    }

    public function sessionEnd(): mixed
    {
        return $this->session_at?->copy()->addMinutes($this->session_minutes);
    }
}
