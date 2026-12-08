<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCollege;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Subject extends Model
{
    use BelongsToCollege, HasFactory;

    protected $fillable = [
        'subject_code',
        'subject_name',
        'description',
    ];

    public function classSessions()
    {
        return $this->hasMany(ClassSession::class);
    }

    /**
     * Year levels in a prospectus.
     *
     * @var array<int, string>
     */
    public const YEAR_LEVELS = [1 => 'First Year', 2 => 'Second Year', 3 => 'Third Year', 4 => 'Fourth Year', 5 => 'Fifth Year'];

    /**
     * Terms of a school year; 3 is the summer term.
     *
     * @var array<int, string>
     */
    public const SEMESTERS = [1 => 'First Semester', 2 => 'Second Semester', 3 => 'Summer'];

    /**
     * Programs that take this subject. A GE subject usually belongs to all of
     * them. Each link says where the subject sits in that program's prospectus.
     */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class)->withPivot(['year_level', 'semester'])->withTimestamps();
    }

    /**
     * "First Year · First Semester", or null when the year isn't set.
     */
    public static function termLabel(?int $yearLevel, ?int $semester): ?string
    {
        if ($yearLevel === null) {
            return null;
        }

        return trim((self::YEAR_LEVELS[$yearLevel] ?? "Year {$yearLevel}").($semester ? ' · '.(self::SEMESTERS[$semester] ?? '') : ''), ' ·');
    }

    /**
     * A course code in one standard form, with its parts joined by dashes, so
     * "it 110", "IT110" and "IT-110" are the same subject, as are "PathFit 1"
     * and "PATHFIT-1", or "NSTP CWTS 1" and "NSTP-CWTS-1".
     */
    public static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if (preg_match('/^([A-Z]{2,10}(?:[\s\-–—]+[A-Z]{2,8})?)\s*[-–—.]?\s*(\d{1,4}[A-Z]?|IV|V?I{1,3})$/u', $code, $match)) {
            $prefix = preg_replace('/[\s\-–—]+/u', '-', $match[1]);

            // PATHFIT is sometimes written as two words ("PATH Fit 1").
            if ($prefix === 'PATH-FIT') {
                $prefix = 'PATHFIT';
            }

            return $prefix.'-'.$match[2];
        }

        return preg_replace('/\s+/', ' ', $code);
    }

    /**
     * Subjects linked to at least one of the college's programs.
     */
    public function scopeForCollege(Builder $query, int $collegeId): void
    {
        $query->whereHas('programs', fn (Builder $program) => $program->forCollege($collegeId));
    }
}
