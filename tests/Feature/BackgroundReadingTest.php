<?php

namespace Tests\Feature;

use App\Jobs\ReadDocument;
use App\Models\Program;
use App\Models\User;
use App\Support\SubjectImport\BackgroundReading;
use App\Support\SubjectImport\DocumentText;
use App\Support\SubjectImport\ExtractedText;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BackgroundReadingTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    private Program $bsit;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Queue::fake();
        config(['queue.default' => 'database']);

        $this->admin = User::factory()->admin()->create();
        $this->bsit = Program::factory()->create(['program_code' => 'BSIT']);
    }

    private function workerIsRunning(): void
    {
        Cache::put(BackgroundReading::WORKER_KEY, now()->getTimestamp(), 60);
    }

    private function uploadPhoto(): TestResponse
    {
        return $this->actingAs($this->admin)
            ->from(route('curriculum.index'))
            ->post(route('subjects.import.preview'), [
                'document' => UploadedFile::fake()->image('prospectus.jpg', 40, 40),
                'programs' => [$this->bsit->id],
            ]);
    }

    private function readingId(TestResponse $response): string
    {
        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    public function test_a_photo_is_read_in_the_background_when_the_worker_is_running(): void
    {
        $this->workerIsRunning();

        $response = $this->uploadPhoto();
        $id = $this->readingId($response);

        $response->assertRedirect(route('documents.reading', $id));
        Queue::assertPushed(ReadDocument::class, fn (ReadDocument $job) => $job->id === $id);
        Storage::disk('local')->assertExists('readings/'.$id.'.jpg');

        $this->actingAs($this->admin)
            ->get(route('documents.reading', $id))
            ->assertOk()
            ->assertSee('prospectus.jpg is being read.')
            ->assertSee('action="'.route('subjects.import.preview').'"', false)
            ->assertSee('name="programs[0]" value="'.$this->bsit->id.'"', false)
            ->assertSee('name="reading" value="'.$id.'"', false);

        $this->actingAs($this->admin)
            ->getJson(route('documents.reading.status', $id))
            ->assertExactJson(['status' => 'waiting', 'page' => 0, 'pages' => 0, 'message' => null]);
    }

    public function test_when_the_reading_is_done_the_import_carries_on_with_its_text(): void
    {
        $this->workerIsRunning();
        $id = $this->readingId($this->uploadPhoto());

        app(BackgroundReading::class)->update($id, [
            'status' => BackgroundReading::DONE,
            'text' => "IT-110\tIntroduction to Computing\t3",
            'usedOcr' => true,
            'pages' => 1,
        ]);

        $this->actingAs($this->admin)
            ->post(route('subjects.import.preview'), ['programs' => [$this->bsit->id], 'reading' => $id])
            ->assertOk()
            ->assertViewIs('admin.subjects.import-preview')
            ->assertSee('prospectus.jpg')
            ->assertSee('IT-110')
            ->assertSee('read from pictures');
    }

    public function test_a_file_that_could_not_be_read_returns_to_the_upload_page(): void
    {
        $this->workerIsRunning();
        $id = $this->readingId($this->uploadPhoto());

        app(BackgroundReading::class)->update($id, ['status' => BackgroundReading::FAILED, 'message' => 'This photo couldn\'t be read.']);

        $this->actingAs($this->admin)
            ->getJson(route('documents.reading.status', $id))
            ->assertJson(['status' => 'failed', 'message' => 'This photo couldn\'t be read.']);

        $this->actingAs($this->admin)
            ->post(route('subjects.import.preview'), ['programs' => [$this->bsit->id], 'reading' => $id])
            ->assertRedirect(route('curriculum.index'))
            ->assertSessionHasErrors(['document' => 'This photo couldn\'t be read.']);
    }

    public function test_without_a_running_worker_the_file_is_read_straight_away(): void
    {
        $this->uploadPhoto();

        Queue::assertNothingPushed();
    }

    public function test_typed_files_are_read_straight_away(): void
    {
        $this->workerIsRunning();

        $this->actingAs($this->admin)
            ->post(route('subjects.import.preview'), [
                'document' => UploadedFile::fake()->createWithContent('prospectus.txt', "IT-110\tIntroduction to Computing\t3"),
                'programs' => [$this->bsit->id],
            ])
            ->assertOk()
            ->assertSee('IT-110');

        Queue::assertNothingPushed();
    }

    public function test_only_the_person_who_uploaded_can_follow_the_reading(): void
    {
        $this->workerIsRunning();
        $id = $this->readingId($this->uploadPhoto());
        $other = User::factory()->admin()->create();

        $this->actingAs($other)->get(route('documents.reading', $id))->assertNotFound();
        $this->actingAs($other)->getJson(route('documents.reading.status', $id))->assertNotFound();
        $this->actingAs($other)
            ->post(route('subjects.import.preview'), ['programs' => [$this->bsit->id], 'reading' => $id])
            ->assertSessionHasErrors(['document' => 'This upload has expired. Please upload the file again.']);
    }

    public function test_the_job_reads_page_by_page_and_keeps_the_text(): void
    {
        $this->workerIsRunning();
        $id = $this->readingId($this->uploadPhoto());
        $pagesSeen = [];

        $this->mock(DocumentText::class, function ($mock) use (&$pagesSeen): void {
            $mock->shouldReceive('extract')->once()->andReturnUsing(function (UploadedFile $file, $progress) use (&$pagesSeen): ExtractedText {
                foreach ([1, 2] as $page) {
                    $progress($page, 2);
                    $pagesSeen[] = app(BackgroundReading::class)->state($this->readingIdFromFile($file))['page'];
                }

                return new ExtractedText('IT-110 Introduction to Computing 3', true, 2);
            });
        });

        (new ReadDocument($id))->handle(app(DocumentText::class), app(BackgroundReading::class));

        $state = app(BackgroundReading::class)->state($id);
        $this->assertSame([1, 2], $pagesSeen);
        $this->assertSame([BackgroundReading::DONE, 'IT-110 Introduction to Computing 3', true, 2], [$state['status'], $state['text'], $state['usedOcr'], $state['pages']]);
        Storage::disk('local')->assertMissing('readings/'.$id.'.jpg');
    }

    private function readingIdFromFile(UploadedFile $file): string
    {
        return pathinfo($file->getRealPath(), PATHINFO_FILENAME);
    }
}
