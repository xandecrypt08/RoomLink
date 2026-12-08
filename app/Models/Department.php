<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCollege;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A faculty unit or department of a college, such as the BSIT Unit Faculty,
 * optionally in a group within the college (for example Secondary Education
 * Faculty).
 */
class Department extends Model
{
    use BelongsToCollege;

    /** @use HasFactory<DepartmentFactory> */
    use HasFactory;

    protected $fillable = [
        'college_id',
        'department_group',
        'department_name',
    ];

    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class);
    }

    public function faculties(): HasMany
    {
        return $this->hasMany(Faculty::class);
    }

    /**
     * Units in the order they are listed: by college (in the order the
     * colleges were added), then in the order the units were added, which
     * keeps each group together.
     */
    public function scopeInListOrder(Builder $query): void
    {
        $query->orderBy('departments.college_id')->orderBy('departments.id');
    }

    /**
     * The college's faculty units.
     */
    public function scopeForCollege(Builder $query, int $collegeId): void
    {
        $query->where('college_id', $collegeId);
    }
}
