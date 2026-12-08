<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\College;
use App\Models\Program;
use App\Models\Subject;
use App\Support\SelectedTerm;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Colleges, their programs and the subjects on one page. Adding, editing and
 * deleting are handled by the controller of each record, which return here.
 */
class CurriculumController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $programs = Program::with('college')->visibleTo($user)->withCount('subjects')->inListOrder()->get();

        $subjects = Subject::visibleTo($user)->with(['programs' => fn ($query) => $query->inListOrder()])
            ->withCount(['classSessions' => fn ($query) => $query->inTerm(SelectedTerm::get())])
            ->orderBy('subject_code')
            ->get();

        // The full list, program by program like a prospectus: by year level and
        // semester, then code. A shared subject is under each of its programs.
        $subjectGroups = $programs->map(fn (Program $program): array => [
            'program' => $program,
            'subjects' => $subjects
                ->filter(fn (Subject $subject) => $subject->programs->contains($program))
                ->sortBy(function (Subject $subject) use ($program): string {
                    $pivot = $subject->programs->firstWhere('id', $program->id)->pivot;

                    return sprintf('%d-%d-%s', $pivot->year_level ?? 9, $pivot->semester ?? 9, $subject->subject_code);
                })
                ->values(),
        ]);

        $withoutProgram = $subjects->filter(fn (Subject $subject) => $subject->programs->isEmpty())->values();

        if ($withoutProgram->isNotEmpty()) {
            $subjectGroups->push(['program' => null, 'subjects' => $withoutProgram]);
        }

        $colleges = College::visibleTo($user)->orderBy('id')->get();
        $programsByCollege = $programs->groupBy(fn (Program $program) => $program->college_id ?? 0)->toBase();

        // One tab per college; programs without a college, and subjects without
        // a program, get a tab of their own when there are any.
        $tabs = $colleges->map(fn (College $college) => [
            'key' => (string) $college->id,
            'label' => $college->college_code,
            'title' => $college->college_name,
            'count' => $programsByCollege->get($college->id, collect())->count(),
        ]);

        if ($programsByCollege->has(0)) {
            $tabs->push(['key' => 'other', 'label' => 'Other programs', 'title' => 'Programs without a college', 'count' => $programsByCollege->get(0)->count()]);
        }

        if ($withoutProgram->isNotEmpty()) {
            $tabs->push(['key' => 'none', 'label' => 'No program yet', 'title' => 'Subjects without a program', 'count' => $withoutProgram->count()]);
        }

        $tab = $this->tab($request, $tabs, $programs);
        $inTab = fn (?Program $program): bool => match ($tab) {
            'none' => $program === null,
            'other' => $program !== null && $program->college_id === null,
            default => $program !== null && (string) $program->college_id === $tab,
        };

        return view('admin.curriculum.index', [
            'colleges' => $colleges->filter(fn (College $college) => (string) $college->id === $tab)->values(),
            'tabs' => $tabs,
            'tab' => $tab,
            'programs' => $programs,
            'tabPrograms' => $programs->filter($inTab)->values(),
            'programsByCollege' => $tab === 'other' ? $programsByCollege->only([0]) : $programsByCollege->except([0]),
            'groups' => $programs->pluck('program_group')->filter()->unique()->sort()->values(),
            'subjects' => $subjects,
            'subjectGroups' => $subjectGroups->filter(fn (array $group) => $inTab($group['program']))->values(),
            'programId' => $request->integer('program') ?: null,
            'openImport' => $request->boolean('import'),
        ]);
    }

    /**
     * The college tab to show: the one asked for, the one holding the asked-for
     * program, or the last one opened (so saving a subject comes back to it).
     *
     * @param  Collection<int, array{key: string, label: string, title: string, count: int}>  $tabs
     * @param  Collection<int, Program>  $programs
     */
    private function tab(Request $request, Collection $tabs, Collection $programs): ?string
    {
        $keys = $tabs->pluck('key');
        $program = $programs->firstWhere('id', $request->integer('program'));

        $tab = match (true) {
            $keys->contains((string) $request->query('college')) => (string) $request->query('college'),
            $program !== null => $program->college_id === null ? 'other' : (string) $program->college_id,
            $keys->contains((string) $request->session()->get('curriculum_tab')) => (string) $request->session()->get('curriculum_tab'),
            default => $keys->first(),
        };

        $request->session()->put('curriculum_tab', $tab);

        return $tab;
    }
}
