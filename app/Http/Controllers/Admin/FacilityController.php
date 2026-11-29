<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use Illuminate\Http\Request;

/**
 * Equipment rooms can have, such as a projector. Stored as facilities.
 */
class FacilityController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'facility_name' => 'required|string|max:100|unique:facilities,facility_name',
        ], [], ['facility_name' => 'equipment name']);

        Facility::create($validated);

        return redirect()
            ->route('classrooms.index')
            ->with('success', 'Equipment added successfully.');
    }

    public function update(Request $request, Facility $facility)
    {
        $validated = $request->validate([
            'facility_name' => [
                'required',
                'string',
                'max:100',
                'unique:facilities,facility_name,'.$facility->id,
            ],
        ], [], ['facility_name' => 'equipment name']);

        $facility->update($validated);

        return redirect()
            ->route('classrooms.index')
            ->with('success', 'Equipment updated successfully.');
    }

    public function destroy(Facility $facility)
    {
        $facility->rooms()->detach();

        $facility->delete();

        return redirect()
            ->route('classrooms.index')
            ->with('success', 'Equipment deleted successfully.');
    }
}
