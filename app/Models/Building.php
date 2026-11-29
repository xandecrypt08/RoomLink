<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Building extends Model
{
    use HasFactory;

    protected $fillable = [
        'campus_id',
        'building_name',
        'building_code',
        'number_of_floors',
        'description',
    ];

    public function campus()
    {
        return $this->belongsTo(Campus::class);
    }

    public function floors()
    {
        return $this->hasMany(Floor::class);
    }

    public function rooms()
    {
        return $this->hasManyThrough(Room::class, Floor::class);
    }

    /**
     * Numbers for the floors still to be added: as many as the building's
     * number of floors exceeds the floors it has, using the lowest numbers
     * from 1 that are free. Floors already added count whatever their number,
     * so a one-floor building whose floor is numbered 3 needs nothing.
     *
     * @return list<int>
     */
    public function missingFloorNumbers(): array
    {
        $taken = $this->floors->pluck('floor_number')->map(fn ($number) => (int) $number)->all();
        $needed = max(0, (int) $this->number_of_floors - count($taken));
        $numbers = [];

        for ($number = 1; count($numbers) < $needed; $number++) {
            if (! in_array($number, $taken, true)) {
                $numbers[] = $number;
            }
        }

        return $numbers;
    }

    /**
     * Add the missing floors and return how many were added.
     */
    public function createMissingFloors(): int
    {
        $missing = $this->missingFloorNumbers();

        $this->floors()->createMany(array_map(fn (int $number) => ['floor_number' => $number], $missing));
        $this->unsetRelation('floors');

        return count($missing);
    }
}
