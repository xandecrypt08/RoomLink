<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'employee_student_id',
        'email',
        'contact_number',
        'password',
        'role',
        'is_active',
        'department',
        'program_id',
        'profile_photo',
    ];

    /**
     * Roles an account can have, keyed by the stored value.
     *
     * @var array<string, string>
     */
    public const ROLES = [
        'admin' => 'Administrator',
        'faculty' => 'Faculty',
        'student' => 'Student',
    ];

    /**
     * Students sign in with their student ID at this domain, for example
     * 2401361@lnu.edu.ph.
     */
    public const STUDENT_EMAIL_DOMAIN = 'lnu.edu.ph';

    /**
     * Names of the three User Accounts pages, keyed by role.
     *
     * @var array<string, string>
     */
    public const ROLE_PAGES = [
        'admin' => 'Administrators',
        'faculty' => 'Faculty',
        'student' => 'Students',
    ];

    /**
     * Match the column default so new, unsaved users are active.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    // Display full name anywhere in the system
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * The faculty record (schedules, department) for a faculty account.
     */
    /**
     * A student's program.
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function faculty(): HasOne
    {
        return $this->hasOne(Faculty::class);
    }

    /**
     * This account's faculty record, linked or created from the account's
     * details if it has none, so a faculty member can add their own classes.
     *
     * Null for other roles, or when the employee number already belongs to
     * another account's record, which the administrator has to sort out.
     */
    public function ensureFacultyRecord(): ?Faculty
    {
        if (! $this->isFaculty() || $this->faculty !== null) {
            return $this->isFaculty() ? $this->faculty : null;
        }

        $record = Faculty::where('employee_id', $this->employee_student_id)->first();

        if ($record !== null && $record->user_id !== null) {
            return null;
        }

        if ($record !== null) {
            $record->update(['user_id' => $this->id]);
        } else {
            $record = Faculty::create([
                'user_id' => $this->id,
                'employee_id' => $this->employee_student_id,
                'first_name' => $this->first_name,
                'middle_name' => $this->middle_name,
                'last_name' => $this->last_name,
                'email' => Faculty::where('email', $this->email)->exists() ? null : $this->email,
                'department' => $this->department,
            ]);
        }

        $this->setRelation('faculty', $record);

        return $record;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isFaculty(): bool
    {
        return $this->role === 'faculty';
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    /**
     * A student's email address: their student ID at the university domain.
     */
    public static function studentEmail(string $studentId): string
    {
        return mb_strtolower(trim($studentId)).'@'.self::STUDENT_EMAIL_DOMAIN;
    }

    /**
     * Profile fields this user may change on their own profile page.
     *
     * A faculty member's name and employee number identify them in schedules
     * and records, so only the administrator changes those; faculty keep their
     * contact details up to date. Students and administrators can change all
     * of their own details. The role and account status are never self-edited.
     *
     * @return list<string>
     */
    public function editableProfileFields(): array
    {
        if ($this->isFaculty()) {
            return ['email', 'contact_number'];
        }

        return ['first_name', 'middle_name', 'last_name', 'employee_student_id', 'email', 'contact_number', 'department'];
    }

    /**
     * Address of the profile photo, or null when there is none. The photo's
     * file name changes with every upload, so browsers never show an old one.
     */
    public function profilePhotoUrl(): ?string
    {
        return $this->profile_photo ? route('profile.photo', ['user' => $this, 'v' => md5($this->profile_photo)]) : null;
    }

    /**
     * Name of the dashboard route for this user's role, or null if the role is not recognised.
     */
    public function dashboardRoute(): ?string
    {
        return match ($this->role) {
            'admin' => 'admin.dashboard',
            'faculty' => 'faculty.dashboard',
            'student' => 'student.dashboard',
            default => null,
        };
    }
}
