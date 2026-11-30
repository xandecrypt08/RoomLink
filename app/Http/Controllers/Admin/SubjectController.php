<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subject;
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

    public function store(Request $request)
    {
        $validated = $request->validate([
            'subject_code' => 'required|string|max:50|unique:subjects,subject_code',
            'subject_name' => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
            'programs' => 'nullable|array',
            'programs.*' => 'integer|exists:programs,id',
            ...$this->termRules(),
        ]);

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
            'programs' => 'nullable|array',
            'programs.*' => 'integer|exists:programs,id',
            'term_program' => 'nullable|integer',
            ...$this->termRules(),
        ]);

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

        $subject->programs()->sync($links);

        return redirect()
            ->route('curriculum.index')
            ->with('success', 'Subject updated successfully.');
    }

    public function destroy(Subject $subject)
    {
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
