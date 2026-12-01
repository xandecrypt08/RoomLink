<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A class section such as AI31, belonging to a program.
 */
class Section extends Model
{
    use HasFactory;

    protected $fillable = [
        'program_id',
        'section_name',
        'description',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function classSessions()
    {
        return $this->hasMany(ClassSession::class);
    }

    /**
     * Give a section without a program the one its subjects belong to. A
     * subject shared by several programs (a GE subject) counts for less, and
     * nothing is assigned when two programs are equally likely.
     */
    public function assignProgramIfUnknown(): void
    {
        if ($this->program_id !== null) {
            return;
        }

        $weights = [];

        $subjects = Subject::with('programs:id')
            ->whereIn('id', $this->classSessions()->select('subject_id'))
            ->get();

        foreach ($subjects as $subject) {
            foreach ($subject->programs as $program) {
                $weights[$program->id] = ($weights[$program->id] ?? 0) + 1 / $subject->programs->count();
            }
        }

        if ($weights === []) {
            return;
        }

        arsort($weights);
        $best = array_key_first($weights);
        $scores = array_values($weights);

        if (count($scores) === 1 || $scores[0] > $scores[1]) {
            $this->forceFill(['program_id' => $best])->saveQuietly();
        }
    }
}
