<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCollege;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomSession extends Model
{
    use BelongsToCollege, HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    public const STATUS_TRANSFERRED = 'transferred';

    public const STATUS_NOT_HELD = 'not_held';

    /** Started by scanning the room's QR code. */
    public const STARTED_VIA_QR = 'qr';

    /** Started from Find a Room without scanning; the faculty member gives a reason. */
    public const STARTED_VIA_MANUAL = 'manual';

    /** Continued in a new room by a classroom transfer. */
    public const STARTED_VIA_TRANSFER = 'transfer';

    /** Started with the Start Session button of an approved room request. */
    public const STARTED_VIA_REQUEST = 'request';

    protected $fillable = [
        'room_id',
        'faculty_id',
        'class_session_id',
        'transferred_from_id',
        'status',
        'started_via',
        'manual_start_reason',
        'started_at',
        'ended_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * Keep active_room_id in sync with the status so the database's unique
     * index enforces a single active session per room.
     */
    protected static function booted(): void
    {
        static::saving(function (RoomSession $session): void {
            $session->active_room_id = $session->isActive() ? $session->room_id : null;
        });
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    /**
     * The session this one continues after a classroom transfer.
     */
    public function transferredFrom(): BelongsTo
    {
        return $this->belongsTo(RoomSession::class, 'transferred_from_id');
    }

    /**
     * @param  Builder<RoomSession>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Sessions started on that day. A range rather than DATE(started_at), so
     * the database can use its started_at indexes.
     *
     * @param  Builder<RoomSession>  $query
     */
    public function scopeOnDay(Builder $query, CarbonInterface $day): void
    {
        $query->whereBetween('started_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()]);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * How long the session lasted, or has lasted so far.
     */
    public function durationMinutes(): int
    {
        $end = $this->ended_at ?? ($this->isActive() ? now() : $this->started_at);

        return max(0, (int) $this->started_at->diffInMinutes($end));
    }

    public function wasStartedManually(): bool
    {
        return $this->started_via === self::STARTED_VIA_MANUAL;
    }

    /**
     * Determine if the faculty member's location may be shown on the faculty
     * locator at the given moment. Besides being active, the session must have
     * started that day and its scheduled class must not be over, so a session
     * the faculty member forgot to end stops revealing their location.
     */
    public function isLocatableAt(CarbonInterface $moment): bool
    {
        if (! $this->isActive() || ! $this->started_at->isSameDay($moment)) {
            return false;
        }

        return $this->classSession === null
            || $this->classSession->end_time->format('H:i:s') > $moment->format('H:i:s');
    }

    /**
     * Sessions of the college's faculty or of the college's classes.
     */
    public function scopeForCollege(Builder $query, int $collegeId): void
    {
        $query->where(fn (Builder $sessions) => $sessions
            ->whereHas('faculty', fn (Builder $faculty) => $faculty->forCollege($collegeId))
            ->orWhereHas('classSession', fn (Builder $class) => $class->forCollege($collegeId)));
    }
}
