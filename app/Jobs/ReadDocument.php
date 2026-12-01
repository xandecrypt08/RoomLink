<?php

namespace App\Jobs;

use App\Support\SubjectImport\BackgroundReading;
use App\Support\SubjectImport\DocumentText;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Reads an uploaded photo or scanned PDF with OCR in the background, page by
 * page, so a long scan isn't cut off by the browser or the tunnel waiting
 * for it. The result is kept for the import to carry on with.
 */
class ReadDocument implements ShouldQueue
{
    use Queueable;

    /**
     * OCR of the largest PDF allowed, with time to spare.
     */
    public int $timeout = 1200;

    public int $tries = 1;

    public function __construct(public string $id) {}

    public function handle(DocumentText $documentText, BackgroundReading $reading): void
    {
        $state = $reading->state($this->id);

        if ($state === null) {
            return;
        }

        $file = new UploadedFile(Storage::disk('local')->path($state['path']), $state['fileName'], null, null, true);

        try {
            $extracted = $documentText->extract($file, fn (int $page, int $pages) => $reading->update($this->id, ['page' => $page, 'pages' => $pages]));

            $reading->update($this->id, [
                'status' => BackgroundReading::DONE,
                'text' => $extracted->text,
                'usedOcr' => $extracted->usedOcr,
                'pages' => $extracted->pages,
            ]);
        } catch (RuntimeException $exception) {
            $reading->update($this->id, ['status' => BackgroundReading::FAILED, 'message' => $exception->getMessage()]);
        } finally {
            Storage::disk('local')->delete($state['path']);
        }
    }
}
