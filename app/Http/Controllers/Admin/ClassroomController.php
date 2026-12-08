<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\Campus;
use App\Models\Facility;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Campuses: every campus with its buildings, floors
 * and rooms, plus the equipment rooms can have. Adding, editing and deleting are handled by
 * the controller of each record, which return here.
 */
class ClassroomController extends Controller
{
    public function index(Request $request): View
    {
        $campuses = Campus::with([
            'buildings' => fn ($query) => $query->orderBy('building_name'),
            'buildings.floors' => fn ($query) => $query->orderBy('floor_number'),
            'buildings.floors.rooms' => fn ($query) => $query->orderBy('room_name'),
            'buildings.floors.rooms.facilities' => fn ($query) => $query->orderBy('facility_name'),
        ])->orderBy('campus_name')->get();

        $user = $request->user();

        return view('admin.classrooms.index', [
            // A College Administrator restores only rooms their classes use.
            'canManageAllRooms' => ! $user->isCollegeAdmin(),
            'managedRoomIds' => $user->isCollegeAdmin() ? Room::usedByCollege((int) $user->college_id)->pluck('id') : collect(),
            'campuses' => $campuses,
            'floors' => $campuses->flatMap(fn (Campus $campus) => $campus->buildings->flatMap(fn (Building $building) => $building->floors)),
            'facilities' => Facility::withCount('rooms')->orderBy('facility_name')->get(),
            'editRoomId' => $request->integer('edit') ?: null,
        ]);
    }
}
