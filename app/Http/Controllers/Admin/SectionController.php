<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\Section;
use App\Rules\InAdminsCollege;
use Illuminate\Http\Request;

class SectionController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'section_name' => 'required|string|max:100|unique:sections,section_name',
            'program_id' => $this->programRule($request),
            'description' => 'nullable|string|max:500',
        ]);

        Section::create($validated);

        return redirect()
            ->route('schedules.index')
            ->with('success', 'Section created successfully.');
    }

    public function update(Request $request, Section $section)
    {
        $validated = $request->validate([
            'section_name' => [
                'required',
                'string',
                'max:100',
                'unique:sections,section_name,'.$section->id,
            ],
            'program_id' => $this->programRule($request),
            'description' => 'nullable|string|max:500',
        ]);

        $section->update($validated);

        return redirect()
            ->route('schedules.index')
            ->with('success', 'Section updated successfully.');
    }

    /**
     * A College Administrator's sections belong to one of their college's programs.
     *
     * @return list<mixed>
     */
    private function programRule(Request $request): array
    {
        return [
            $request->user()->isCollegeAdmin() ? 'required' : 'nullable',
            'integer',
            'exists:programs,id',
            new InAdminsCollege(Program::class, $request->user()),
        ];
    }

    public function destroy(Section $section)
    {
        if ($section->classSessions()->exists()) {
            return redirect()
                ->route('schedules.index')
                ->with(
                    'error',
                    'This section cannot be deleted because it has class sessions.'
                );
        }

        $section->delete();

        return redirect()
            ->route('schedules.index')
            ->with('success', 'Section deleted successfully.');
    }
}
