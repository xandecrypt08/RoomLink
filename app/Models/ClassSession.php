<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCollege;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassSession extends Model
{
    use BelongsToCollege, HasFactory;

    protected $table = 'class_sessions';

    protected $fillable = [
        'academic_term_id',
        'room_id',
        'faculty_id',
        'subject_id',
        'section_id',
        'day',
        'start_time',
        'end_time',
        'status',
        'description',
    ];

    protected $casts = [
        'start_time' => 'datetime:H:i',
        'end_time' => 'datetime:H:i',
    ];

    /**
     * Full day names keyed by the codes stored in the day column.
     *
     * @var array<string, string>
     */
    public const DAY_NAMES = [
        'M' => 'Monday',
        'T' => 'Tuesday',
        'W' => 'Wednesday',
        'Th' => 'Thursday',
        'F' => 'Friday',
        'S' => 'Saturday',
        'Su' => 'Sunday',
    ];

    protected static function booted(): void
    {
        static::creating(function (ClassSession $session): void {
            $session->academic_term_id ??= AcademicTerm::current()->id;
        });

        // A new section takes its program from the subjects taught to it.
        static::saved(function (ClassSession $session): void {
            if ($session->section_id !== null) {
                Section::find($session->section_id)?->assignProgramIfUnknown();
            }
        });
    }

    /**
     * Only the term's classes.
     */
    public function scopeInTerm(Builder $query, AcademicTerm $term): void
    {
        $query->where('academic_term_id', $term->id);
    }

    /**
     * Only classes of the term running now.
     */
    public function scopeInCurrentTerm(Builder $query): void
    {
        $query->where('academic_term_id', AcademicTerm::current()->id);
    }

    /**
     * Only classes nobody started in time that day, whose rooms were released.
     */
    public function scopeReleasedOn(Builder $query, CarbonInterface $date): void
    {
        $query->whereHas('roomSessions', fn (Builder $sessions) => $sessions
            ->where('status', RoomSession::STATUS_NOT_STARTED)
            ->onDay($date));
    }

    /**
     * Leave out classes whose rooms were released that day.
     */
    public function scopeNotReleasedOn(Builder $query, CarbonInterface $date): void
    {
        $query->whereDoesntHave('roomSessions', fn (Builder $sessions) => $sessions
            ->where('status', RoomSession::STATUS_NOT_STARTED)
            ->onDay($date));
    }

    /**
     * The full day name for display, e.g. "Monday" for "M".
     */
    public function getDayNameAttribute(): string
    {
        return self::DAY_NAMES[$this->day] ?? (string) $this->day;
    }

    /**
     * Order sessions Monday through Sunday, then by start time.
     *
     * Uses a CASE expression so it works on both MySQL and SQLite.
     */
    public function scopeOrderedByWeek(Builder $query): void
    {
        $cases = collect(array_keys(self::DAY_NAMES))
            ->map(fn (string $code, int $position): string => "WHEN '{$code}' THEN {$position}")
            ->implode(' ');

        $query->orderByRaw("CASE day {$cases} ELSE 99 END")
            ->orderBy('start_time');
    }

    /**
     * Convert a date to the day code stored in the day column
     * (M, T, W, Th, F, S, Su).
     */
    public static function dayCodeFor(CarbonInterface $date): string
    {
        return [
            'Mon' => 'M',
            'Tue' => 'T',
            'Wed' => 'W',
            'Thu' => 'Th',
            'Fri' => 'F',
            'Sat' => 'S',
            'Sun' => 'Su',
        ][$date->format('D')];
    }

    /**
     * Determine if the session is running at the given moment's time of day.
     */
    public function isOngoingAt(CarbonInterface $moment): bool
    {
        $time = $moment->format('H:i:s');

        return $this->start_time->format('H:i:s') <= $time
            && $this->end_time->format('H:i:s') > $time;
    }

    /**
     * When the class starts on that date.
     */
    public function startsOn(CarbonInterface $date): CarbonInterface
    {
        return $date->copy()->setTimeFromTimeString($this->start_time->format('H:i:s'));
    }

    public function roomSessions(): HasMany
    {
        return $this->hasMany(RoomSession::class);
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function faculty()
    {
        return $this->belongsTo(Faculty::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * Classes taught by the college's faculty or held for its sections.
     */
    public function scopeForCollege(Builder $query, int $collegeId): void
    {
        $query->where(fn (Builder $classes) => $classes
            ->whereHas('faculty', fn (Builder $faculty) => $faculty->forCollege($collegeId))
            ->orWhereHas('section', fn (Builder $section) => $section->forCollege($collegeId)));
    }
}
