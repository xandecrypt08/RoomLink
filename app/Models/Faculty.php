<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCollege;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Faculty extends Model
{
    use BelongsToCollege, HasFactory;

    protected $fillable = [
        'user_id',
        'employee_id',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'contact_number',
        'department',
        'department_id',
    ];

    protected $appends = [
        'full_name',
    ];

    /**
     * Link a new or edited faculty record to the faculty login account
     * with the same employee ID, if it is not linked yet. Once saved, the
     * record's details are copied to its account.
     */
    protected static function booted(): void
    {
        // The department text follows the chosen unit, so searches and the
        // login account show it.
        static::saving(function (Faculty $faculty): void {
            if ($faculty->isDirty('department_id')) {
                $faculty->department = $faculty->department_id
                    ? Department::whereKey($faculty->department_id)->value('department_name')
                    : null;
            }
        });

        static::saving(function (Faculty $faculty): void {
            if ($faculty->user_id !== null) {
                return;
            }

            $faculty->user_id = User::query()
                ->where('role', 'faculty')
                ->where('employee_student_id', $faculty->employee_id)
                ->whereDoesntHave('faculty')
                ->value('id');
        });

        static::saved(fn (Faculty $faculty) => $faculty->syncAccount());
    }

    /**
     * The faculty unit this member belongs to. Named so it doesn't clash with
     * the department text.
     */
    public function departmentUnit(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    /**
     * The account details that follow this record: the Faculty page is where
     * a faculty member's name, employee number, email, contact number and
     * department are kept.
     *
     * @return array{first_name: string, middle_name: string|null, last_name: string, employee_student_id: string, contact_number: string|null, department: string|null, email?: string}
     */
    public function accountDetails(): array
    {
        $details = [
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'employee_student_id' => $this->employee_id,
            'contact_number' => $this->contact_number,
            'department' => $this->department,
        ];

        // An account must have an email, so a record without one leaves it as it is.
        if (filled($this->email)) {
            $details['email'] = $this->email;
        }

        return $details;
    }

    /**
     * Copy this record's details to its login account. A value another
     * account already uses is left out rather than failing the save; the
     * forms check for that before saving.
     */
    public function syncAccount(): void
    {
        $user = $this->user_id ? User::find($this->user_id) : null;

        if ($user === null) {
            return;
        }

        $details = $this->accountDetails();

        foreach (['employee_student_id', 'email'] as $unique) {
            if (isset($details[$unique]) && User::whereKeyNot($user->id)->where($unique, $details[$unique])->exists()) {
                unset($details[$unique]);
            }
        }

        $user->update($details);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim(
            $this->first_name.' '.
            ($this->middle_name ? $this->middle_name.' ' : '').
            $this->last_name
        );
    }

    public function classSessions()
    {
        return $this->hasMany(ClassSession::class);
    }

    public function roomSessions(): HasMany
    {
        return $this->hasMany(RoomSession::class);
    }

    public function temporaryClassroomRequests(): HasMany
    {
        return $this->hasMany(TemporaryClassroomRequest::class, 'requester_id');
    }

    public function incomingTemporaryClassroomRequests(): HasMany
    {
        return $this->hasMany(TemporaryClassroomRequest::class, 'scheduled_faculty_id');
    }

    /**
     * Faculty members in the college's faculty units.
     */
    public function scopeForCollege(Builder $query, int $collegeId): void
    {
        $query->whereHas('departmentUnit', fn (Builder $unit) => $unit->where('college_id', $collegeId));
    }
}
