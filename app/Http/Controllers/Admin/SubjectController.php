<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\Subject;
use App\Rules\InAdminsCollege;
use Illuminate\Http\Request;

class SubjectController extends Controller
{
    /**
     * @return array<string, list<string>>
     */
    private function termRules(): array
    {
        return [
            'year_level' => ['nullable', 'integer', 'in:'.implode(',', array_keys(Subject::YEAR_LEVELS))],
            'semester' => ['nullable', 'integer', 'in:'.implode(',', array_keys(Subject::SEMESTERS))],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{year_level: int|null, semester: int|null}
     */
    private function term(array $validated): array
    {
        return [
            'year_level' => filled($validated['year_level'] ?? null) ? (int) $validated['year_level'] : null,
            'semester' => filled($validated['semester'] ?? null) ? (int) $validated['semester'] : null,
        ];
    }

    /**
     * A College Administrator's subjects belong to at least one of their
     * college's programs, and only those programs can be chosen.
     *
     * @return array<string, list<mixed>>
     */
    private function programRules(Request $request): array
    {
        return [
            'programs' => [$request->user()->isCollegeAdmin() ? 'required' : 'nullable', 'array'],
            'programs.*' => ['integer', 'exists:programs,id', new InAdminsCollege(Program::class, $request->user())],
        ];
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'subject_code' => 'required|string|max:50|unique:subjects,subject_code',
            'subject_name' => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
            ...$this->programRules($request),
            ...$this->termRules(),
        ], ['programs.required' => 'Choose at least one of your programs.']);

        $subject = Subject::create($validated);
        $subject->programs()->sync(array_fill_keys($validated['programs'] ?? [], $this->term($validated)));

        return redirect()
            ->route('curriculum.index')
            ->with('success', 'Subject created successfully.');
    }

    public function update(Request $request, Subject $subject)
    {
        $validated = $request->validate([
            'subject_code' => [
                'required',
                'string',
                'max:50',
                'unique:subjects,subject_code,'.$subject->id,
            ],
            'subject_name' => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
            ...$this->programRules($request),
            'term_program' => 'nullable|integer',
            ...$this->termRules(),
        ], ['programs.required' => 'Choose at least one of your programs.']);

        $subject->update($validated);

        // The year and semester are for the program the subject was edited
        // under and for programs just added; other programs keep their own.
        $current = $subject->programs->keyBy('id');
        $links = [];

        foreach ($validated['programs'] ?? [] as $programId) {
            $kept = $current->get($programId);

            $links[$programId] = $kept !== null && (int) $programId !== (int) ($validated['term_program'] ?? 0)
                ? ['year_level' => $kept->pivot->year_level, 'semester' => $kept->pivot->semester]
                : $this->term($validated);
        }

        // A College Administrator only changes their own programs' links; the
        // subject stays in other colleges' programs.
        if ($request->user()->isCollegeAdmin()) {
            foreach ($current->reject(fn ($program) => (int) $program->college_id === (int) $request->user()->college_id) as $programId => $otherProgram) {
                $links[$programId] = ['year_level' => $otherProgram->pivot->year_level, 'semester' => $otherProgram->pivot->semester];
            }
        }

        $subject->programs()->sync($links);

        return redirect()
            ->route('curriculum.index')
            ->with('success', 'Subject updated successfully.');
    }

    public function destroy(Request $request, Subject $subject)
    {
        if ($request->user()->isCollegeAdmin() && $subject->programs()->where(fn ($query) => $query->whereNull('college_id')->orWhere('college_id', '!=', $request->user()->college_id))->exists()) {
            return redirect()
                ->route('curriculum.index')
                ->with('error', 'This subject is also in programs of another college, so it cannot be deleted. Remove it from your programs instead.');
        }

        if ($subject->classSessions()->exists()) {
            return redirect()
                ->route('curriculum.index')
                ->with(
                    'error',
                    'This subject cannot be deleted because it has class sessions.'
                );
        }

        $subject->delete();

        return redirect()
            ->route('curriculum.index')
            ->with('success', 'Subject deleted successfully.');
    }
}
