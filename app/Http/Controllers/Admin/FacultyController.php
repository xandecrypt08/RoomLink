<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Support\SelectedTerm;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FacultyController extends Controller
{
    /**
     * Every faculty member, listed by college, group and unit, with those
     * not in a unit yet last. The list is searched on the page.
     */
    public function index(Request $request): View
    {
        $faculties = Faculty::withCount(['classSessions' => fn ($query) => $query->inTerm(SelectedTerm::get())])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $byUnit = $faculties->groupBy(fn (Faculty $faculty) => $faculty->department_id ?? 0);

        $colleges = $this->departments()
            ->groupBy('college_id')
            ->map(fn (Collection $units) => [
                'college' => $units->first()->college,
                'units' => $units->map(fn (Department $department) => [
                    'department' => $department,
                    'faculties' => $byUnit->get($department->id, collect()),
                ]),
            ])
            ->values();

        return view('admin.faculties.index', [
            'colleges' => $colleges,
            'unassigned' => $byUnit->get(0, collect()),
            'total' => $faculties->count(),
            'search' => (string) $request->input('search'),
        ]);
    }

    public function create(): View
    {
        return view('admin.faculties.create', ['departments' => $this->departments()]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|string|max:50|unique:faculties,employee_id',
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'nullable|email|max:150|unique:faculties,email',
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $this->rejectTakenAccountDetails($validated, $this->accountToLink($validated['employee_id']));

        $faculty = Faculty::create($validated);

        return redirect()
            ->to(route('faculties.index').'#unit-'.($faculty->department_id ?? 'none'))
            ->with('success', 'Faculty member created successfully.');
    }

    public function show(Faculty $faculty)
    {
        $faculty->load([
            'departmentUnit.college',
            'classSessions' => fn ($query) => $query->inTerm(SelectedTerm::get())->orderedByWeek(),
            'classSessions.room.floor.building.campus',
            'classSessions.subject',
            'classSessions.section',
        ]);

        return view('admin.faculties.show', compact('faculty'));
    }

    public function edit(Faculty $faculty)
    {
        return view('admin.faculties.edit', [
            'faculty' => $faculty,
            'departments' => $this->departments(),
        ]);
    }

    public function update(Request $request, Faculty $faculty)
    {
        $validated = $request->validate([
            'employee_id' => [
                'required',
                'string',
                'max:50',
                'unique:faculties,employee_id,'.$faculty->id,
            ],
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => [
                'nullable',
                'email',
                'max:150',
                'unique:faculties,email,'.$faculty->id,
            ],
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $this->rejectTakenAccountDetails($validated, $faculty->user_id ?? $this->accountToLink($validated['employee_id']));

        $faculty->update($validated);

        return redirect()
            ->to(route('faculties.index').'#unit-'.($faculty->department_id ?? 'none'))
            ->with('success', 'Faculty member updated successfully.'.($faculty->user_id ? ' Their login account was updated to match.' : ''));
    }

    public function destroy(Faculty $faculty)
    {
        if ($faculty->classSessions()->exists() || $faculty->roomSessions()->exists()) {
            return redirect()
                ->route('faculties.index')
                ->with(
                    'error',
                    'This faculty member cannot be deleted because they have class schedules or session history.'
                );
        }

        $faculty->delete();

        return redirect()
            ->route('faculties.index')
            ->with('success', 'Faculty member deleted successfully.');
    }

    /**
     * The faculty account this record will be linked to by its employee
     * number, if any (see Faculty::booted()).
     */
    private function accountToLink(string $employeeId): ?int
    {
        return User::query()
            ->where('role', 'faculty')
            ->where('employee_student_id', $employeeId)
            ->whereDoesntHave('faculty')
            ->value('id');
    }

    /**
     * The linked account takes this record's employee number and email, so
     * another account must not be using them.
     *
     * @param  array<string, mixed>  $validated
     */
    private function rejectTakenAccountDetails(array $validated, ?int $accountId): void
    {
        $taken = fn (string $column, ?string $value) => filled($value)
            && User::query()->where($column, $value)->when($accountId, fn ($query) => $query->whereKeyNot($accountId))->exists();

        $errors = array_filter([
            'employee_id' => $taken('employee_student_id', $validated['employee_id']) && $accountId !== null
                ? 'Another login account already uses this employee number.' : null,
            'email' => $accountId !== null && $taken('email', $validated['email'] ?? null)
                ? 'Another login account already uses this email.' : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The faculty units, with their colleges, in list order.
     *
     * @return EloquentCollection<int, Department>
     */
    private function departments(): EloquentCollection
    {
        return Department::with('college')->inListOrder()->get();
    }
}
