<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Rules\InAdminsCollege;
use App\Support\SelectedTerm;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FacultyController extends Controller
{
    /**
     * The same phone number check as My Profile.
     *
     * @var list<string>
     */
    private const CONTACT_NUMBER_RULE = ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 ()\-]{5,}$/'];

    /**
     * @var array<string, string>
     */
    private const CONTACT_NUMBER_MESSAGE = [
        'contact_number.regex' => 'Enter a phone number using digits, for example 0917 123 4567 or +63 917 123 4567.',
    ];

    /**
     * Every faculty member, listed by college, group and unit, with those
     * not in a unit yet last. The list is searched on the page. A College
     * Administrator sees their college's faculty only.
     */
    public function index(Request $request): View
    {
        $faculties = Faculty::visibleTo($request->user())->withCount(['classSessions' => fn ($query) => $query->inTerm(SelectedTerm::get())])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $byUnit = $faculties->groupBy(fn (Faculty $faculty) => $faculty->department_id ?? 0);

        $colleges = $this->departments($request)
            ->groupBy('college_id')
            ->map(fn (Collection $units) => [
                'college' => $units->first()->college,
                'units' => $units->map(fn (Department $department) => [
                    'department' => $department,
                    'faculties' => $byUnit->get($department->id, collect()),
                ]),
            ])
            ->values();

        $unassigned = $byUnit->get(0, collect());

        // One tab per college, plus one for faculty not in a unit yet.
        $tabs = $colleges->map(fn (array $section) => [
            'key' => (string) $section['college']->id,
            'label' => $section['college']->college_code,
            'title' => $section['college']->college_name,
            'count' => $section['units']->sum(fn (array $unit) => $unit['faculties']->count()),
        ]);

        if ($unassigned->isNotEmpty()) {
            $tabs->push(['key' => 'none', 'label' => 'Not in a unit yet', 'title' => 'Faculty not in a unit yet', 'count' => $unassigned->count()]);
        }

        $tab = $tabs->pluck('key')->contains((string) $request->query('college')) ? (string) $request->query('college') : $tabs->first()['key'] ?? null;
        $shown = $colleges->filter(fn (array $section) => (string) $section['college']->id === $tab)->values();

        return view('admin.faculties.index', [
            'tabs' => $tabs,
            'tab' => $tab,
            'colleges' => $shown,
            'unassigned' => $tab === 'none' ? $unassigned : collect(),
            'total' => $tabs->firstWhere('key', $tab)['count'] ?? 0,
            'search' => (string) $request->input('search'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.faculties.create', ['departments' => $this->departments($request)]);
    }

    /**
     * Add a faculty member with their login account. A faculty account that
     * already has this employee number is linked; otherwise one is made from
     * the same details, with their last name as the first password.
     */
    public function store(Request $request): RedirectResponse
    {
        $accountId = $this->accountToLink((string) $request->input('employee_id'));

        $validated = $request->validate([
            'employee_id' => [
                'required', 'string', 'max:50', 'unique:faculties,employee_id',
                // A new account takes this employee number, so no other account may have it.
                ...($accountId === null ? ['unique:users,employee_student_id'] : []),
            ],
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => [
                'required', 'email', 'max:150', 'unique:faculties,email',
                ...($accountId === null ? ['unique:users,email'] : []),
            ],
            'contact_number' => self::CONTACT_NUMBER_RULE,
            'department_id' => $this->departmentRule($request),
        ], [
            ...self::CONTACT_NUMBER_MESSAGE,
            'department_id.required' => 'Choose the faculty unit.',
            'email.required' => 'An email is needed: it is what they sign in with.',
            'employee_id.unique' => 'This employee number is already used by another faculty record or login account.',
            'email.unique' => 'This email is already used by another faculty record or login account.',
        ]);

        $this->rejectTakenAccountDetails($validated, $accountId);

        $faculty = DB::transaction(function () use ($validated, $accountId): Faculty {
            $accountId ??= User::create([
                'employee_student_id' => $validated['employee_id'],
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'role' => 'faculty',
                // The first password is the last name; they change it in My Profile.
                'password' => $validated['last_name'],
            ])->id;

            // Saving copies the rest (department, contact number) to the account.
            return Faculty::create([...$validated, 'user_id' => $accountId]);
        });

        return redirect()
            ->to($this->unitUrl($faculty))
            ->with('success', "Faculty member created with a login account: they sign in with {$faculty->email} and their last name, {$faculty->last_name}, as the password.");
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

    public function edit(Request $request, Faculty $faculty)
    {
        return view('admin.faculties.edit', [
            'faculty' => $faculty,
            'departments' => $this->departments($request),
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
            'contact_number' => self::CONTACT_NUMBER_RULE,
            'department_id' => $this->departmentRule($request),
        ], [...self::CONTACT_NUMBER_MESSAGE, 'department_id.required' => 'Choose the faculty unit.']);

        $this->rejectTakenAccountDetails($validated, $faculty->user_id ?? $this->accountToLink($validated['employee_id']));

        $faculty->update($validated);

        return redirect()
            ->to($this->unitUrl($faculty))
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
     * The faculty units the administrator manages, with their colleges, in list order.
     *
     * @return EloquentCollection<int, Department>
     */
    private function departments(Request $request): EloquentCollection
    {
        return Department::with('college')->visibleTo($request->user())->inListOrder()->get();
    }

    /**
     * A College Administrator's faculty must be in one of their college's
     * units, so they stay in the college; the Super Administrator may leave
     * the unit empty.
     *
     * @return list<mixed>
     */
    private function departmentRule(Request $request): array
    {
        return [
            $request->user()->isCollegeAdmin() ? 'required' : 'nullable',
            'integer',
            'exists:departments,id',
            new InAdminsCollege(Department::class, $request->user()),
        ];
    }

    /**
     * The Faculty page on the member's college tab, at their unit.
     */
    private function unitUrl(Faculty $faculty): string
    {
        $college = $faculty->department_id ? Department::whereKey($faculty->department_id)->value('college_id') : null;

        return route('faculties.index', ['college' => $college ?? 'none']).'#unit-'.($faculty->department_id ?? 'none');
    }
}
