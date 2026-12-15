<?php

namespace Database\Seeders;

use App\Models\AcademicTerm;
use App\Models\ClassSession;
use App\Models\College;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Room;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use App\Support\ScheduleConflicts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Test faculty for the final demonstration: five from each college, each with
 * a login and a load of five subjects (15 units, ten meetings a week).
 *
 * Classes are placed around the current semester's timetable, so no room,
 * faculty member or section is double-booked. Each college's classes are
 * spread over the whole week, Monday to Saturday, so there are classes to
 * show at any hour. BSIT students without a section join their year's.
 *
 * Safe to run more than once: what already exists is left as it is.
 * Needs the programs, departments and rooms to be in the database.
 *
 * Run with: php artisan db:seed --class=FinalDemoSeeder
 */
class FinalDemoSeeder extends Seeder
{
    /**
     * Each class meets twice a week, for an hour and a half.
     *
     * @var list<array{0: string, 1: string}>
     */
    private const DAY_PAIRS = [['M', 'Th'], ['T', 'F'], ['W', 'S']];

    /**
     * @var list<array{0: string, 1: string}>
     */
    private const TIMES = [
        ['07:30:00', '09:00:00'],
        ['09:00:00', '10:30:00'],
        ['10:30:00', '12:00:00'],
        ['13:00:00', '14:30:00'],
        ['14:30:00', '16:00:00'],
        ['16:00:00', '17:30:00'],
        ['17:30:00', '19:00:00'],
    ];

    /**
     * The building where a program's sections have these classes.
     *
     * @var array<string, string>
     */
    private const BUILDINGS = ['COE' => 'BLDG-MSR', 'CAS' => 'BLDG-HUM', 'CME' => 'BLDG-CME', 'BSIT' => 'BLDG-ORC'];

    /**
     * Sections by program. The first digit is the year level.
     *
     * @var array<string, list<string>>
     */
    private const SECTIONS = [
        'BSIT' => ['AI11', 'AI21', 'AI22', 'AI31', 'AI33', 'AI41'],
        'BEED' => ['BEED11', 'BEED21'],
        'BECEd' => ['BECED11'],
        'BPEd' => ['BPED11'],
        'BSED' => ['BSED-M21', 'BSED-E21'],
        'BAEL' => ['BAEL11', 'BAEL21'],
        'BAPoS' => ['BAPOS11'],
        'BAComm' => ['BACOMM11'],
        'BSBIo' => ['BSBIO11', 'BSBIO21'],
        'BSSW' => ['BSSW11'],
        'BSEntrep' => ['BSENTREP11', 'BSENTREP21'],
        'BSTM' => ['BSTM11', 'BSTM12', 'BSTM21'],
        'BSHM' => ['BSHM11', 'BSHM12', 'BSHM21'],
    ];

    /**
     * @var array<string, string>
     */
    private const SUBJECTS = [
        'GE-101' => 'Understanding the Self',
        'GE-102' => 'Reading in Philippine History',
        'GE-104' => 'Mathematics in the Modern World',
        'GE-105' => 'Purposive Communication',
        'GE-117' => 'The Entrepreneurial Mind (Elective)',
        'GE-119' => 'Philippine Popular Culture (Elective)',
        'NSTP-101' => 'National Service Training Program 1',
        'PATHFIT-1' => 'Movement Competency Training',
        'PATHFIT-3' => 'Physical Activities Towards Health and Fitness I',
        'PROFED-101' => 'The Child and Adolescent Learners and Learning Principles',
        'PROFED-201' => 'Facilitating Learner-Centered Teaching',
        'EED-101' => 'Good Manners and Right Conduct',
        'EED-201' => 'Teaching Science in the Elementary Grades',
        'EED-202' => 'Teaching Mathematics in the Primary Grades',
        'BPED-101' => 'Philosophical and Socio-Anthropological Foundations of Physical Education',
        'BPED-102' => 'Anatomy and Physiology of Human Movement',
        'SEDM-201' => 'College and Advanced Algebra',
        'SEDM-202' => 'Trigonometry',
        'SEDM-203' => 'Plane and Solid Geometry',
        'SEDE-201' => 'Introduction to Linguistics',
        'SEDE-202' => 'Structure of English',
        'BECED-101' => 'Foundations of Early Childhood Education',
        'BECED-102' => 'Play and Developmentally Appropriate Practices',
        'BAEL-101' => 'Introduction to Language Study',
        'BAEL-102' => 'Survey of Philippine Literature in English',
        'BAEL-201' => 'English Phonology and Morphology',
        'BAEL-202' => 'English Syntax',
        'POS-101' => 'Fundamentals of Political Science',
        'POS-102' => 'Introduction to Philippine Politics and Governance',
        'COMM-101' => 'Introduction to Communication Media',
        'COMM-102' => 'Communication Theory',
        'BIO-101' => 'General Botany',
        'BIO-102' => 'General Zoology',
        'CHEM-101' => 'General Chemistry',
        'BIO-201' => 'Genetics',
        'BIO-202' => 'General Ecology',
        'SW-101' => 'Philosophy and Foundations of Social Work',
        'SW-102' => 'Social Welfare Policies, Programs and Services',
        'ENT-101' => 'Entrepreneurial Behavior',
        'ENT-102' => 'Microeconomics',
        'ENT-201' => 'Opportunity Seeking',
        'THC-101' => 'Macro Perspective of Tourism and Hospitality',
        'THC-102' => 'Quality Service Management in Tourism and Hospitality',
        'TOUR-101' => 'Global Culture and Tourism Geography',
        'TOUR-102' => 'Philippine Tourism, Geography and Culture',
        'TOUR-201' => 'Tour and Travel Management',
        'TOUR-202' => 'Transportation Management',
        'TOUR-203' => 'Sustainable Tourism',
        'HOSP-101' => 'Kitchen Essentials and Basic Food Preparation',
        'HOSP-102' => 'Fundamentals in Lodging Operations',
        'HOSP-201' => 'Fundamentals in Food Service Operations',
        'HOSP-202' => 'Bar and Beverage Management',
        'HOSP-203' => 'Supply Chain Management in Hospitality Industry',
    ];

    /**
     * Made-up people, by college: name, faculty unit, and their load as
     * subject and section.
     *
     * @var array<string, list<array{0: string, 1: string, 2: string, 3: list<array{0: string, 1: string}>}>>
     */
    private const FACULTY = [
        'COE' => [
            ['Teresita', 'Abrenica', 'BEED Unit', [['PROFED-101', 'BEED11'], ['EED-101', 'BEED11'], ['EED-201', 'BEED21'], ['EED-202', 'BEED21'], ['PROFED-201', 'BEED21']]],
            ['Rolando', 'Magbanua', 'BPED Unit', [['PATHFIT-1', 'AI11'], ['PATHFIT-3', 'AI21'], ['PATHFIT-3', 'AI22'], ['BPED-101', 'BPED11'], ['BPED-102', 'BPED11']]],
            ['Celestina', 'Orbeta', 'BSED-Mathematics Unit', [['SEDM-201', 'BSED-M21'], ['SEDM-202', 'BSED-M21'], ['SEDM-203', 'BSED-M21'], ['GE-104', 'BEED11'], ['GE-104', 'BPED11']]],
            ['Marvin', 'Dacuycuy', 'BSED-English Unit', [['GE-105', 'AI21'], ['GE-105', 'AI22'], ['SEDE-201', 'BSED-E21'], ['SEDE-202', 'BSED-E21'], ['GE-105', 'BSED-E21']]],
            ['Florinda', 'Salazar', 'BECED Unit', [['NSTP-101', 'AI11'], ['BECED-101', 'BECED11'], ['BECED-102', 'BECED11'], ['PROFED-101', 'BECED11'], ['PROFED-101', 'BPED11']]],
        ],
        'CAS' => [
            ['Imelda', 'Quiambao', 'BAEL / Languages and Literature Unit Faculty', [['BAEL-101', 'BAEL11'], ['BAEL-102', 'BAEL11'], ['BAEL-201', 'BAEL21'], ['BAEL-202', 'BAEL21'], ['GE-105', 'BAEL11']]],
            ['Ernesto', 'Villaflor', 'BAPoS / Social Science Unit Faculty', [['GE-102', 'AI11'], ['POS-101', 'BAPOS11'], ['POS-102', 'BAPOS11'], ['GE-102', 'BAPOS11'], ['GE-102', 'BAEL11']]],
            ['Katrina', 'Belmonte', 'BAComm Unit Faculty', [['GE-119', 'AI31'], ['GE-119', 'AI33'], ['COMM-101', 'BACOMM11'], ['COMM-102', 'BACOMM11'], ['GE-105', 'BACOMM11']]],
            ['Dominador', 'Pacheco', 'BSBio / Science Unit Faculty', [['BIO-101', 'BSBIO11'], ['BIO-102', 'BSBIO11'], ['CHEM-101', 'BSBIO11'], ['BIO-201', 'BSBIO21'], ['BIO-202', 'BSBIO21']]],
            ['Lourdes', 'Enriquez', 'BSSW Unit Faculty', [['GE-101', 'AI11'], ['SW-101', 'BSSW11'], ['SW-102', 'BSSW11'], ['GE-101', 'BSSW11'], ['GE-101', 'BSBIO11']]],
        ],
        'CME' => [
            ['Reynaldo', 'Tiongson', 'Entrepreneurship Department', [['GE-117', 'AI31'], ['GE-117', 'AI33'], ['ENT-101', 'BSENTREP11'], ['ENT-102', 'BSENTREP11'], ['ENT-201', 'BSENTREP21']]],
            ['Angelica', 'Navarro', 'Tourism Management Department Faculty', [['TOUR-101', 'BSTM11'], ['TOUR-102', 'BSTM11'], ['TOUR-201', 'BSTM21'], ['TOUR-202', 'BSTM21'], ['TOUR-101', 'BSTM12']]],
            ['Benedicto', 'Lacson', 'Tourism Management Department Faculty', [['THC-101', 'BSTM11'], ['THC-101', 'BSTM12'], ['TOUR-102', 'BSTM12'], ['TOUR-203', 'BSTM21'], ['THC-102', 'BSTM21']]],
            ['Rosalinda', 'Fajardo', 'Hospitality Management Department Faculty', [['HOSP-101', 'BSHM11'], ['HOSP-102', 'BSHM11'], ['HOSP-201', 'BSHM21'], ['HOSP-202', 'BSHM21'], ['HOSP-101', 'BSHM12']]],
            ['Gilbert', 'Sarmiento', 'Hospitality Management Department Faculty', [['THC-101', 'BSHM11'], ['THC-101', 'BSHM12'], ['HOSP-102', 'BSHM12'], ['HOSP-203', 'BSHM21'], ['THC-102', 'BSHM21']]],
        ],
    ];

    public function run(ScheduleConflicts $conflicts): void
    {
        DB::transaction(function () use ($conflicts): void {
            $term = AcademicTerm::current();
            $sections = $this->seedSections();

            foreach (self::FACULTY as $collegeCode => $members) {
                $college = College::where('college_code', $collegeCode)->firstOrFail();

                foreach ($members as $position => [$firstName, $lastName, $unit, $load]) {
                    $faculty = $this->seedFacultyMember($college, $position + 1, $firstName, $lastName, $unit);

                    foreach ($load as $number => [$subjectCode, $sectionName]) {
                        // A different first choice for each of the college's
                        // classes fills every hour of the week.
                        $this->seedClass($conflicts, $term, $faculty, $this->subject($subjectCode, $sections[$sectionName]), $sections[$sectionName], $number * count($members) + $position);
                    }
                }
            }

            $this->enrollStudents($term, $sections);
        });
    }

    /**
     * @return Collection<string, Section> keyed by name
     */
    private function seedSections(): Collection
    {
        return collect(self::SECTIONS)->flatMap(function (array $names, string $programCode): array {
            $program = Program::where('program_code', $programCode)->firstOrFail();

            return collect($names)->mapWithKeys(fn (string $name): array => [
                $name => Section::firstOrCreate(['section_name' => $name], ['program_id' => $program->id])->load('program.college'),
            ])->all();
        });
    }

    /**
     * The faculty record and its account. As for any new account, the first
     * password is the last name.
     */
    private function seedFacultyMember(College $college, int $number, string $firstName, string $lastName, string $unit): Faculty
    {
        $employeeId = "DEMO-{$college->college_code}{$number}";
        $details = [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => strtolower("demo.{$college->college_code}{$number}@roomlink.edu.ph"),
        ];

        User::firstOrCreate(
            ['employee_student_id' => $employeeId],
            [...$details, 'role' => 'faculty', 'password' => $lastName, 'is_active' => true],
        );

        // Saving the record links it to the account with its employee number.
        return Faculty::firstOrCreate(['employee_id' => $employeeId], [
            ...$details,
            'department_id' => Department::where('college_id', $college->id)->where('department_name', $unit)->firstOrFail()->id,
        ]);
    }

    /**
     * The subject, in the prospectus of the section's program.
     */
    private function subject(string $code, Section $section): Subject
    {
        $subject = Subject::firstOrCreate(['subject_code' => $code], ['subject_name' => self::SUBJECTS[$code]]);

        if (! $subject->programs()->whereKey($section->program_id)->exists()) {
            $subject->programs()->attach($section->program_id, ['year_level' => $this->yearLevel($section), 'semester' => 1]);
        }

        return $subject;
    }

    private function yearLevel(Section $section): int
    {
        return (int) substr($section->section_name, -2, 1);
    }

    /**
     * Put the class in the first free place from its preferred time on.
     */
    private function seedClass(ScheduleConflicts $conflicts, AcademicTerm $term, Faculty $faculty, Subject $subject, Section $section, int $preferred): void
    {
        $class = [
            'academic_term_id' => $term->id,
            'faculty_id' => $faculty->id,
            'subject_id' => $subject->id,
            'section_id' => $section->id,
        ];

        if (ClassSession::where($class)->exists()) {
            return;
        }

        $places = count(self::DAY_PAIRS) * count(self::TIMES);

        for ($try = 0; $try < $places; $try++) {
            $place = ($preferred + $try) % $places;
            $days = self::DAY_PAIRS[$place % count(self::DAY_PAIRS)];
            [$start, $end] = self::TIMES[intdiv($place, count(self::DAY_PAIRS))];

            foreach ($this->roomsFor($section) as $room) {
                $meetings = collect($days)->map(fn (string $day): array => [
                    ...$class, 'room_id' => $room->id, 'day' => $day, 'start_time' => $start, 'end_time' => $end, 'status' => 'active',
                ]);
                $errors = $meetings->flatMap(fn (array $meeting): array => $conflicts->find($meeting));

                if ($errors->isEmpty()) {
                    $meetings->each(fn (array $meeting) => ClassSession::create($meeting));

                    return;
                }

                // Another room doesn't help when the people are busy.
                if ($errors->has('faculty_id') || $errors->has('section_id')) {
                    break;
                }
            }
        }

        throw new RuntimeException("No free time and room for {$subject->subject_code} of {$section->section_name}.");
    }

    /**
     * Rooms of the section's building, or any room if it has none.
     *
     * @return Collection<int, Room>
     */
    private function roomsFor(Section $section): Collection
    {
        $code = self::BUILDINGS[$section->program->program_code] ?? self::BUILDINGS[$section->program->college->college_code];
        $rooms = Room::where('status', '!=', 'maintenance')->orderBy('room_name');
        $inBuilding = (clone $rooms)->whereHas('floor.building', fn ($building) => $building->where('building_code', $code))->get();

        return $inBuilding->isNotEmpty() ? $inBuilding : $rooms->get();
    }

    /**
     * Put BSIT students who have no section in their year's first one. A
     * student ID starts with the year they entered, e.g. 24 for 2024.
     *
     * @param  Collection<string, Section>  $sections
     */
    private function enrollStudents(AcademicTerm $term, Collection $sections): void
    {
        User::where('role', 'student')
            ->whereRelation('program', 'program_code', 'BSIT')
            ->whereDoesntHave('sections')
            ->get()
            ->each(function (User $student) use ($term, $sections): void {
                $yearLevel = $term->school_year - (2000 + (int) substr($student->employee_student_id, 0, 2)) + 1;

                $student->sections()->attach($sections['AI'.max(1, min(4, $yearLevel)).'1']);
            });
    }
}
