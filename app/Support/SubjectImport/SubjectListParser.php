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
    private const NUMBER = '(?:\d{1,4}[A-Za-z]?|IV|V?I{1,3})';

    /**
     * A course code: a prefix of one or two words (PATHFIT, IT Elec,
     * NSTP-CWTS), an optional space or dash, then the course number.
     */
    private const CODE = '(?<letters>'.self::WORD.'(?:[ -]'.self::WORD.')?)[ \t]{0,2}[-–—.]?[ \t]{0,2}(?<number>'.self::NUMBER.')(?=[\s|:\-–—]|$)';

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
    private const OCR_LETTER_FIXES = ['1' => 'I', 'l' => 'I', '|' => 'I', '!' => 'I', '(' => 'I', '[' => 'I', '{' => 'I', '7' => 'T', '0' => 'O', '5' => 'S', '8' => 'B'];

    /**
     * Capitals OCR sometimes reads in place of another ("FT-105" for "IT-105"),
     * only fixed when the result is a prefix read correctly elsewhere.
     *
     * @var array<string, string>
     */
    private const OCR_CAPITAL_FIXES = ['F' => 'I', 'L' => 'I', 'J' => 'I', 'H' => 'I', 'Y' => 'T'];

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
     * @return list<array{code: string, title: string, year_level: int|null, semester: int|null, read_as?: string}>
     */
    public function parse(string $text, bool $fromOcr = false): array
    {
        $lines = preg_split('/\R/u', $text);
        $subjects = [];
        $found = [];

        // Code prefixes read correctly elsewhere in the document (IT, GE, ...),
        // used to accept repairs of misread ones such as "(7-111".
        $knownPrefixes = $fromOcr
            ? collect($lines)->map(fn (string $line) => $this->parseLine($this->withoutOcrNoise($line))['code'] ?? null)
                ->filter()->map(fn (string $code) => strtok($code, '-'))->countBy()->all()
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

            $cleaned = $fromOcr ? $this->withoutOcrNoise($line) : $line;
            $subject = $this->parseLine($fromOcr ? $this->withOcrLettersFixed($cleaned, $knownPrefixes) : $line);

            if ($subject === null) {
                continue;
            }

            // What the code looked like before it was repaired, for the review.
            $asRead = $this->parseLine($cleaned)['code'] ?? (preg_match('/^\s*(\S+)/u', $cleaned, $token) ? $token[1] : null);

            $found[] = [
                ...$subject,
                'year_level' => $yearLevel,
                'semester' => $semester,
                ...($asRead !== null && $asRead !== $subject['code'] ? ['read_as' => $asRead] : []),
            ];
        }

        if ($fromOcr) {
            $found = $this->withLabCodesFromTheirLectures($found);
        }

        foreach ($found as $subject) {
            $subjects[$subject['code']] ??= $subject;
        }

        return array_values($subjects);
    }

    /**
     * Specks and table borders OCR reads in front of a code ("_ IT-116",
     * "_GE-103", "| . PATHFit-1", "~ FT-105"), a full stop or comma stuck to
     * its end ("IT-112L.", "IT-120L,"), and a capital I read as a border
     * inside a title ("CISCO | - Networking", "Architecture |").
     */
    private function withoutOcrNoise(string $line): string
    {
        $line = (string) preg_replace('/^\s*(?:\|\s+|[,_~;:.\'"`‘’«»°*=\-]+\s*)+(?=\S)/u', '', $line);
        $line = (string) preg_replace('/^(\s*\S{1,10}?[-–—]?\s?\d{1,4}[A-Za-z]?)[.,;](?=\s)/u', '$1', $line);

        return (string) preg_replace('/(?<=\pL) \|(?= [\s\-–—]*\pL| ?\(| *$|  )/u', ' I', $line);
    }

    /**
     * A laboratory row is usually right after its lecture, with the same
     * title plus "(Laboratory)", and its code is the lecture's plus "L". OCR
     * often misreads a digit of one of them ("IT-715L" under "IT-115"); the
     * lecture's code is trusted, since "L" and "1" are the usual confusion.
     *
     * @param  list<array{code: string, title: string, year_level: int|null, semester: int|null}>  $found
     * @return list<array{code: string, title: string, year_level: int|null, semester: int|null}>
     */
    private function withLabCodesFromTheirLectures(array $found): array
    {
        $simple = fn (string $title): string => (string) preg_replace('/[^a-z0-9]/', '', strtolower(
            (string) preg_replace('/\(?\s*(?:lab(?:oratory)?|lec(?:ture)?)\.?\s*\)?\s*$/i', '', $title),
        ));

        for ($i = 1; $i < count($found); $i++) {
            $lecture = $found[$i - 1];
            $lab = $found[$i];

            if (! preg_match('/\blab(?:oratory)?\b/i', $lab['title']) || preg_match('/\blab(?:oratory)?\b/i', $lecture['title'])
                || ! preg_match('/^[A-Z]+(?:-[A-Z]+)*-\d{1,4}$/', $lecture['code'])) {
                continue;
            }

            similar_text($simple($lecture['title']), $simple($lab['title']), $percent);

            if ($percent < 85 || $lab['code'] === $lecture['code'].'L') {
                continue;
            }

            $labAsLecture = (string) preg_replace('/L$/', '', $lab['code']);

            // The digit OCR misread is in one of them: keep the code whose number
            // is closer to the rows around the pair ("IT-409" between IT-113 and IT-110).
            if (preg_match('/^[A-Z]+(?:-[A-Z]+)*-\d{1,4}$/', $labAsLecture)
                && $this->fitsBetweenNeighbours($labAsLecture, $found, $i - 1, $i)
                && ! $this->fitsBetweenNeighbours($lecture['code'], $found, $i - 1, $i)) {
                $found[$i - 1]['read_as'] ??= $lecture['code'];
                $found[$i - 1]['code'] = $labAsLecture;
            } else {
                $found[$i]['read_as'] ??= $lab['code'];
                $found[$i]['code'] = $lecture['code'].'L';
            }
        }

        return $found;
    }

    /**
     * Whether a code's number lies (nearly) between the numbers of the same
     * prefix just before $first and just after $last ("IT-109" between IT-108L and
     * IT-110, unlike a misread "IT-409").
     *
     * @param  list<array{code: string, title: string, year_level: int|null, semester: int|null}>  $found
     */
    private function fitsBetweenNeighbours(string $code, array $found, int $first, int $last): bool
    {
        $prefix = strtok($code, '-');
        $number = fn (string $code): int => (int) preg_replace('/\D/', '', substr($code, strrpos($code, '-') + 1));
        $around = [];

        foreach ([[$first - 1, -1], [$last + 1, 1]] as [$index, $step]) {
            for (; $index >= 0 && $index < count($found); $index += $step) {
                if (str_starts_with($found[$index]['code'], $prefix.'-')) {
                    $around[] = $number($found[$index]['code']);

                    break;
                }
            }
        }

        // A little slack: rows may skip numbers, or the neighbours be another year's.
        return count($around) === 2 && $number($code) >= min($around) - 5 && $number($code) <= max($around) + 5;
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
     * @param  array<string, int>  $knownPrefixes  prefix => how many rows used it
     */
    private function withOcrLettersFixed(string $line, array $knownPrefixes): string
    {
        $common = fn (string $prefix): bool => ($knownPrefixes[$prefix] ?? 0) >= 3;
        $rare = fn (string $prefix): bool => ($knownPrefixes[$prefix] ?? 0) <= 1;

        // One letter left of a common prefix ("T-122" or "1-124" for "IT-122"):
        // the only common prefix that starts or ends with it.
        $line = (string) preg_replace_callback(
            '/^(\s*)([A-Za-z1|!({\[])(\s?[-–—]\s?\d{2,4}[A-Z]?\s)/u',
            function (array $match) use ($knownPrefixes, $common): string {
                $letter = strtr($match[2], self::OCR_LETTER_FIXES);
                $candidates = collect($knownPrefixes)
                    ->filter(fn (int $count, string $prefix) => $common($prefix) && (str_starts_with($prefix, $letter) || str_ends_with($prefix, $letter)))
                    ->sortDesc();

                // The only one, or one used far more than the others (IT over PATHFIT).
                $best = $candidates->keys()->first();
                $runnerUp = $candidates->values()->get(1, 0);

                return $best !== null && $candidates->first() >= 3 * $runnerUp ? $match[1].$best.$match[3] : $match[0];
            },
            $line,
        );

        return preg_replace_callback(
            '/^(\s*(?:\d{1,3}[.)]\s+)?)([A-Za-z0-9|!({\[]{2,8})(\s*[-–—]\s*\d{1,4}[A-Z]?\s)/u',
            function (array $match) use ($knownPrefixes, $common, $rare): string {
                $letters = strtr($match[2], self::OCR_LETTER_FIXES);

                // A misread capital ("FT" for "IT"): a rare prefix that becomes a common one.
                if (! $common($letters) && $rare($match[2])) {
                    $capitalFix = strtr($letters, self::OCR_CAPITAL_FIXES);

                    if ($capitalFix !== $letters && $common($capitalFix)) {
                        return $match[1].$capitalFix.$match[3];
                    }
                }

                $trusted = preg_match('/[A-Z]/', $match[2]) || isset($knownPrefixes[$letters]);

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
