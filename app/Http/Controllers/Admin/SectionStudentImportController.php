<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Put students in their sections from a class list: a CSV file with the
 * student ID number and the section on each row. Students are added to the
 * sections they are not in yet; rows that match no student or section are
 * reported back.
 */
class SectionStudentImportController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'class_list' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], [
            'class_list.required' => 'Choose the class list to upload.',
            'class_list.mimes' => 'Upload a CSV file: the student ID number and the section on each row.',
        ]);

        // A College Administrator fills only their college's sections.
        $sections = Section::visibleTo($request->user())->get()->keyBy(fn (Section $section) => mb_strtolower(trim($section->section_name)));

        $rows = array_map('str_getcsv', file($request->file('class_list')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));

        $added = 0;
        $notMatched = [];

        foreach ($rows as $index => $row) {
            $studentId = trim((string) ($row[0] ?? ''));
            $sectionName = trim((string) ($row[1] ?? ''));
            $line = $index + 1;

            // A header row, such as "Student ID, Section".
            if ($index === 0 && ! preg_match('/\d/', $studentId)) {
                continue;
            }

            $student = User::where('role', 'student')->where('employee_student_id', $studentId)->first();
            $section = $sections->get(mb_strtolower($sectionName));

            if ($student === null) {
                $notMatched[] = "Row {$line}: no student account has the ID number \"{$studentId}\".";

                continue;
            }

            if ($section === null) {
                $notMatched[] = "Row {$line}: no section named \"{$sectionName}\"".($request->user()->isCollegeAdmin() ? ' in your college.' : '.');

                continue;
            }

            $added += count($student->sections()->syncWithoutDetaching([$section->id])['attached']);
        }

        return redirect()
            ->route('schedules.index')
            ->with('success', $added.' '.Str::plural('student', $added).' added to their sections.')
            ->with('notMatched', $notMatched);
    }
}
