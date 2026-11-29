<?php

namespace App\Support\StudentImport;

/**
 * Finds students in the text of a class list or enrolment list: every row
 * with a student ID and a name.
 *
 * Names are read as "Last, First M.", as separate Last / First / Middle
 * columns, or as "First M. Last". Row numbers, emails, sex, year levels and
 * program codes in other columns are left out. Names in capitals are
 * written normally (DIOCTON becomes Diocton).
 */
class StudentListParser
{
    /**
     * A student ID: 6 to 10 digits, or digits with a dash (2024-00123).
     */
    private const STUDENT_ID = '/(?<![\w-])(\d{2,4}-\d{3,7}|\d{6,10})(?![\w-])/u';

    /**
     * @param  list<string>  $ignoredWords  other columns' values to leave out, such as program codes
     * @return list<array{student_id: string, last_name: string, first_name: string, middle_name: string}>
     */
    public function parse(string $text, array $ignoredWords = []): array
    {
        $ignored = array_map(fn (string $word) => mb_strtolower($word), $ignoredWords);
        $students = [];

        foreach (preg_split('/\R/u', $text) as $line) {
            $student = $this->parseLine($line, $ignored);

            if ($student !== null && ! isset($students[$student['student_id']])) {
                $students[$student['student_id']] = $student;
            }
        }

        return array_values($students);
    }

    /**
     * @param  list<string>  $ignored
     * @return array{student_id: string, last_name: string, first_name: string, middle_name: string}|null
     */
    private function parseLine(string $line, array $ignored): ?array
    {
        if (! preg_match(self::STUDENT_ID, $line, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $studentId = $match[1][0];

        // The ID's place becomes a column break, and a row number before it goes.
        $rest = substr($line, 0, $match[1][1])."\t".substr($line, $match[1][1] + strlen($studentId));
        $rest = preg_replace('/^\s*\d{1,4}\s*[.)]?\s*\t/u', "\t", $rest);

        $cells = array_values(array_filter(
            array_map('trim', preg_split('/\t|\s{2,}|\||;/u', $rest)),
            fn (string $cell) => $this->isNameCell($cell, $ignored),
        ));

        $name = $this->name($cells);

        return $name === null ? null : ['student_id' => $studentId, ...$name];
    }

    /**
     * @param  list<string>  $ignored
     */
    private function isNameCell(string $cell, array $ignored): bool
    {
        $lower = mb_strtolower($cell);

        // A middle initial column ("M.") is kept; a lone "M" or "F" is the sex column.
        return preg_match('/\p{L}{2}|^\p{L}\.$/u', $cell) === 1
            && ! str_contains($cell, '@')
            && ! preg_match('/^(male|female)$/u', $lower)
            && ! preg_match('/^\d|^(1st|2nd|3rd|4th|5th|first|second|third|fourth|fifth)\b|\byear\b/u', $lower)
            && ! in_array(strtok($lower, ' -'), $ignored, true);
    }

    /**
     * @param  list<string>  $cells
     * @return array{last_name: string, first_name: string, middle_name: string}|null
     */
    private function name(array $cells): ?array
    {
        if ($cells === []) {
            return null;
        }

        // Separate Last Name, First Name and Middle Name columns.
        if (count($cells) >= 2 && ! str_contains($cells[0], ',')) {
            return $this->tidy($cells[0], $cells[1], $cells[2] ?? '');
        }

        // A "Last, First M." cell is the whole name; other cells are other columns.
        $name = trim(preg_replace('/\s+/u', ' ', str_contains($cells[0], ',') ? $cells[0] : implode(' ', $cells)));

        // Last, First M.
        if (str_contains($name, ',')) {
            [$last, $given] = array_map('trim', explode(',', $name, 2));
            [$first, $middle] = $this->splitInitial($given);

            return $last === '' || $first === '' ? null : $this->tidy($last, $first, $middle);
        }

        $words = explode(' ', $name);

        if (count($words) < 2) {
            return null;
        }

        // LAST FIRST M. (an initial at the end means the surname came first)
        if ($this->isInitial(end($words))) {
            $middle = array_pop($words);
            $last = array_shift($words);

            return $words === [] ? null : $this->tidy($last, implode(' ', $words), $middle);
        }

        // First M. Last
        $last = array_pop($words);
        [$first, $middle] = $this->splitInitial(implode(' ', $words));

        return $this->tidy($last, $first, $middle);
    }

    /**
     * Given names, with a middle initial at the end split off.
     *
     * @return array{0: string, 1: string}
     */
    private function splitInitial(string $given): array
    {
        $words = $given === '' ? [] : explode(' ', $given);

        if (count($words) >= 2 && $this->isInitial(end($words))) {
            $middle = array_pop($words);

            return [implode(' ', $words), $middle];
        }

        return [$given, ''];
    }

    private function isInitial(string $word): bool
    {
        return preg_match('/^\p{L}{1,2}\.?$/u', $word) === 1 && mb_strlen(rtrim($word, '.')) <= 2 && mb_strtoupper($word) === $word;
    }

    /**
     * @return array{last_name: string, first_name: string, middle_name: string}
     */
    private function tidy(string $last, string $first, string $middle): array
    {
        $clean = function (string $part): string {
            $part = trim(preg_replace('/\s+/u', ' ', $part), " \t,");

            return mb_strtoupper($part) === $part ? mb_convert_case(mb_strtolower($part), MB_CASE_TITLE) : $part;
        };

        $middle = $clean($middle);

        // A lone middle initial gets its full stop.
        if (preg_match('/^\p{L}$/u', $middle)) {
            $middle .= '.';
        }

        return [
            'last_name' => $clean($last),
            'first_name' => $clean($first),
            'middle_name' => $middle,
        ];
    }
}
