<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\College;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Section;
use App\Models\User;
use App\Rules\InAdminsCollege;
use App\Support\ProfilePhoto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * One page per role: administrators, faculty and students. With a search,
     * each page's count is its number of matches. A College Administrator
     * sees their college's faculty and students only.
     */
    public function index(Request $request): View
    {
        $search = $request->input('search');
        $pages = $this->pages($request);
        $role = array_key_exists((string) $request->input('role'), $pages) ? $request->input('role') : array_key_first($pages);

        $matching = User::visibleTo($request->user())->when($search, function ($query) use ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('users.first_name', 'like', "%{$search}%")
                    ->orWhere('users.middle_name', 'like', "%{$search}%")
                    ->orWhere('users.last_name', 'like', "%{$search}%")
                    ->orWhere('users.employee_student_id', 'like', "%{$search}%")
                    ->orWhere('users.email', 'like', "%{$search}%")
                    ->orWhere('users.department', 'like', "%{$search}%");
            });
        });

        // Both administrator roles are counted on the Administrators page.
        $counts = (clone $matching)->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role')
            ->mapToGroups(fn ($total, $accountRole) => [User::pageFor($accountRole) => (int) $total])
            ->map(fn ($totals) => $totals->sum());

        // Faculty are listed by department or unit, students by program.
        $users = $matching->with(['faculty.departmentUnit.college', 'program', 'college', 'sections'])
            ->select('users.*')
            ->when($role === 'admin', fn ($query) => $query->whereIn('users.role', User::ADMIN_ROLES), fn ($query) => $query->where('users.role', $role))
            ->when($role === 'admin', fn ($query) => $query->orderByRaw('users.role = ? desc', [User::ROLE_SUPER_ADMIN]))
            ->when($role === 'faculty', fn ($query) => $query
                ->leftJoin('faculties', 'faculties.user_id', '=', 'users.id')
                ->leftJoin('departments', 'departments.id', '=', 'faculties.department_id')
                ->orderByRaw('departments.id IS NULL')
                ->orderBy('departments.college_id')
                ->orderBy('departments.id'))
            ->when($role === 'student', fn ($query) => $query
                ->leftJoin('programs', 'programs.id', '=', 'users.program_id')
                ->orderByRaw('programs.id IS NULL')
                ->orderBy('programs.college_id')
                ->orderBy('programs.program_code'))
            ->orderBy('users.last_name')
            ->orderBy('users.first_name')
            ->paginate(10)
            ->withQueryString();

        $programs = $role === 'student' ? $this->programs($request) : collect();

        return view('admin.users.index', compact(
            'pages',
            'programs',
            'users',
            'search',
            'role',
            'counts'
        ));
    }

    public function create(Request $request): View
    {
        $faculties = $this->linkableFaculties($request);
        $role = array_key_exists((string) $request->input('role'), $this->roles($request)) ? $request->input('role') : null;

        return view('admin.users.create', [
            'faculties' => $faculties,
            'role' => $role,
            'programs' => $this->programs($request),
            'sections' => $this->sections($request),
            'roles' => $this->roles($request),
            'colleges' => College::orderBy('college_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->useStudentEmail($request);

        $validated = $this->withStudentProgram($this->withFacultyDetails($request->validate($this->accountRules($request))));

        $user = DB::transaction(function () use ($request, $validated): User {
            // The first password is the last name; they change it in My Profile.
            $user = User::create([...$validated, 'password' => $validated['last_name']]);

            $this->syncFacultyLink($user, $validated['faculty_id'] ?? null);
            $this->syncSections($request, $user, $validated['sections'] ?? []);

            return $user;
        });

        return redirect()
            ->route('users.index', ['role' => User::pageFor($user->role)])
            ->with('success', "Account for {$user->full_name} created successfully. Their password is their last name, {$user->last_name}.");
    }

    public function edit(Request $request, User $user): View
    {
        $user->load(['faculty', 'sections']);

        return view('admin.users.edit', [
            'user' => $user,
            'faculties' => $this->linkableFaculties($request, $user),
            'programs' => $this->programs($request),
            'sections' => $this->sections($request),
            'roles' => $this->roles($request),
            'colleges' => College::orderBy('college_name')->get(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->useStudentEmail($request);

        $validator = validator($request->all(), $this->accountRules($request, $user));

        $validator->after(function (Validator $validator) use ($request, $user): void {
            if ($user->is($request->user()) && $request->input('role') !== $user->role) {
                $validator->errors()->add('role', 'You cannot remove your own administrator role.');
            }
        });

        $validated = $this->withStudentProgram($this->withFacultyDetails($validator->validate(), $user));

        DB::transaction(function () use ($request, $user, $validated): void {
            $user->update($validated);

            $this->syncFacultyLink($user, $validated['faculty_id'] ?? null);
            $this->syncSections($request, $user, $validated['sections'] ?? []);
        });

        return redirect()
            ->route('users.index', ['role' => User::pageFor($user->role)])
            ->with('success', "Account for {$user->full_name} updated successfully.");
    }

    /**
     * Set the password back to the last name, or to one the administrator
     * chooses, for someone who forgot theirs.
     */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ]);

        $toLastName = blank($validated['password'] ?? null);

        $user->update(['password' => $toLastName ? $user->last_name : $validated['password']]);

        return redirect()
            ->route('users.edit', $user)
            ->with('success', "Password for {$user->full_name} has been reset".($toLastName ? " to their last name, {$user->last_name}." : '.'));
    }

    /**
     * Delete a deactivated account so its ID number and email can be used by
     * someone else. Its faculty record, room issues and history are kept.
     */
    public function destroy(Request $request, User $user, ProfilePhoto $profilePhoto): RedirectResponse
    {
        if ($user->is($request->user()) || $user->is_active) {
            return redirect()
                ->route('users.index', ['role' => User::pageFor($user->role)])
                ->with('error', 'Only a deactivated account can be deleted. Deactivate it first.');
        }

        DB::transaction(function () use ($user): void {
            $user->notifications()->delete();
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            $user->delete();
        });

        $profilePhoto->delete($user->profile_photo);

        return redirect()
            ->route('users.index', ['role' => User::pageFor($user->role)])
            ->with('success', "Account for {$user->full_name} was deleted. Its ID number {$user->employee_student_id} can now be used for a new account.");
    }

    /**
     * Deactivate an active account, or reactivate a deactivated one.
     */
    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return redirect()
                ->route('users.index', ['role' => User::pageFor($user->role)])
                ->with('error', 'You cannot deactivate your own account.');
        }

        $user->update(['is_active' => ! $user->is_active]);

        $status = $user->is_active ? 'reactivated' : 'deactivated';

        return redirect()
            ->route('users.index', ['role' => User::pageFor($user->role)])
            ->with('success', "Account for {$user->full_name} has been {$status}.");
    }

    /**
     * A student's email is always their student ID at the university's domain,
     * whatever was typed.
     */
    private function useStudentEmail(Request $request): void
    {
        if ($request->input('role') === 'student' && filled($request->input('employee_student_id'))) {
            $request->merge(['email' => User::studentEmail((string) $request->input('employee_student_id'))]);
        }
    }

    /**
     * The User Accounts pages the administrator may open: a College
     * Administrator has no Administrators page.
     *
     * @return array<string, string>
     */
    private function pages(Request $request): array
    {
        return $request->user()->isCollegeAdmin()
            ? array_diff_key(User::ROLE_PAGES, ['admin' => true])
            : User::ROLE_PAGES;
    }

    /**
     * Roles the administrator may give: any for the Super Administrator;
     * faculty and student for a College Administrator.
     *
     * @return array<string, string>
     */
    private function roles(Request $request): array
    {
        if (! $request->user()->isCollegeAdmin()) {
            return User::ROLES;
        }

        return array_intersect_key(User::ROLES, array_flip(['faculty', 'student']));
    }

    /**
     * A student's program also names their department (its code); other
     * accounts have no program.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function withStudentProgram(array $validated): array
    {
        $validated['college_id'] = ($validated['role'] ?? null) === User::ROLE_COLLEGE_ADMIN ? $validated['college_id'] : null;

        if (($validated['role'] ?? null) !== 'student') {
            return [...$validated, 'program_id' => null];
        }

        $program = filled($validated['program_id'] ?? null) ? Program::find($validated['program_id']) : null;

        return [...$validated, 'program_id' => $program?->id, 'department' => $program?->program_code ?? ($validated['department'] ?? null)];
    }

    /**
     * Sections a student can be put in, by program.
     *
     * @return Collection<int, Section>
     */
    private function sections(Request $request): Collection
    {
        return Section::with('program')->visibleTo($request->user())->orderBy('section_name')->get();
    }

    /**
     * Put a student in the chosen sections. Other accounts are in none. A
     * College Administrator changes only their college's sections, so the
     * student stays in other colleges' sections (an irregular student).
     *
     * @param  array<int, int|string>  $sectionIds
     */
    private function syncSections(Request $request, User $user, array $sectionIds): void
    {
        if ($user->role !== 'student') {
            $user->sections()->detach();

            return;
        }

        if ($request->user()->isCollegeAdmin()) {
            $sectionIds = [
                ...$sectionIds,
                ...$user->sections()->whereNotIn('sections.id', Section::visibleTo($request->user())->select('id'))->pluck('sections.id'),
            ];
        }

        $user->sections()->sync($sectionIds);
    }

    /**
     * Programs to choose a student's from, by college.
     *
     * @return Collection<int, Program>
     */
    private function programs(Request $request): Collection
    {
        return Program::with('college')->visibleTo($request->user())->inListOrder()->get();
    }

    /**
     * A faculty account linked to a faculty record takes its name, employee
     * number, email and department from that record, whatever was typed.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function withFacultyDetails(array $validated, ?User $user = null): array
    {
        $faculty = ($validated['role'] ?? null) === 'faculty' && ! empty($validated['faculty_id'])
            ? Faculty::find($validated['faculty_id'])
            : null;

        if ($faculty === null) {
            return $validated;
        }

        $details = $faculty->accountDetails();

        foreach (['employee_student_id' => 'employee number', 'email' => 'email'] as $column => $label) {
            if (isset($details[$column]) && User::query()->where($column, $details[$column])->when($user, fn ($query) => $query->whereKeyNot($user->id))->exists()) {
                throw ValidationException::withMessages(['faculty_id' => "This faculty record's {$label} is already used by another login account."]);
            }
        }

        return [...$validated, ...$details];
    }

    /**
     * Validation rules shared by creating and editing an account.
     *
     * @return array<string, mixed>
     */
    private function accountRules(Request $request, ?User $user = null): array
    {
        $isCollegeAdmin = $request->user()->isCollegeAdmin();

        return [
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'employee_student_id' => [
                'required',
                'string',
                'max:50',
                Rule::unique('users', 'employee_student_id')->ignore($user),
            ],
            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($user),
            ],
            'role' => ['required', Rule::in(array_keys($this->roles($request)))],
            // A College Administrator manages one college; other accounts have none.
            'college_id' => ['exclude_unless:role,'.User::ROLE_COLLEGE_ADMIN, 'required', 'integer', 'exists:colleges,id'],
            // A College Administrator's students are in their programs, and
            // their faculty accounts are linked to their college's faculty.
            'program_id' => [$isCollegeAdmin ? 'required_if:role,student' : 'nullable', 'nullable', 'integer', 'exists:programs,id', new InAdminsCollege(Program::class, $request->user())],
            'department' => 'nullable|string|max:150',
            // A student's sections; a College Administrator only gives their college's.
            'sections' => ['exclude_unless:role,student', 'nullable', 'array'],
            'sections.*' => ['integer', 'distinct', 'exists:sections,id', new InAdminsCollege(Section::class, $request->user())],
            'faculty_id' => [
                $isCollegeAdmin ? 'required_if:role,faculty' : 'nullable',
                'nullable',
                'exclude_unless:role,faculty',
                new InAdminsCollege(Faculty::class, $request->user()),
                Rule::exists('faculties', 'id')->where(function ($query) use ($user) {
                    $query->whereNull('user_id');

                    if ($user !== null) {
                        $query->orWhere('user_id', $user->id);
                    }
                }),
            ],
        ];
    }

    /**
     * Faculty records not yet linked to an account, plus the one linked to this user.
     *
     * @return Collection<int, Faculty>
     */
    private function linkableFaculties(Request $request, ?User $user = null): Collection
    {
        return Faculty::visibleTo($request->user())
            ->where(function ($query) use ($user) {
                $query->whereNull('user_id');

                if ($user !== null) {
                    $query->orWhere('user_id', $user->id);
                }
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    /**
     * Link the user to the chosen faculty record and unlink any other.
     * Query-builder updates are used so the Faculty saving hook does not
     * re-link a record by employee ID.
     */
    private function syncFacultyLink(User $user, int|string|null $facultyId): void
    {
        Faculty::query()
            ->where('user_id', $user->id)
            ->when($facultyId !== null, fn ($query) => $query->whereKeyNot($facultyId))
            ->update(['user_id' => null]);

        if ($user->role === 'faculty' && $facultyId !== null) {
            Faculty::query()->whereKey($facultyId)->update(['user_id' => $user->id]);
            Faculty::find($facultyId)?->syncAccount();
        }
    }
}
