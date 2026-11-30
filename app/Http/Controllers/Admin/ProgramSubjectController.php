<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\Subject;
use App\Support\SelectedTerm;
use App\Support\SubjectImport\ImportChecks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A program's subjects edited together, laid out like its prospectus (and
 * like the import review): codes and titles, year and semester groups, new
 * subjects, and subjects taken out of the program, saved at once.
 */
class ProgramSubjectController extends Controller
{
    public function edit(Request $request, Program $program): View
    {
        // After a failed save, show what was typed instead of what is stored.
        $rows = is_array($request->old('rows'))
            ? $this->submittedRows($request->old('rows'), $program)
            : $this->storedRows($program);

        // The same checks as an import review, mapped back to each row's own number.
        $keys = $rows->keys()->all();
        $notes = collect(app(ImportChecks::class)->check($rows->map(fn (array $row) => [
            'code' => Subject::normalizeCode($row['code']),
            'title' => $row['title'],
            'year_level' => $row['year_level'],
            'semester' => $row['semester'],
        ])->values()->all()))->mapWithKeys(fn (array $rowNotes, int $position) => [$keys[$position] => $rowNotes])->all();

        return view('admin.programs.subjects', [
            'program' => $program,
            'rows' => $rows,
            'notes' => $notes,
        ]);
    }

    public function update(Request $request, Program $program): RedirectResponse
    {
        $validated = $request->validate([
            'rows' => ['required', 'array'],
            'rows.*.id' => ['nullable', 'integer', 'exists:subjects,id'],
            'rows.*.keep' => ['nullable', 'boolean'],
            'rows.*.code' => ['required_with:rows.*.keep', 'nullable', 'string', 'max:50'],
            'rows.*.title' => ['required_with:rows.*.keep', 'nullable', 'string', 'max:150'],
            'rows.*.year_level' => ['nullable', 'integer', 'in:'.implode(',', array_keys(Subject::YEAR_LEVELS))],
            'rows.*.semester' => ['nullable', 'integer', 'in:'.implode(',', array_keys(Subject::SEMESTERS))],
        ], [
            'rows.*.code.required_with' => 'Every subject needs a Course No.',
            'rows.*.title.required_with' => 'Every subject needs a Descriptive Title.',
        ]);

        $rows = collect($validated['rows'])->map(fn (array $row) => [
            ...$row,
            'code' => filled($row['code'] ?? null) ? Subject::normalizeCode($row['code']) : null,
        ]);

        $this->rejectRepeatedCodes($rows);

        [$added, $updated, $removed] = DB::transaction(fn (): array => $this->save($program, $rows));

        return redirect()
            ->route('curriculum.index', ['program' => $program->id])
            ->with('success', "{$program->program_code} subjects saved: {$updated} kept, {$added} added, {$removed} removed.");
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{0: int, 1: int, 2: int} added, updated and removed
     */
    private function save(Program $program, Collection $rows): array
    {
        $current = $program->subjects()->get()->keyBy('id');
        $added = 0;
        $updated = 0;
        $removed = 0;

        foreach ($rows as $index => $row) {
            $term = [
                'year_level' => filled($row['year_level'] ?? null) ? (int) $row['year_level'] : null,
                'semester' => filled($row['semester'] ?? null) ? (int) $row['semester'] : null,
            ];
            $subject = isset($row['id']) ? $current->get($row['id']) : null;

            if (empty($row['keep'])) {
                if ($subject !== null) {
                    $program->subjects()->detach($subject->id);
                    $removed++;

                    // Nothing else uses it any more: it goes, unless it has classes.
                    if (! $subject->programs()->exists() && ! $subject->classSessions()->exists()) {
                        $subject->delete();
                    }
                }

                continue;
            }

            $other = Subject::where('subject_code', $row['code'])->when($subject, fn ($query) => $query->whereKeyNot($subject->id))->first();

            if ($subject !== null) {
                if ($other !== null) {
                    throw ValidationException::withMessages(["rows.{$index}.code" => "{$row['code']} is already used by another subject, {$other->subject_name}."]);
                }

                $subject->update(['subject_code' => $row['code'], 'subject_name' => trim($row['title'])]);
                $program->subjects()->updateExistingPivot($subject->id, $term);
                $updated++;

                continue;
            }

            // A new row: an existing subject with that code joins the program as it is.
            $subject = $other ?? Subject::create(['subject_code' => $row['code'], 'subject_name' => trim($row['title'])]);
            $program->subjects()->syncWithoutDetaching([$subject->id => $term]);
            $added++;
        }

        return [$added, $updated, $removed];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function rejectRepeatedCodes(Collection $rows): void
    {
        $seen = [];

        foreach ($rows as $index => $row) {
            if (empty($row['keep']) || $row['code'] === null) {
                continue;
            }

            if (isset($seen[$row['code']])) {
                throw ValidationException::withMessages(["rows.{$index}.code" => "{$row['code']} is listed twice."]);
            }

            $seen[$row['code']] = true;
        }
    }

    /**
     * The program's subjects as table rows, in prospectus order.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function storedRows(Program $program): Collection
    {
        return $program->subjects()
            ->with('programs:id,program_code')
            ->withCount(['classSessions' => fn ($query) => $query->inTerm(SelectedTerm::get())])
            ->get()
            ->sortBy(fn (Subject $subject) => sprintf('%d-%d-%s', $subject->pivot->year_level ?? 9, $subject->pivot->semester ?? 9, $subject->subject_code))
            ->values()
            ->map(fn (Subject $subject) => [
                'id' => $subject->id,
                'code' => $subject->subject_code,
                'title' => $subject->subject_name,
                'year_level' => $subject->pivot->year_level,
                'semester' => $subject->pivot->semester,
                'import' => true,
                'shared_with' => $subject->programs->where('id', '!=', $program->id)->pluck('program_code')->all(),
                'class_sessions' => $subject->class_sessions_count,
            ]);
    }

    /**
     * Rows as they were sent, for showing the page again after a failed save.
     *
     * @param  array<int|string, mixed>  $submitted
     * @return Collection<int, array<string, mixed>>
     */
    private function submittedRows(array $submitted, Program $program): Collection
    {
        $subjects = Subject::with('programs:id,program_code')->whereKey(collect($submitted)->pluck('id')->filter())->get()->keyBy('id');

        // Keys are kept: they are the row numbers error messages refer to.
        return collect($submitted)->map(fn ($row) => [
            'id' => filled($row['id'] ?? null) ? (int) $row['id'] : null,
            'code' => (string) ($row['code'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'year_level' => filled($row['year_level'] ?? null) ? (int) $row['year_level'] : null,
            'semester' => filled($row['semester'] ?? null) ? (int) $row['semester'] : null,
            'import' => ! empty($row['keep']),
            'shared_with' => $subjects->get($row['id'] ?? 0)?->programs->where('id', '!=', $program->id)->pluck('program_code')->all() ?? [],
            'class_sessions' => 0,
        ]);
    }
}
