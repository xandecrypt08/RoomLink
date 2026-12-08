<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\Subject;
use App\Rules\InAdminsCollege;
use App\Support\SubjectImport\BackgroundReading;
use App\Support\SubjectImport\DocumentText;
use App\Support\SubjectImport\ImportChecks;
use App\Support\SubjectImport\SubjectListParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

/**
 * Adds subjects in bulk from a curriculum or prospectus: upload the document,
 * review the Course Nos., Descriptive Titles, year levels and semesters found
 * in it, then import.
 *
 * Nothing is saved until the review is confirmed. Codes that already exist
 * are not duplicated; the chosen programs are added to them instead.
 */
class SubjectImportController extends Controller
{
    /**
     * Documents are uploaded in a pop-up on the Curriculum page.
     */
    public function create(Request $request): RedirectResponse
    {
        $request->session()->reflash();

        return redirect()->route('curriculum.index', ['import' => 1]);
    }

    /**
     * Read the uploaded document and show what was found for review.
     */
    public function preview(Request $request, BackgroundReading $reading, SubjectListParser $parser): View|RedirectResponse
    {
        $validated = $request->validate([
            'document' => ['required_without:'.BackgroundReading::FIELD, 'nullable', 'file', 'max:'.DocumentText::MAX_KILOBYTES, 'mimes:'.implode(',', DocumentText::EXTENSIONS)],
            'programs' => ['required', 'array', 'min:1'],
            'programs.*' => ['integer', 'exists:programs,id', new InAdminsCollege(Program::class, $request->user())],
        ], [
            'document.mimes' => 'Upload a PDF, Word (.docx), Excel (.xlsx or .csv), text file, or a photo (JPG, PNG, WEBP).',
            'document.max' => 'The file must be '.intdiv(DocumentText::MAX_KILOBYTES, 1024).' MB or smaller.',
            'programs.required' => 'Choose at least one program for these subjects.',
        ]);

        try {
            $extracted = $reading->read($request);
        } catch (RuntimeException $exception) {
            return back()->withInput()->withErrors(['document' => $exception->getMessage()]);
        }

        $text = $extracted->text;
        $found = $parser->parse($text, $extracted->usedOcr);

        if ($found === []) {
            return back()->withInput()->withErrors([
                'document' => 'No course codes were found in this document. Subjects should be listed one per row, starting with the Course No. (for example "IT-110 Introduction to Computing").',
            ]);
        }

        $existing = $this->existingSubjectsByCode();

        $rows = collect($found)->map(fn (array $row) => [
            ...$row,
            'existing' => $existing->get($row['code']),
        ]);

        $programs = Program::whereKey($validated['programs'])->orderBy('program_code')->get();

        return view('admin.subjects.import-preview', [
            'rows' => $rows,
            'notes' => $this->notes($rows),
            'programs' => $programs,
            'fileName' => $reading->fileName($request),
            'pages' => $extracted->pages,
            'usedOcr' => $extracted->usedOcr,
            'text' => $text,
        ]);
    }

    /**
     * Save the subjects the administrator kept on the review screen.
     */
    public function store(Request $request): View|RedirectResponse
    {
        $validator = validator($request->all(), [
            'programs' => ['required', 'array', 'min:1'],
            'programs.*' => ['integer', 'exists:programs,id', new InAdminsCollege(Program::class, $request->user())],
            'rows' => ['required', 'array'],
            'rows.*.import' => ['nullable', 'boolean'],
            'rows.*.code' => ['required_with:rows.*.import', 'nullable', 'string', 'max:50'],
            'rows.*.title' => ['required_with:rows.*.import', 'nullable', 'string', 'max:150'],
            'rows.*.year_level' => ['nullable', 'integer', 'in:'.implode(',', array_keys(Subject::YEAR_LEVELS))],
            'rows.*.semester' => ['nullable', 'integer', 'in:'.implode(',', array_keys(Subject::SEMESTERS))],
        ], [
            'rows.*.code.required_with' => 'Every selected row needs a Course No.',
            'rows.*.title.required_with' => 'Every selected row needs a Descriptive Title.',
        ]);

        // The review page only exists as the result of an upload, so show it
        // again with the administrator's edits rather than redirecting back.
        if ($validator->fails()) {
            if (! is_array($request->input('rows')) || ! is_array($request->input('programs'))) {
                return redirect()->route('subjects.import.create')->with('error', 'Please upload the document again.');
            }

            return $this->reviewAgain($request)->withErrors($validator);
        }

        $validated = $validator->validated();

        $selected = collect($validated['rows'])->filter(fn (array $row) => ! empty($row['import']));

        if ($selected->isEmpty()) {
            return redirect()
                ->route('subjects.import.create')
                ->with('error', 'No subjects were selected, so nothing was imported.');
        }

        [$created, $updated] = DB::transaction(function () use ($selected, $validated): array {
            $existing = $this->existingSubjectsByCode();
            $created = 0;
            $updated = 0;

            foreach ($selected as $row) {
                $code = Subject::normalizeCode($row['code']);
                $subject = $existing->get($code);

                if ($subject === null) {
                    $subject = Subject::create([
                        'subject_code' => $code,
                        'subject_name' => trim($row['title']),
                    ]);

                    $existing->put($code, $subject);
                    $created++;
                } else {
                    $updated++;
                }

                // Where it sits in each chosen program's prospectus.
                $subject->programs()->syncWithoutDetaching(array_fill_keys($validated['programs'], [
                    'year_level' => filled($row['year_level'] ?? null) ? (int) $row['year_level'] : null,
                    'semester' => filled($row['semester'] ?? null) ? (int) $row['semester'] : null,
                ]));
            }

            return [$created, $updated];
        });

        $programCodes = Program::whereKey($validated['programs'])->orderBy('program_code')->pluck('program_code')->implode(', ');

        return redirect()
            ->route('curriculum.index', count($validated['programs']) === 1 ? ['program' => $validated['programs'][0]] : [])
            ->with('success', "Imported {$created} new subject".($created === 1 ? '' : 's')." for {$programCodes}"
                .($updated ? "; added {$programCodes} to {$updated} existing subject".($updated === 1 ? '' : 's') : '').'.');
    }

    /**
     * The review screen rebuilt from the submitted rows, keeping the edits.
     */
    private function reviewAgain(Request $request): View
    {
        $existing = $this->existingSubjectsByCode();

        $rows = collect($request->input('rows'))->values()->map(fn ($row) => [
            'code' => (string) ($row['code'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'year_level' => filled($row['year_level'] ?? null) ? (int) $row['year_level'] : null,
            'semester' => filled($row['semester'] ?? null) ? (int) $row['semester'] : null,
            'import' => ! empty($row['import']),
            'read_as' => filled($row['read_as'] ?? null) ? (string) $row['read_as'] : null,
            'existing' => $existing->get(Subject::normalizeCode((string) ($row['code'] ?? ''))),
        ]);

        return view('admin.subjects.import-preview', [
            'rows' => $rows,
            'notes' => $this->notes($rows),
            'programs' => Program::visibleTo($request->user())->whereKey($request->input('programs'))->orderBy('program_code')->get(),
            'fileName' => 'your document',
            'pages' => 1,
            'usedOcr' => false,
            'text' => '',
        ]);
    }

    /**
     * What to check on each row (see ImportChecks). A subject already in
     * RoomLink keeps its own title, so only its code is checked.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, list<array{field: string, message: string, find?: string, replace?: string}>>
     */
    private function notes(Collection $rows): array
    {
        $notes = app(ImportChecks::class)->check($rows->map(fn (array $row) => [
            'code' => Subject::normalizeCode((string) $row['code']),
            'title' => (string) ($row['existing']?->subject_name ?? $row['title']),
            'year_level' => $row['year_level'] ?? null,
            'semester' => $row['semester'] ?? null,
            'read_as' => $row['read_as'] ?? null,
        ])->values()->all());

        foreach ($notes as $index => $rowNotes) {
            if ($rows[$index]['existing'] ?? null) {
                $notes[$index] = array_values(array_filter($rowNotes, fn (array $note) => $note['field'] !== 'title'));
            }
        }

        return array_filter($notes);
    }

    /**
     * Existing subjects keyed by their normalised code, so "IT 110" in the
     * database matches "IT-110" in a document.
     *
     * @return Collection<string, Subject>
     */
    private function existingSubjectsByCode(): Collection
    {
        return Subject::all()->keyBy(fn (Subject $subject) => Subject::normalizeCode($subject->subject_code));
    }
}
