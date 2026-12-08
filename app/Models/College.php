<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCollege;
use Database\Factories\CollegeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A college such as the College of Education (COE), grouping degree programs.
 */
class College extends Model
{
    use BelongsToCollege;

    /** @use HasFactory<CollegeFactory> */
    use HasFactory;

    protected $fillable = [
        'college_code',
        'college_name',
    ];

    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    /**
     * The College Administrators of this college.
     */
    public function administrators(): HasMany
    {
        return $this->hasMany(User::class)->where('role', User::ROLE_COLLEGE_ADMIN);
    }

    /**
     * Only the college itself.
     */
    public function scopeForCollege(Builder $query, int $collegeId): void
    {
        $query->whereKey($collegeId);
    }
}
