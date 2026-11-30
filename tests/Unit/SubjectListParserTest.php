<?php

namespace Tests\Unit;

use App\Support\SubjectImport\SubjectListParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SubjectListParserTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function subjectRows(): array
    {
        return [
            'tab separated (Word / PDF)' => ["IT-110\tIntroduction to Computing\t2\t3\t3\tNone", 'IT-110', 'Introduction to Computing'],
            'wide gaps (OCR)' => ['IT 111    Computer Programming 1    2    3    3    None', 'IT-111', 'Computer Programming 1'],
            'pipes' => ['IT 112 | Computer Programming 2 | 2 | 3 | 3 | IT 111', 'IT-112', 'Computer Programming 2'],
            'single spaces with units and prerequisites' => ['GE 102 Readings in Philippine History 3 0 3 None', 'GE-102', 'Readings in Philippine History'],
            'no separator in the code' => ['GE109 Purposive Communication 3 0 3', 'GE-109', 'Purposive Communication'],
            'row number in front' => ['12. NSTP 2   National Service Training Program 2   3   0   3', 'NSTP-2', 'National Service Training Program 2'],
            'title in capitals' => ['PE 1   PHYSICAL ACTIVITIES TOWARDS HEALTH AND FITNESS I   2   0   2', 'PE-1', 'Physical Activities Towards Health and Fitness I'],
            'number in title kept, units dropped' => ['IT112 Computer Programming 2 2 3 3 IT 111', 'IT-112', 'Computer Programming 2'],
            'PATHFIT (7 letters)' => ["PATHFIT 1\tMovement Competency Training\t2\t0\t2\tNone", 'PATHFIT-1', 'Movement Competency Training'],
            'PATHFit (capitals then small letters)' => ["PATHFit 1\tMovement Competency Training\t2\t0\t2\tNone", 'PATHFIT-1', 'Movement Competency Training'],
            'PATHFit with the number attached' => ['PATHFit1 Movement Competency Training 2 0 2', 'PATHFIT-1', 'Movement Competency Training'],
            'PathFIT (small letters then capitals)' => ["PathFIT 3\tDance and Recreational Activities\t2\t0\t2", 'PATHFIT-3', 'Dance and Recreational Activities'],
            'PATH Fit written as two words' => ['PATH Fit 2   Exercise-based Fitness Activities   2   0   2', 'PATHFIT-2', 'Exercise-based Fitness Activities'],
            'PATHFit prerequisite dropped' => ['PATHFit 4 Sports and Outdoor Activities 2 0 2 PATHFit 3', 'PATHFIT-4', 'Sports and Outdoor Activities'],
            'PathFit in camel case' => ['PathFit 2   Exercise-based Fitness Activities   2   0   2   PATHFIT 1', 'PATHFIT-2', 'Exercise-based Fitness Activities'],
            'NSTP with a component' => ['NSTP-CWTS 1   Civic Welfare Training Service 1   3   0   3', 'NSTP-CWTS-1', 'Civic Welfare Training Service 1'],
            'NSTP with a space before the component' => ['NSTP ROTC 2 Reserve Officers Training Corps 2 3 0 3 NSTP ROTC 1', 'NSTP-ROTC-2', 'Reserve Officers Training Corps 2'],
            'plain NSTP' => ['NSTP 1 National Service Training Program 1 3 0 3', 'NSTP-1', 'National Service Training Program 1'],
            'capitalised prefix' => ["Fil 101\tKontekstwalisadong Komunikasyon sa Filipino\t3\t0\t3", 'FIL-101', 'Kontekstwalisadong Komunikasyon sa Filipino'],
            'Math prefix with a mixed-case prerequisite' => ['Math 102 Calculus 3 0 3 Math 101', 'MATH-102', 'Calculus'],
            'two-word elective prefix' => ['IT Elec 1   Object-Oriented Programming   2   3   3   IT 112', 'IT-ELEC-1', 'Object-Oriented Programming'],
            'Roman numeral number' => ['PE II   Rhythmic Activities   2   0   2', 'PE-II', 'Rhythmic Activities'],
            'title in capitals ending in a word and number' => ['NSTP 1 CIVIC WELFARE TRAINING SERVICE 1 3 0 3', 'NSTP-1', 'Civic Welfare Training Service 1'],
        ];
    }

    #[DataProvider('subjectRows')]
    public function test_it_reads_the_course_code_and_title(string $line, string $code, string $title): void
    {
        $this->assertSame(['code' => $code, 'title' => $title], (new SubjectListParser)->parseLine($line));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonSubjectRows(): array
    {
        return [
            'table header' => ["Course No.\tDescriptive Title\tLec\tLab\tUnits"],
            'total row' => ['TOTAL 23'],
            'year heading' => ['YEAR 2'],
            'page number' => ['Page 2 of 4'],
            'section name' => ['BSIT 1-A'],
            'school name' => ['LEYTE NORMAL UNIVERSITY'],
            'sentence' => ['Students must complete all subjects.'],
            'grand total' => ['Grand Total 77'],
            'week number' => ['Week 2   Orientation and course overview'],
            'year heading in words' => ['First Year 1'],
            'semester heading' => ['Second Semester 2'],
        ];
    }

    #[DataProvider('nonSubjectRows')]
    public function test_it_ignores_lines_that_are_not_subjects(string $line): void
    {
        $this->assertNull((new SubjectListParser)->parseLine($line));
    }

    public function test_duplicates_are_listed_once(): void
    {
        $subjects = (new SubjectListParser)->parse("IT-110\tIntroduction to Computing\t3\nIT 110  Introduction to Computing  3");

        $this->assertCount(1, $subjects);
    }

    public function test_misread_code_letters_in_photos_are_repaired_using_prefixes_seen_elsewhere(): void
    {
        $ocrText = "IT-110 Introduction to Computing 2 3 3 None\n"
            ."(7-111 Computer Programming 1 2 3 3 None\n"
            ."1T-112 Computer Programming 2 2 3 3 IT-111\n"
            ."15-2 Some heading that is not a subject\n";

        $codes = array_column((new SubjectListParser)->parse($ocrText, fromOcr: true), 'code');

        $this->assertSame(['IT-110', 'IT-111', 'IT-112'], $codes);
    }

    public function test_letters_are_not_repaired_in_documents_that_were_not_photos(): void
    {
        $codes = array_column((new SubjectListParser)->parse("IT-110 Introduction to Computing\n(7-111 Computer Programming 1"), 'code');

        $this->assertSame(['IT-110'], $codes);
    }

    public function test_year_and_semester_headings_are_given_to_the_rows_under_them(): void
    {
        $text = "Effective First Semester, SY 2026-2027\n"
            ."First Year FIRST SEMESTER\n"
            ."IT-101 Information Technology Fundamentals 2 NONE\n"
            ."First Year SECOND SEMESTER\n"
            ."IT-104 Discrete Mathematics 3 IT-106\n"
            ."Second YearFIRST SEMESTER\n"
            ."IT-109 IT Elective I (Lecture) 2 IT-108\n"
            ."|   Third Year   SECOND SEMESTER\n"
            ."IT-128 Capstone Project I 2 All subjects from first year\n"
            ."to third year first semester\n"
            ."IT-129 System Administration and Maintenance 2 IT-125\n"
            ."4th Year\n"
            ."Summer\n"
            ."IT-134 Practicum 6 NONE\n";

        $subjects = (new SubjectListParser)->parse($text);

        $this->assertSame(
            ['IT-101' => [1, 1], 'IT-104' => [1, 2], 'IT-109' => [2, 1], 'IT-128' => [3, 2], 'IT-129' => [3, 2], 'IT-134' => [4, 3]],
            array_combine(array_column($subjects, 'code'), array_map(fn ($s) => [$s['year_level'], $s['semester']], $subjects)),
        );
    }

    public function test_rows_before_any_year_heading_have_no_year(): void
    {
        $subjects = (new SubjectListParser)->parse("IT-110 Introduction to Computing 3\n");

        $this->assertSame([null, null], [$subjects[0]['year_level'], $subjects[0]['semester']]);
    }

    /**
     * Rows as Tesseract read them from a scanned prospectus.
     */
    private const SCANNED = "First Year FIRST SEMESTER\n"
        ."|         . PATHFit-1      Movement Competency Training          2       NONE\n"
        ."IT-101            Information Technology Fundamentals          2        NONE\n"
        ."|              _GE-103          The Contemporary World           3       NONE\n"
        ."IT-108              Programming II - Python                     2        IT-103\n"
        ."IT-108L             Programming II - Python (Laboratory)        1        IT-103L\n"
        ."~ {T-409             IT Elective | (Lecture)                    2        IT-108\n"
        ."IT-109L             IT Elective I (Laboratory)                  1        IT-108L\n"
        ."IT-110              Data Structure and Algorithms               2        IT-108\n"
        ."IT-112L.            Integrative Programming and Technologies (Laboratory)     1     IT-107L.\n"
        ."17-115              Introduction to Human Computer interaction            2      IT-107\n"
        ."IT-715L             Introduction to Human Computer Interaction (Laboratory)  1   IT-107\n"
        ."_ IT-116            CISCO | - Routing and Switching Essential      2       IT-113\n"
        ."{T-117              System Integration and Architecture |          2       IT-112\n"
        ." T-122             System Analysis and Design                      2       NONE\n"
        ."IT-1221L.           System Analysis and Design (Laboratory)        1       NONE\n"
        ."~ FT-105             Mobile Development                            2       IT-103\n"
        ."IT-421b              Information Management I (Laboratory)         1       IT-108L\n"
        ."PATHFit                                   8                             tte\n";

    public function test_scanned_rows_are_repaired(): void
    {
        $subjects = collect((new SubjectListParser)->parse(self::SCANNED, fromOcr: true))->pluck('title', 'code')->all();

        $this->assertSame([
            'PATHFIT-1' => 'Movement Competency Training',
            'IT-101' => 'Information Technology Fundamentals',
            'GE-103' => 'The Contemporary World',
            'IT-108' => 'Programming II - Python',
            'IT-108L' => 'Programming II - Python (Laboratory)',
            'IT-109' => 'IT Elective I (Lecture)',
            'IT-109L' => 'IT Elective I (Laboratory)',
            'IT-110' => 'Data Structure and Algorithms',
            'IT-112L' => 'Integrative Programming and Technologies (Laboratory)',
            'IT-115' => 'Introduction to Human Computer interaction',
            'IT-115L' => 'Introduction to Human Computer Interaction (Laboratory)',
            'IT-116' => 'CISCO I - Routing and Switching Essential',
            'IT-117' => 'System Integration and Architecture I',
            'IT-122' => 'System Analysis and Design',
            'IT-122L' => 'System Analysis and Design (Laboratory)',
            'IT-105' => 'Mobile Development',
            'IT-421B' => 'Information Management I (Laboratory)',
        ], $subjects);
    }

    public function test_typed_documents_are_not_repaired_like_scans(): void
    {
        $subjects = (new SubjectListParser)->parse("FT-105  Film Theory  3\nFT-106  Film Practice  3\n");

        $this->assertSame(['FT-105', 'FT-106'], array_column($subjects, 'code'));
    }
}
