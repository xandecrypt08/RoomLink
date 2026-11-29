<?php

namespace Tests\Unit;

use App\Support\StudentImport\StudentListParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StudentListParserTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: array{student_id: string, last_name: string, first_name: string, middle_name: string}}>
     */
    public static function studentRows(): array
    {
        $alexander = ['student_id' => '2401361', 'last_name' => 'Diocton', 'first_name' => 'Alexander', 'middle_name' => 'M.'];

        return [
            'last, first middle initial' => ['2401361  Diocton, Alexander M.', $alexander],
            'capitals with a row number' => ["1.\t2401361\tDIOCTON, ALEXANDER M.", $alexander],
            'separate name columns (Excel)' => ["1\t2401361\tDiocton\tAlexander\tM.\tBSIT\t2", $alexander],
            'first middle last' => ['2401361 Alexander M. Diocton', $alexander],
            'surname first without a comma' => ['2401361 DIOCTON ALEXANDER M', $alexander],
            'other columns are left out' => ["2401361\tDiocton, Alexander M.\tMale\tBSIT 2-A\t1st Year\talex@lnu.edu.ph", $alexander],
            'two given names, full middle name' => [
                '2024-00123 | Dela Cruz, Juan Carlos | Santos',
                ['student_id' => '2024-00123', 'last_name' => 'Dela Cruz', 'first_name' => 'Juan Carlos', 'middle_name' => ''],
            ],
        ];
    }

    /**
     * @param  array{student_id: string, last_name: string, first_name: string, middle_name: string}  $expected
     */
    #[DataProvider('studentRows')]
    public function test_reads_a_student_row(string $line, array $expected): void
    {
        $this->assertSame([$expected], (new StudentListParser)->parse($line, ['BSIT']));
    }

    public function test_headers_and_rows_without_an_id_are_skipped_and_repeats_are_listed_once(): void
    {
        $text = "LEYTE NORMAL UNIVERSITY\nNo.\tStudent ID\tName\n1\t2401361\tDiocton, Alexander M.\n2\t2401362\tSantos, Maria\nPage 1 of 2\n2401361 Diocton, Alexander M.";

        $students = (new StudentListParser)->parse($text);

        $this->assertSame(['2401361', '2401362'], array_column($students, 'student_id'));
        $this->assertSame(['Santos', 'Maria', ''], [$students[1]['last_name'], $students[1]['first_name'], $students[1]['middle_name']]);
    }
}
