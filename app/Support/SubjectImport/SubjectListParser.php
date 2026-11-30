<?php

namespace App\Support\SubjectImport;

use App\Models\Subject;

/**
 * Finds subjects (Course No. and Descriptive Title) in text extracted from a
 * curriculum or prospectus.
 *
 * A subject row starts with a course code such as "IT-110", "IT 110",
 * "GE109", "PATHFIT 1", "NSTP-CWTS 1", "Fil 101" or "IT Elec 1", followed by
 * the title and usually the units and prerequisite columns, which are
 * dropped. Headings such as "First Year FIRST SEMESTER" or "2nd Year - Summer"
 * give the year level and semester of the rows under them, as in a
 * prospectus. Every result should still be reviewed before importing,
 * because document layouts vary.
 */
class SubjectListParser
{
    /**
     * One word of a code's prefix: capitals (IT, NSTP, PATHFIT), a short
     * capitalised word (Fil, Math, Lit, Elec), camel case (PathFit), or
     * capitals and small letters mixed either way (PATHFit, PathFIT).
     */
    private const WORD = '(?:[A-Z]{2,8}|[A-Z][a-z]{1,4}|[A-Z][a-z]{1,5}[A-Z][a-z]{1,5}|[A-Z]{2,6}[a-z]{1,4}|[A-Z][a-z]{1,5}[A-Z]{2,6})';

    /**
     * A course number: up to 4 digits with an optional letter (110, 1, 101A),
     * or a Roman numeral (PE II).
     */
    private const NUMBER = '(?:\d{1,4}[A-Z]?|IV|V?I{1,3})';

    /**
     * A course code: a prefix of one or two words (PATHFIT, IT Elec,
     * NSTP-CWTS), an optional space or dash, then the course number.
     */
    private const CODE = '(?<letters>'.self::WORD.'(?:[ -]'.self::WORD.')?)\s*[-–—.]?\s*(?<number>'.self::NUMBER.')(?=[\s|:\-–—]|$)';

    /**
     * Words that look like a code when followed by a number but start other
     * rows (compared in capitals).
     *
     * @var list<string>
     */
    private const NOT_CODES = ['YEAR', 'SEM', 'SEMESTER', 'UNIT', 'UNITS', 'TOTAL', 'GRAND', 'PAGE', 'GRADE', 'ROOM', 'LEC', 'LAB', 'HRS', 'HOURS', 'SECTION', 'SUMMER', 'NO', 'NOS', 'CHAPTER', 'PART', 'TERM', 'WEEK', 'DAY', 'LEVEL', 'FIRST', 'SECOND', 'THIRD', 'FOURTH', 'FIFTH', 'TABLE', 'FIGURE', 'STEP', 'ITEM', 'BLOCK'];

    /**
     * Small words kept lower case when a title written in capitals is converted.
     *
     * @var list<string>
     */
    private const SMALL_WORDS = ['a', 'an', 'and', 'as', 'at', 'by', 'for', 'in', 'of', 'on', 'or', 'the', 'to', 'with'];

    /**
     * Characters OCR commonly reads in place of the letters of a course code.
     *
     * @var array<string, string>
     */
    private const OCR_LETTER_FIXES = ['1' => 'I', 'l' => 'I', '|' => 'I', '!' => 'I', '(' => 'I', '[' => 'I', '7' => 'T', '0' => 'O', '5' => 'S', '8' => 'B'];

    /**
     * A year level heading at the start of a line, optionally with its
     * semester: "First Year FIRST SEMESTER", "Second YearFIRST SEMESTER",
     * "| 3rd Year, 2nd Sem", "Fourth Year Summer". Text such as "to third year
     * first semester" in a prerequisite doesn't start the line, so it isn't one.
     */
    private const YEAR_HEADING = '/^[\W_]*(?<year>first|second|third|fourth|fifth|1st|2nd|3rd|4th|5th)\s*year(?!s\b|ly)[\s,\-–—:|]*(?:(?<semester>first|second|1st|2nd|summer|mid-?year)\b)?/iu';

    /**
     * A semester heading on its own line under a year heading: "SECOND SEMESTER", "Summer".
     */
    private const SEMESTER_HEADING = '/^[\W_]*(?<semester>first|second|1st|2nd)\s*sem(?:ester)?\b|^[\W_]*(?<summer>summer|mid-?year)(?:\s*(?:term|class|semester))?[\W_]*$/iu';

    /**
     * @param  bool  $fromOcr  the text was read from a photo, so letters in a
     *                         course code may have been misread as digits or symbols
     * @return list<array{code: string, title: string, year_level: int|null, semester: int|null}>
     */
    public function parse(string $text, bool $fromOcr = false): array
    {
        $lines = preg_split('/\R/u', $text);
        $subjects = [];

        // Code prefixes read correctly elsewhere in the document (IT, GE, ...),
        // used to accept repairs of misread ones such as "(7-111".
        $knownPrefixes = $fromOcr
            ? collect($lines)->map(fn (string $line) => $this->parseLine($line)['code'] ?? null)
                ->filter()->map(fn (string $code) => strtok($code, '-'))->unique()->all()
            : [];

        $yearLevel = null;
        $semester = null;

        foreach ($lines as $line) {
            if (preg_match(self::YEAR_HEADING, $line, $heading)) {
                $yearLevel = $this->ordinal($heading['year']);
                $semester = isset($heading['semester']) && $heading['semester'] !== '' ? $this->semester($heading['semester']) : null;

                continue;
            }

            if ($yearLevel !== null && mb_strlen(trim($line)) <= 40 && preg_match(self::SEMESTER_HEADING, $line, $heading)) {
                $semester = $this->semester(($heading['semester'] ?? '') !== '' ? $heading['semester'] : $heading['summer']);

                continue;
            }

            $subject = $this->parseLine($fromOcr ? $this->withOcrLettersFixed($line, $knownPrefixes) : $line);

            if ($subject !== null && ! isset($subjects[$subject['code']])) {
                $subjects[$subject['code']] = [...$subject, 'year_level' => $yearLevel, 'semester' => $semester];
            }
        }

        return array_values($subjects);
    }

    /**
     * @return array{code: string, title: string}|null
     */
    public function parseLine(string $line): ?array
    {
        $line = trim(str_replace("\u{00A0}", ' ', $line));

        // Row numbers and bullets in front of the code: "1.", "12)", "•", "-".
        $line = preg_replace('/^(?:\d{1,3}[.)]\s+|[•\-–*]\s+)/u', '', $line);

        if (! preg_match('/^'.self::CODE.'(?<rest>.*)$/u', $line, $match)) {
            return null;
        }

        foreach (preg_split('/[ -]/', strtoupper($match['letters'])) as $word) {
            if (in_array($word, self::NOT_CODES, true)) {
                return null;
            }
        }

        $title = $this->titleFrom($match['rest']);

        if ($title === null) {
            return null;
        }

        return [
            'code' => Subject::normalizeCode($match['letters'].'-'.$match['number']),
            'title' => $title,
        ];
    }

    /**
     * Repair the letters of a course code at the start of an OCR line, such as
     * "(7-111" or "1T-110" for "IT-111" / "IT-110". The code must have a dash
     * and become 2-8 capitals, and either keep a real capital or match a prefix
     * read correctly elsewhere in the document, so a line like "15-2 ..." is
     * not turned into a made-up "IS-2".
     *
     * @param  list<string>  $knownPrefixes
     */
    private function withOcrLettersFixed(string $line, array $knownPrefixes): string
    {
        return preg_replace_callback(
            '/^(\s*(?:\d{1,3}[.)]\s+)?)([A-Za-z0-9|!(\[]{2,8})(\s*[-–—]\s*\d{1,4}[A-Z]?\s)/u',
            function (array $match) use ($knownPrefixes): string {
                $letters = strtr($match[2], self::OCR_LETTER_FIXES);

                $trusted = preg_match('/[A-Z]/', $match[2]) || in_array($letters, $knownPrefixes, true);

                if ($letters === $match[2] || ! preg_match('/^[A-Z]{2,8}$/', $letters) || ! $trusted) {
                    return $match[0];
                }

                return $match[1].$letters.$match[3];
            },
            $line,
        );
    }

    /**
     * The title is the first cell after the code. Cells are separated by tabs,
     * "|" or a gap of two or more spaces; if the row has no such gaps, trailing
     * units and prerequisite columns are trimmed off instead.
     */
    private function titleFrom(string $rest): ?string
    {
        $cells = preg_split('/\t+|\s*\|\s*|\s{2,}/u', trim($rest, " \t:-–—|"), -1, PREG_SPLIT_NO_EMPTY);

        $title = collect($cells)
            ->map(fn (string $cell) => trim($cell))
            ->first(fn (string $cell) => preg_match_all('/\pL/u', $cell) >= 3);

        if ($title === null) {
            return null;
        }

        $title = $this->withoutTrailingColumns($title);
        $title = trim(preg_replace('/\s+/u', ' ', $title), " \t.,;:-–—");

        if (preg_match_all('/\pL/u', $title) < 3 || mb_strlen($title) > 150 || preg_match('/^descriptive\s+title$/iu', $title)) {
            return null;
        }

        return $this->readableCase($title);
    }

    /**
     * Drop prerequisites ("None", "IT-101, PATHFIT 1") and units from the end
     * of a title cell. Three or more trailing numbers are units (lecture,
     * laboratory, credit); a single trailing number is kept, since titles like
     * "Computer Programming 1" end in one.
     *
     * A prerequisite code is only dropped right after a number (the units
     * column), so a title in capitals such as "CIVIC WELFARE TRAINING SERVICE 1"
     * keeps its last words.
     */
    private function withoutTrailingColumns(string $title): string
    {
        // Capitals or mixed case (IT, PATHFIT, PATHFit, PathFit), optionally
        // two words (NSTP-CWTS); a short capitalised word (Fil, Math) only with
        // a 3-digit number, so a title ending "Logic 2" isn't cut.
        $codeWord = '(?:[A-Z]{2,8}|[A-Z][a-z]{1,5}[A-Z][a-z]{1,5}|[A-Z]{2,6}[a-z]{1,4}|[A-Z][a-z]{1,5}[A-Z]{2,6})';
        $prerequisite = '(?:'.$codeWord.'(?:[ -]'.self::WORD.')?|[A-Z][a-z]{1,4}(?=\s*-?\s*\d{3}))\s*-?\s*'.self::NUMBER;

        do {
            $before = $title;
            $title = preg_replace('/\s+(?i:none|n\/?a|-+|—)\s*$/u', '', $title);
            $title = preg_replace('/(?<=\d)\s+'.$prerequisite.'(?:\s*,\s*'.$prerequisite.')*\s*$/u', '', $title);
        } while ($title !== $before);

        if (preg_match('/^(?<words>.*?\pL.*?)(?<numbers>(?:\s+\d+(?:\.\d+)?)+)\s*$/u', $title, $match)) {
            $numbers = preg_split('/\s+/', trim($match['numbers']));

            if (count($numbers) >= 4) {
                return $match['words'].' '.$numbers[0];
            }

            if (count($numbers) >= 2) {
                return $match['words'];
            }
        }

        return $title;
    }

    /**
     * Titles written in capitals ("INTRODUCTION TO COMPUTING") become title case,
     * keeping Roman numerals in capitals. Other titles are left as written.
     */
    private function readableCase(string $title): string
    {
        if (mb_strtoupper($title) !== $title) {
            return $title;
        }

        $words = explode(' ', mb_convert_case(mb_strtolower($title), MB_CASE_TITLE));

        foreach ($words as $index => $word) {
            if (preg_match('/^(?:I|Ii|Iii|Iv|V|Vi|Vii|Viii|Ix|X)$/u', $word)) {
                $words[$index] = mb_strtoupper($word);
            } elseif ($index > 0 && in_array(mb_strtolower($word), self::SMALL_WORDS, true)) {
                $words[$index] = mb_strtolower($word);
            }
        }

        return implode(' ', $words);
    }

    /**
     * 1 for "first" or "1st", up to 5.
     */
    private function ordinal(string $word): int
    {
        return match (strtolower(substr($word, 0, 2))) {
            'fi' => str_starts_with(strtolower($word), 'fif') ? 5 : 1,
            'se', '2n' => 2,
            'th', '3r' => 3,
            'fo', '4t' => 4,
            '5t' => 5,
            default => 1,
        };
    }

    /**
     * 1 or 2, or 3 for the summer (mid-year) term.
     */
    private function semester(string $word): int
    {
        $word = strtolower($word);

        return match (true) {
            str_starts_with($word, 'sum'), str_starts_with($word, 'mid') => 3,
            str_starts_with($word, 'se'), str_starts_with($word, '2') => 2,
            default => 1,
        };
    }
}
