<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\User;
use App\Rules\InAdminsCollege;
use App\Support\StudentImport\StudentListParser;
use App\Support\SubjectImport\BackgroundReading;
use App\Support\SubjectImport\DocumentText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

/**
 * Adds student accounts in bulk from a class or enrolment list: upload it,
 * review the students found, then create their accounts. Each student's
 * email is their student ID at the university's domain, and their first
 * password is their last name.
 *
 * Nothing is saved until the review is confirmed, and students who already
 * have an account are left as they are.
 */
class StudentImportController extends Controller
{
    /**
     * Lists are uploaded in a pop-up on the Students page of User Accounts.
     */
    public function create(Request $request): RedirectResponse
    {
        $request->session()->reflash();

        return redirect()->route('users.index', ['role' => 'student', 'import' => 1]);
    }

    /**
     * Read the uploaded list and show the students found for review.
     */
    public function preview(Request $request, BackgroundReading $reading, StudentListParser $parser): View|RedirectResponse
    {
        $validated = $request->validate([
            'document' => ['required_without:'.BackgroundReading::FIELD, 'nullable', 'file', 'max:'.DocumentText::MAX_KILOBYTES, 'mimes:'.implode(',', DocumentText::EXTENSIONS)],
            'program_id' => [$request->user()->isCollegeAdmin() ? 'required' : 'nullable', 'integer', 'exists:programs,id', new InAdminsCollege(Program::class, $request->user())],
        ], [
            'document.mimes' => 'Upload a PDF, Excel (.xlsx or .csv), Word (.docx), text file, or a photo (JPG, PNG, WEBP).',
            'document.max' => 'The file must be '.intdiv(DocumentText::MAX_KILOBYTES, 1024).' MB or smaller.',
        ]);

        try {
            $extracted = $reading->read($request);
        } catch (RuntimeException $exception) {
            return back()->withInput()->withErrors(['document' => $exception->getMessage()]);
        }

        $found = $parser->parse($extracted->text, Program::visibleTo($request->user())->pluck('program_code')->all());

        if ($found === []) {
            return back()->withInput()->withErrors([
                'document' => 'No students were found in this file. Each student should be on their own row with their student ID and name, '
                    .'for example "2401361  Diocton, Alexander M.".',
            ]);
        }

        return $this->review(collect($found), [
            'program_id' => $validated['program_id'] ?? null,
            'fileName' => $reading->fileName($request),
            'pages' => $extracted->pages,
            'usedOcr' => $extracted->usedOcr,
            'text' => $extracted->text,
        ]);
    }

    /**
     * Create accounts for the students kept on the review screen.
     */
    public function store(Request $request): View|RedirectResponse
    {
        $validator = validator($request->all(), [
            'program_id' => [$request->user()->isCollegeAdmin() ? 'required' : 'nullable', 'integer', 'exists:programs,id', new InAdminsCollege(Program::class, $request->user())],
            'rows' => ['required', 'array'],
            'rows.*.import' => ['nullable', 'boolean'],
            'rows.*.student_id' => ['required_with:rows.*.import', 'nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9-]+$/'],
            'rows.*.last_name' => ['required_with:rows.*.import', 'nullable', 'string', 'max:100'],
            'rows.*.first_name' => ['required_with:rows.*.import', 'nullable', 'string', 'max:100'],
            'rows.*.middle_name' => ['nullable', 'string', 'max:100'],
        ], [
            'rows.*.student_id.required_with' => 'Every selected row needs a student ID.',
            'rows.*.student_id.regex' => 'A student ID can only have letters, digits and dashes.',
            'rows.*.last_name.required_with' => 'Every selected row needs a last name.',
            'rows.*.first_name.required_with' => 'Every selected row needs a first name.',
        ]);

        // The review page only exists as the result of an upload, so show it
        // again with the administrator's edits rather than redirecting back.
        if ($validator->fails()) {
            if (! is_array($request->input('rows'))) {
                return redirect()->route('users.import.create')->with('error', 'Please upload the list again.');
            }

            return $this->review($this->submittedRows($request), [
                'program_id' => $request->input('program_id'),
            ])->withErrors($validator);
        }

        $validated = $validator->validated();
        $program = filled($validated['program_id'] ?? null) ? Program::find($validated['program_id']) : null;
        $selected = collect($validated['rows'])->filter(fn (array $row) => ! empty($row['import']));

        if ($selected->isEmpty()) {
            return redirect()
                ->route('users.import.create')
                ->with('error', 'No students were selected, so no accounts were created.');
        }

        [$created, $skipped] = DB::transaction(function () use ($selected, $program): array {
            $created = 0;
            $skipped = 0;

            foreach ($selected as $row) {
                $studentId = trim($row['student_id']);
                $email = User::studentEmail($studentId);

                // Already has an account, or appears twice in the list.
                if (User::where('employee_student_id', $studentId)->orWhere('email', $email)->exists()) {
                    $skipped++;

                    continue;
                }

                User::create([
                    'employee_student_id' => $studentId,
                    'email' => $email,
                    'first_name' => trim($row['first_name']),
                    'middle_name' => filled($row['middle_name'] ?? null) ? trim($row['middle_name']) : null,
                    'last_name' => trim($row['last_name']),
                    'program_id' => $program?->id,
                    'department' => $program?->program_code,
                    'role' => 'student',
                    // The first password is the last name; they change it in My Profile.
                    'password' => trim($row['last_name']),
                ]);

                $created++;
            }

            return [$created, $skipped];
        });

        return redirect()
            ->route('users.index', ['role' => 'student'])
            ->with('success', "Created {$created} student account".($created === 1 ? '' : 's')
                .($skipped ? "; {$skipped} already had an account" : '').'.');
    }

    /**
     * The review screen, with each student's email and whether they already
     * have an account.
     *
     * @param  Collection<int, array<string, mixed>>  $found
     * @param  array<string, mixed>  $details
     */
    private function review(Collection $found, array $details): View
    {
        $ids = $found->pluck('student_id')->map(fn ($id) => trim((string) $id))->filter();
        $emails = $ids->map(fn (string $id) => User::studentEmail($id));

        $accounts = User::query()
            ->whereIn('employee_student_id', $ids)
            ->orWhereIn('email', $emails)
            ->get(['employee_student_id', 'email']);

        $taken = $accounts->pluck('employee_student_id')->map(fn ($id) => mb_strtolower($id))
            ->merge($accounts->pluck('email'))
            ->flip();

        $rows = $found->values()->map(function (array $row) use ($taken): array {
            $studentId = trim((string) $row['student_id']);
            $email = $studentId === '' ? '' : User::studentEmail($studentId);
            $existing = $studentId !== '' && ($taken->has(mb_strtolower($studentId)) || $taken->has($email));

            return [
                ...$row,
                'email' => $email,
                'existing' => $existing,
                'import' => ! $existing && ($row['import'] ?? true),
            ];
        });

        return view('admin.users.import-preview', [
            'rows' => $rows,
            'program' => filled($details['program_id'] ?? null) ? Program::find($details['program_id']) : null,
            'fileName' => $details['fileName'] ?? 'your list',
            'pages' => $details['pages'] ?? 1,
            'usedOcr' => $details['usedOcr'] ?? false,
            'text' => $details['text'] ?? '',
        ]);
    }

    /**
     * The rows sent from the review screen, keeping the administrator's edits.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function submittedRows(Request $request): Collection
    {
        return collect($request->input('rows'))->values()->map(fn ($row) => [
            'student_id' => (string) ($row['student_id'] ?? ''),
            'last_name' => (string) ($row['last_name'] ?? ''),
            'first_name' => (string) ($row['first_name'] ?? ''),
            'middle_name' => (string) ($row['middle_name'] ?? ''),
            'import' => ! empty($row['import']),
        ]);
    }
}
