<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCollege;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use BelongsToCollege, HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_COLLEGE_ADMIN = 'college_admin';

    /**
     * The two administrator roles.
     *
     * @var list<string>
     */
    public const ADMIN_ROLES = [self::ROLE_SUPER_ADMIN, self::ROLE_COLLEGE_ADMIN];

    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'employee_student_id',
        'email',
        'contact_number',
        'password',
        'role',
        'college_id',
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
        self::ROLE_SUPER_ADMIN => 'Super Administrator',
        self::ROLE_COLLEGE_ADMIN => 'College Administrator',
        'faculty' => 'Faculty',
        'student' => 'Student',
    ];

    /**
     * Students sign in with their student ID at this domain, for example
     * 2401361@lnu.edu.ph.
     */
    public const STUDENT_EMAIL_DOMAIN = 'lnu.edu.ph';

    /**
     * Names of the three User Accounts pages, keyed by role. The
     * Administrators page lists both administrator roles.
     *
     * @var array<string, string>
     */
    public const ROLE_PAGES = [
        'admin' => 'Administrators',
        'faculty' => 'Faculty',
        'student' => 'Students',
    ];

    /**
     * The User Accounts page an account is listed on.
     */
    public static function pageFor(?string $role): string
    {
        return in_array($role, self::ADMIN_ROLES, true) ? 'admin' : (string) $role;
    }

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
     * A student's program.
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * The sections a student is in; an irregular student can be in several.
     */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class)->withTimestamps();
    }

    /**
     * The college a College Administrator manages.
     */
    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class);
    }

    /**
     * The faculty record (schedules, department) for a faculty account.
     */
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

    /**
     * Either administrator: the Super Administrator or a College Administrator.
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    /**
     * The Super Administrator administers the whole system.
     */
    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /**
     * A College Administrator manages only their own college.
     */
    public function isCollegeAdmin(): bool
    {
        return $this->role === self::ROLE_COLLEGE_ADMIN;
    }

    /**
     * The name of the role, with the college for a College Administrator,
     * for example "CAS Administrator".
     */
    public function roleLabel(): string
    {
        if ($this->isCollegeAdmin() && $this->college !== null) {
            return $this->college->college_code.' Administrator';
        }

        return self::ROLES[$this->role] ?? ucfirst((string) $this->role);
    }

    /**
     * Accounts a College Administrator manages: faculty of their college's
     * units and students of their college's programs. Never administrators.
     */
    public function scopeForCollege(Builder $query, int $collegeId): void
    {
        $query->where(fn (Builder $accounts) => $accounts
            ->where(fn (Builder $faculty) => $faculty
                ->where('role', 'faculty')
                ->whereHas('faculty', fn (Builder $record) => $record->forCollege($collegeId)))
            ->orWhere(fn (Builder $students) => $students
                ->where('role', 'student')
                ->whereHas('program', fn (Builder $program) => $program->forCollege($collegeId))));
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
            self::ROLE_SUPER_ADMIN, self::ROLE_COLLEGE_ADMIN => 'admin.dashboard',
            'faculty' => 'faculty.dashboard',
            'student' => 'student.dashboard',
            default => null,
        };
    }
}
