<?php

namespace Database\Seeders;

use App\Models\College;
use App\Models\Department;
use Illuminate\Database\Seeder;

/**
 * The faculty units of Leyte Normal University's colleges.
 *
 * Safe to run more than once: units are matched by college and name, and
 * the colleges are added first if they are missing.
 */
class DepartmentSeeder extends Seeder
{
    /**
     * College code => [group => unit names]. An empty group means the unit
     * isn't in a group within its college.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const UNITS = [
        'COE' => [
            'Elementary Education Faculty' => [
                'BEED Unit',
                'BSNED Unit',
                'BECED Unit',
                'BTLED Unit',
            ],
            'Secondary Education Faculty' => [
                'BPED Unit',
                'BSED-Filipino Unit',
                'BSED-Mathematics Unit',
                'BSED-English Unit',
                'BSED-Science Unit',
                'BSED-Values Education Unit',
                'BSED-Social Studies Unit',
                'BSED-Social Studies (Part-Timer/Full Time)',
            ],
        ],
        'CAS' => [
            '' => [
                'BAComm Unit Faculty',
                'BAEL / Languages and Literature Unit Faculty',
                'BAPoS / Social Science Unit Faculty',
                'BMME Unit Faculty',
                'BSSW Unit Faculty',
                'BLIS Unit Faculty',
                'BSBio / Science Unit Faculty',
                'BSIT Unit Faculty',
            ],
        ],
        'CME' => [
            '' => [
                'Tourism Management Department Faculty',
                'Hospitality Management Department Faculty',
                'Entrepreneurship Department',
            ],
        ],
    ];

    public function run(): void
    {
        if (College::query()->whereIn('college_code', array_keys(self::UNITS))->count() < count(self::UNITS)) {
            $this->call(ProgramSeeder::class);
        }

        foreach (self::UNITS as $collegeCode => $groups) {
            $college = College::where('college_code', $collegeCode)->firstOrFail();

            foreach ($groups as $group => $units) {
                foreach ($units as $unit) {
                    Department::updateOrCreate(
                        ['college_id' => $college->id, 'department_name' => $unit],
                        ['department_group' => $group !== '' ? $group : null],
                    );
                }
            }
        }
    }
}
