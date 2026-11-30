<?php

namespace Tests\Unit;

use App\Support\SubjectImport\ImportChecks;
use PHPUnit\Framework\TestCase;

class ImportChecksTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function row(string $code, string $title, array $extra = []): array
    {
        return ['code' => $code, 'title' => $title, 'year_level' => 1, 'semester' => 1, ...$extra];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, list<string>>
     */
    private function messages(array $rows): array
    {
        return array_map(fn (array $notes) => array_column($notes, 'message'), (new ImportChecks)->check($rows));
    }

    public function test_clean_rows_have_no_notes(): void
    {
        $this->assertSame([], $this->messages([
            $this->row('IT-110', 'Data Structure and Algorithms'),
            $this->row('IT-110L', 'Data Structure and Algorithms (Laboratory)'),
            $this->row('IT-111', 'Fundamentals of Database System'),
            $this->row('IT-111L', 'Fundamentals of Database System (Laboratory)'),
        ]));
    }

    public function test_a_repaired_digit_is_pointed_out_but_a_lookalike_letter_is_not(): void
    {
        $messages = $this->messages([
            $this->row('IT-106', 'Introduction to Computing', ['read_as' => '1T-106']),
            $this->row('IT-115', 'Introduction to Human Computer Interaction'),
            $this->row('IT-115L', 'Introduction to Human Computer Interaction (Laboratory)', ['read_as' => 'IT-715L']),
        ]);

        $this->assertArrayNotHasKey(0, $messages);
        $this->assertSame(['Read as “IT-715L” and corrected to IT-115L. Check the code.'], $messages[2]);
    }

    public function test_a_code_out_of_order_with_its_neighbours_is_pointed_out(): void
    {
        $messages = $this->messages([
            $this->row('IT-123', 'IT Elective IV (Lecture)'),
            $this->row('IT-424', 'Seminars and Fieldtrip'),
            $this->row('IT-132', 'Information Assurance and Security II'),
        ]);

        $this->assertSame(['IT-424 is out of order between IT-123 and IT-132. A digit may have been misread.'], $messages[1]);
    }

    public function test_title_problems_come_with_a_fix(): void
    {
        $notes = (new ImportChecks)->check([
            $this->row('IT-123', 'IT Elective lV (Lecture)'),
            $this->row('IT-108', 'Programming {I - Python'),
        ]);

        $this->assertSame(['field' => 'title', 'message' => '“lV” in the title is probably IV.', 'find' => 'lV', 'replace' => 'IV'], $notes[0][0]);
        $this->assertSame(['find' => '{', 'replace' => ''], array_intersect_key($notes[1][0], ['find' => 1, 'replace' => 1]));
    }

    public function test_incomplete_titles_lone_labs_and_odd_codes_are_pointed_out(): void
    {
        $messages = $this->messages([
            $this->row('IT-101L', '(Laboratory)'),
            $this->row('IT-117L', 'System Integration and Architecture I (Laboratory)'),
            $this->row('IT-1221', 'System Analysis and Design'),
            $this->row('IT-120', 'Geographic Information Systems'),
            $this->row('IT-121', 'Information Management I'),
            $this->row('IT-125', 'Information Assurance (Laboratory'),
            $this->row('IT-126', 'Social and Professional Issues', ['year_level' => null]),
        ]);

        $this->assertContains('The title looks incomplete. Check it, or untick the row if it isn\'t a subject.', $messages[0]);
        $this->assertContains('Its lecture, IT-117, wasn\'t found. Add it if the document has it, or check this code.', $messages[1]);
        $this->assertContains('IT-1221 has more digits than the other IT codes. A digit may have been added.', $messages[2]);
        $this->assertContains('A bracket in the title is not closed. Check the title.', $messages[5]);
        $this->assertContains('The title says Laboratory, but IT-125 doesn\'t end in L.', $messages[5]);
        $this->assertContains('No year level was found for this row. Choose its year and semester.', $messages[6]);
    }
}
