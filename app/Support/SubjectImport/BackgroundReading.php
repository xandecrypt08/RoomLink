<?php

namespace App\Support\SubjectImport;

use App\Exceptions\ReadingInBackground;
use App\Jobs\ReadDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads an import's uploaded file, in the background when it needs OCR.
 *
 * Imports call read() where they used to read the file directly. A photo or
 * scanned PDF is handed to a background job (when the queue worker is
 * running) and the user waits on a "Reading page 2 of 3" page, which then
 * sends the import's form again with the reading's id instead of the file.
 * On that second visit read() returns the finished text, so each import
 * carries on exactly as before. Other files are read straight away.
 */
class BackgroundReading
{
    public const WAITING = 'waiting';

    public const DONE = 'done';

    public const FAILED = 'failed';

    /**
     * The form field the reading's id is sent back in.
     */
    public const FIELD = 'reading';

    /**
     * Set by the queue worker while it runs (see AppServiceProvider).
     */
    public const WORKER_KEY = 'roomlink:queue-worker-seen';

    public function __construct(private DocumentText $documentText) {}

    /**
     * The text of the uploaded file, or (by throwing a redirect) the start of
     * reading it in the background.
     *
     * @throws RuntimeException when the file can't be read
     * @throws ReadingInBackground to the reading page
     */
    public function read(Request $request, string $field = 'document'): ExtractedText
    {
        if ($request->filled(self::FIELD)) {
            return $this->finished($request);
        }

        $file = $request->file($field);

        if (! $this->workerIsRunning() || ! $this->documentText->needsOcr($file)) {
            // Scanned PDFs are read page by page with OCR, several seconds a page.
            set_time_limit(60 + 30 * DocumentText::MAX_PAGES);

            return $this->documentText->extract($file);
        }

        $id = (string) Str::uuid();
        $path = $file->storeAs('readings', $id.'.'.strtolower($file->getClientOriginalExtension()), 'local');

        Cache::put($this->key($id), [
            'status' => self::WAITING,
            'user_id' => $request->user()->id,
            'path' => $path,
            'fileName' => $file->getClientOriginalName(),
            'page' => 0,
            'pages' => 0,
            // To carry on: the same form, sent again with the reading instead of the file.
            'action' => $request->url(),
            'inputs' => $request->except(['_token', $field]),
            'back' => url()->previous(),
        ], now()->addHours(2));

        ReadDocument::dispatch($id);

        throw new ReadingInBackground($id);
    }

    /**
     * The uploaded file's name, from the upload or the reading.
     */
    public function fileName(Request $request, string $field = 'document'): string
    {
        return $request->filled(self::FIELD)
            ? (string) ($this->state((string) $request->input(self::FIELD))['fileName'] ?? 'your file')
            : $request->file($field)->getClientOriginalName();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function state(string $id): ?array
    {
        return Cache::get($this->key($id));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function update(string $id, array $changes): void
    {
        $state = $this->state($id);

        if ($state !== null) {
            Cache::put($this->key($id), [...$state, ...$changes], now()->addHours(2));
        }
    }

    /**
     * A queue worker has been seen in the last half minute.
     */
    public function workerIsRunning(): bool
    {
        return config('queue.default') !== 'sync'
            && Cache::get(self::WORKER_KEY, 0) >= now()->subSeconds(30)->getTimestamp();
    }

    /**
     * The finished reading the form came back with. Mistakes in the import
     * ("no subjects found") send the user back to where they uploaded.
     */
    private function finished(Request $request): ExtractedText
    {
        $state = $this->state((string) $request->input(self::FIELD));

        if ($state === null || $state['user_id'] !== $request->user()->id) {
            throw new RuntimeException('This upload has expired. Please upload the file again.');
        }

        $request->session()->setPreviousUrl($state['back']);

        if ($state['status'] === self::FAILED) {
            throw new RuntimeException($state['message']);
        }

        if ($state['status'] !== self::DONE) {
            throw new ReadingInBackground((string) $request->input(self::FIELD));
        }

        return new ExtractedText($state['text'], $state['usedOcr'], $state['pages']);
    }

    private function key(string $id): string
    {
        return 'roomlink:reading:'.$id;
    }
}
