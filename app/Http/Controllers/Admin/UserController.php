<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\User;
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
     * each page's count is its number of matches.
     */
    public function index(Request $request): View
    {
        $search = $request->input('search');
        $role = array_key_exists((string) $request->input('role'), User::ROLE_PAGES) ? $request->input('role') : 'admin';

        $matching = User::query()->when($search, function ($query) use ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('users.first_name', 'like', "%{$search}%")
                    ->orWhere('users.middle_name', 'like', "%{$search}%")
                    ->orWhere('users.last_name', 'like', "%{$search}%")
                    ->orWhere('users.employee_student_id', 'like', "%{$search}%")
                    ->orWhere('users.email', 'like', "%{$search}%")
                    ->orWhere('users.department', 'like', "%{$search}%");
            });
        });

        $counts = (clone $matching)->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        // Faculty are listed by department or unit, students by program.
        $users = $matching->with(['faculty.departmentUnit.college', 'program'])
            ->select('users.*')
            ->where('users.role', $role)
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

        $programs = $role === 'student' ? $this->programs() : collect();

        return view('admin.users.index', compact(
            'programs',
            'users',
            'search',
            'role',
            'counts'
        ));
    }

    public function create(Request $request): View
    {
        $faculties = $this->linkableFaculties();
        $role = array_key_exists((string) $request->input('role'), User::ROLE_PAGES) ? $request->input('role') : null;

        $programs = $this->programs();

        return view('admin.users.create', compact('faculties', 'role', 'programs'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->useStudentEmail($request);

        $validated = $this->withStudentProgram($this->withFacultyDetails($request->validate($this->accountRules())));

        $user = DB::transaction(function () use ($validated): User {
            // The first password is the last name; they change it in My Profile.
            $user = User::create([...$validated, 'password' => $validated['last_name']]);

            $this->syncFacultyLink($user, $validated['faculty_id'] ?? null);

            return $user;
        });

        return redirect()
            ->route('users.index', ['role' => $user->role])
            ->with('success', "Account for {$user->full_name} created successfully. Their password is their last name, {$user->last_name}.");
    }

    public function edit(User $user): View
    {
        $user->load('faculty');

        $faculties = $this->linkableFaculties($user);

        $programs = $this->programs();

        return view('admin.users.edit', compact('user', 'faculties', 'programs'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->useStudentEmail($request);

        $validator = validator($request->all(), $this->accountRules($user));

        $validator->after(function (Validator $validator) use ($request, $user): void {
            if ($user->is($request->user()) && $request->input('role') !== 'admin') {
                $validator->errors()->add('role', 'You cannot remove your own administrator role.');
            }
        });

        $validated = $this->withStudentProgram($this->withFacultyDetails($validator->validate(), $user));

        DB::transaction(function () use ($user, $validated): void {
            $user->update($validated);

            $this->syncFacultyLink($user, $validated['faculty_id'] ?? null);
        });

        return redirect()
            ->route('users.index', ['role' => $user->role])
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
                ->route('users.index', ['role' => $user->role])
                ->with('error', 'Only a deactivated account can be deleted. Deactivate it first.');
        }

        DB::transaction(function () use ($user): void {
            $user->notifications()->delete();
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            $user->delete();
        });

        $profilePhoto->delete($user->profile_photo);

        return redirect()
            ->route('users.index', ['role' => $user->role])
            ->with('success', "Account for {$user->full_name} was deleted. Its ID number {$user->employee_student_id} can now be used for a new account.");
    }

    /**
     * Deactivate an active account, or reactivate a deactivated one.
     */
    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return redirect()
                ->route('users.index', ['role' => $user->role])
                ->with('error', 'You cannot deactivate your own account.');
        }

        $user->update(['is_active' => ! $user->is_active]);

        $status = $user->is_active ? 'reactivated' : 'deactivated';

        return redirect()
            ->route('users.index', ['role' => $user->role])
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
     * A student's program also names their department (its code); other
     * accounts have no program.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function withStudentProgram(array $validated): array
    {
        if (($validated['role'] ?? null) !== 'student') {
            return [...$validated, 'program_id' => null];
        }

        $program = filled($validated['program_id'] ?? null) ? Program::find($validated['program_id']) : null;

        return [...$validated, 'program_id' => $program?->id, 'department' => $program?->program_code ?? ($validated['department'] ?? null)];
    }

    /**
     * Programs to choose a student's from, by college.
     *
     * @return Collection<int, Program>
     */
    private function programs(): Collection
    {
        return Program::with('college')->inListOrder()->get();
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
    private function accountRules(?User $user = null): array
    {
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
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'department' => 'nullable|string|max:150',
            'faculty_id' => [
                'nullable',
                'exclude_unless:role,faculty',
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
    private function linkableFaculties(?User $user = null): Collection
    {
        return Faculty::query()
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
