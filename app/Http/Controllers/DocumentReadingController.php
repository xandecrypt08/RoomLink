<?php

namespace App\Http\Controllers;

use App\Support\SubjectImport\BackgroundReading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/**
 * The wait while an import's photo or scanned PDF is read in the background:
 * a page showing "Reading page 2 of 3", which carries on with the import
 * when the reading is done.
 */
class DocumentReadingController extends Controller
{
    public function show(Request $request, string $reading, BackgroundReading $readings): View
    {
        $state = $this->state($request, $reading, $readings);

        return view('documents.reading', [
            'reading' => $reading,
            'fileName' => $state['fileName'],
            'action' => $state['action'],
            // The import's form, sent again with the reading instead of the file.
            'fields' => collect(Arr::dot($state['inputs']))
                ->mapWithKeys(fn ($value, string $key) => [preg_replace('/\.([^.]+)/', '[$1]', $key) => $value])
                ->put(BackgroundReading::FIELD, $reading)
                ->all(),
            'back' => $state['back'],
        ]);
    }

    public function status(Request $request, string $reading, BackgroundReading $readings): JsonResponse
    {
        $state = $this->state($request, $reading, $readings);

        return response()->json([
            'status' => $state['status'],
            'page' => $state['page'],
            'pages' => $state['pages'],
            'message' => $state['message'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Request $request, string $reading, BackgroundReading $readings): array
    {
        $state = $readings->state($reading);

        abort_if($state === null || $state['user_id'] !== $request->user()->id, 404);

        return $state;
    }
}
