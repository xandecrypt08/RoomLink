<?php

namespace App\Support\SubjectImport;

/**
 * Points out the rows of a subject import that were probably read wrong, so
 * the administrator checks those instead of every row: a code OCR repaired,
 * a number out of order with its neighbours, a title with leftover specks,
 * a laboratory without its lecture, and so on.
 *
 * Each note names the field to look at (code, title or year) and says what
 * looks wrong. A row with no notes looked fine.
 */
class ImportChecks
{
    /**
     * Characters that don't belong in a subject title; OCR leaves them from
     * table borders and specks.
     */
    private const STRAY_CHARACTERS = '/[|{}\[\]_~<>»«©®°¢£€¥§¶]|(?<=\pL)[!](?=\pL|\s|$)/u';

    /**
     * @param  list<array{code: string, title: string, year_level?: int|null, semester?: int|null, read_as?: string|null}>  $rows
     * @return array<int, list<array{field: string, message: string, find?: string, replace?: string}>> notes by row index; find/replace is a one-click fix
     */
    public function check(array $rows): array
    {
        $notes = [];
        $codes = array_map(fn (array $row) => (string) $row['code'], $rows);
        $prefixCounts = array_count_values(array_map(fn (string $code) => $this->prefix($code), array_filter($codes)));
        $anyYear = collect($rows)->contains(fn (array $row) => ! empty($row['year_level']));

        foreach ($rows as $index => $row) {
            $code = (string) $row['code'];
            $title = (string) $row['title'];
            $rowNotes = [];

            if (! empty($row['read_as']) && ! $this->onlyLookalikesChanged((string) $row['read_as'], $code)) {
                $rowNotes[] = ['field' => 'code', 'message' => "Read as \u{201C}{$row['read_as']}\u{201D} and corrected to {$code}. Check the code."];
            }

            $rowNotes = [
                ...$rowNotes,
                ...$this->codeNotes($code, $codes, $prefixCounts),
                ...$this->orderNotes($index, $rows),
                ...$this->titleNotes($code, $title),
                ...$this->pairNotes($code, $codes),
            ];

            if ($anyYear && empty($row['year_level'])) {
                $rowNotes[] = ['field' => 'year', 'message' => 'No year level was found for this row. Choose its year and semester.'];
            }

            if ($rowNotes !== []) {
                $notes[$index] = $rowNotes;
            }
        }

        return $notes;
    }

    /**
     * @param  list<string>  $codes
     * @param  array<string, int>  $prefixCounts
     * @return list<array{field: string, message: string}>
     */
    private function codeNotes(string $code, array $codes, array $prefixCounts): array
    {
        $notes = [];
        $prefix = $this->prefix($code);
        $suffix = $this->suffixLetter($code);

        if (! preg_match('/^[A-Z]+(?:-[A-Z]+)*-(?:\d{1,4}[A-Z]?|[IVX]+)$/', $code)) {
            $notes[] = ['field' => 'code', 'message' => "{$code} doesn't look like a course number. Check the code."];
        }

        // Most codes in a prospectus have the same number of digits.
        $digits = strlen((string) $this->number($code));
        $usual = collect($codes)->filter(fn (string $other) => $this->prefix($other) === $prefix)
            ->map(fn (string $other) => strlen((string) $this->number($other)))
            ->countBy()->sortDesc()->keys()->first();

        if ($this->number($code) !== null && $usual !== null && $digits > $usual && ($prefixCounts[$prefix] ?? 0) >= 4) {
            $notes[] = ['field' => 'code', 'message' => "{$code} has more digits than the other {$prefix} codes. A digit may have been added."];
        }

        if ($suffix !== null && $suffix !== 'L' && in_array(true, array_map(fn (string $other) => $this->suffixLetter($other) === 'L', $codes), true)) {
            $notes[] = ['field' => 'code', 'message' => "{$code} ends in \u{201C}{$suffix}\u{201D}; laboratory codes here end in L."];
        }

        $common = collect($prefixCounts)->filter(fn (int $count) => $count >= 4)->count();

        if (($prefixCounts[$prefix] ?? 0) === 1 && $common > 0 && count($codes) >= 10) {
            $notes[] = ['field' => 'code', 'message' => "No other code starts with {$prefix}. Check it is a subject, and its code."];
        }

        return $notes;
    }

    /**
     * A number far from the codes of the same prefix around it, within the
     * same year and semester ("IT-424" between IT-123L and IT-132).
     *
     * @param  list<array{code: string, title: string, year_level?: int|null, semester?: int|null}>  $rows
     * @return list<array{field: string, message: string}>
     */
    private function orderNotes(int $index, array $rows): array
    {
        $code = (string) $rows[$index]['code'];
        $prefix = $this->prefix($code);
        $number = $this->number($code);

        if ($number === null) {
            return [];
        }

        $sameBlock = fn (array $other): bool => ($other['year_level'] ?? null) === ($rows[$index]['year_level'] ?? null)
            && ($other['semester'] ?? null) === ($rows[$index]['semester'] ?? null);

        $neighbour = function (int $step) use ($index, $rows, $prefix, $sameBlock): ?array {
            for ($i = $index + $step; $i >= 0 && $i < count($rows); $i += $step) {
                if (! $sameBlock($rows[$i])) {
                    return null;
                }

                if ($this->prefix((string) $rows[$i]['code']) === $prefix && $this->number((string) $rows[$i]['code']) !== null) {
                    return $rows[$i];
                }
            }

            return null;
        };

        $before = $neighbour(-1);
        $after = $neighbour(1);

        if ($before === null || $after === null) {
            return [];
        }

        $low = $this->number((string) $before['code']);
        $high = $this->number((string) $after['code']);

        if ($low > $high || ($number >= $low - 10 && $number <= $high + 10)) {
            return [];
        }

        return [['field' => 'code', 'message' => "{$code} is out of order between {$before['code']} and {$after['code']}. A digit may have been misread."]];
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    private function titleNotes(string $code, string $title): array
    {
        $notes = [];

        if (preg_match_all('/\pL/u', (string) preg_replace('/\((?:lab(?:oratory)?|lec(?:ture)?)\)?/i', '', $title)) < 5) {
            $notes[] = ['field' => 'title', 'message' => 'The title looks incomplete. Check it, or untick the row if it isn\'t a subject.'];
        }

        if (preg_match(self::STRAY_CHARACTERS, $title, $stray)) {
            $notes[] = [
                'field' => 'title',
                'message' => "The title has a stray \u{201C}{$stray[0]}\u{201D}. Check the title.",
                'find' => $stray[0],
                'replace' => '',
            ];
        }

        // Roman numerals read with l, 1, | or ! in them: "Elective lV",
        // "Security Il", "Programming ll", "Elective 1!". A plain number stays.
        if (preg_match('/(?<=\s)(?=[IVXl1|!]*[l|!])[IVXl1|!]{1,4}(?=\s|\)|$)|(?<=\s)(?=[IVX1]*1)(?=[IVX1]*[IVX])[IVX1]{2,4}(?=\s|\)|$)/u', $title, $numeral)) {
            $fixed = strtr($numeral[0], ['l' => 'I', '1' => 'I', '|' => 'I', '!' => 'I']);
            $notes[] = [
                'field' => 'title',
                'message' => "\u{201C}{$numeral[0]}\u{201D} in the title is probably {$fixed}.",
                'find' => $numeral[0],
                'replace' => $fixed,
            ];
        }

        if (substr_count($title, '(') !== substr_count($title, ')')) {
            $notes[] = ['field' => 'title', 'message' => 'A bracket in the title is not closed. Check the title.'];
        }

        $saysLaboratory = (bool) preg_match('/\blab(?:oratory)?\b/i', $title);
        $isLab = $this->suffixLetter($code) === 'L';

        if ($saysLaboratory && ! $isLab) {
            $notes[] = ['field' => 'code', 'message' => "The title says Laboratory, but {$code} doesn't end in L."];
        }

        if ($isLab && ! $saysLaboratory) {
            $notes[] = ['field' => 'title', 'message' => "{$code} ends in L, but the title doesn't say Laboratory."];
        }

        return $notes;
    }

    /**
     * A laboratory whose lecture is missing, which usually means the lecture
     * row wasn't read.
     *
     * @param  list<string>  $codes
     * @return list<array{field: string, message: string}>
     */
    private function pairNotes(string $code, array $codes): array
    {
        if ($this->suffixLetter($code) !== 'L') {
            return [];
        }

        $lecture = substr($code, 0, -1);

        return in_array($lecture, $codes, true) ? [] : [[
            'field' => 'code',
            'message' => "Its lecture, {$lecture}, wasn't found. Add it if the document has it, or check this code.",
        ]];
    }

    /**
     * Whether a repair only swapped characters OCR is known to confuse (1, l,
     * |, (, {, ! for I; 7 for T; 1 for a final L), which is safe; a changed
     * digit or letter is worth a look.
     */
    private function onlyLookalikesChanged(string $readAs, string $code): bool
    {
        $readAs = strtoupper($readAs);
        $readAs = (string) preg_replace_callback('/^[^-]+/', fn (array $prefix) => strtr($prefix[0], ['1' => 'I', 'L' => 'I', '|' => 'I', '(' => 'I', '{' => 'I', '[' => 'I', '!' => 'I', '7' => 'T']), $readAs);
        $readAs = (string) preg_replace('/(?<=\d)1$/', 'L', $readAs);

        return $readAs === $code;
    }

    private function prefix(string $code): string
    {
        return (string) preg_replace('/-[^-]*$/', '', $code);
    }

    private function number(string $code): ?int
    {
        return preg_match('/-(\d{1,5})[A-Z]?$/', $code, $match) ? (int) $match[1] : null;
    }

    private function suffixLetter(string $code): ?string
    {
        return preg_match('/\d([A-Z])$/', $code, $match) ? $match[1] : null;
    }
}
