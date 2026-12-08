<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Records a College Administrator may only see and change when they belong
 * to their own college. The model says how it belongs to a college in
 * scopeForCollege(); the Super Administrator sees every record.
 */
trait BelongsToCollege
{
    /**
     * Limit the query to records of the college.
     */
    abstract public function scopeForCollege(Builder $query, int $collegeId): void;

    /**
     * Limit the query to the records the user may manage: all of them for the
     * Super Administrator, their college's for a College Administrator.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isCollegeAdmin()) {
            $query->forCollege((int) $user->college_id);
        }
    }

    /**
     * Whether the user may see and manage this record.
     */
    public function isVisibleTo(User $user): bool
    {
        if (! $user->isCollegeAdmin()) {
            return true;
        }

        return static::query()->whereKey($this->getKey())->forCollege((int) $user->college_id)->exists();
    }
}
