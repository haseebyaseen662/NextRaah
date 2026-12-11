<?php

namespace App\Jobs;

use App\Models\AdmissionEvent;
use App\Models\ScrapeBatch;
use App\Models\ScrapeBatchItem;
use App\Models\University;
use App\Services\PythonScraperRunner;
use DateTimeInterface;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ScrapeUniversityJob implements ShouldBeUnique, ShouldQueue
{
    use Batchable;
    use Queueable;

    public int $tries = 50;

    public int $timeout = 900;

    public int $uniqueFor = 3600;

    public function __construct(
        public int $scrapeBatchId,
        public int $scrapeBatchItemId,
        public int $universityId,
        public string $universitySlug,
        public bool $force = false,
    ) {}

    public function uniqueId(): string
    {
        return 'scrape-item-'.$this->scrapeBatchItemId;
    }

    public function retryUntil(): DateTimeInterface
    {
        $deadline = ScrapeBatch::query()->whereKey($this->scrapeBatchId)->value('deadline_at');

        if ($deadline !== null) {
            return $deadline;
        }

        return now()->addHours(max(1, (int) config('scrape.batch_max_hours', 6)));
    }

    public function handle(PythonScraperRunner $runner): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $item = ScrapeBatchItem::query()->find($this->scrapeBatchItemId);
        $university = University::query()->find($this->universityId);
        $batch = ScrapeBatch::query()->find($this->scrapeBatchId);

        if ($item === null || $university === null || $batch === null) {
            return;
        }

        if ($batch->isPastDeadline()) {
            $item->forceFill([
                'status' => ScrapeBatchItem::STATUS_FAILED,
                'error' => 'Scrape batch deadline exceeded',
                'finished_at' => now(),
                'deferred_until' => null,
            ])->save();
            $university->recordScrapeFailure('Scrape batch deadline exceeded');

            return;
        }

        $eventsBefore = AdmissionEvent::query()
            ->where('university_id', $university->id)
            ->count();

        $relativeDir = 'scrape-artifacts/'.$this->scrapeBatchId.'/'.$this->universitySlug;
        $absoluteDir = Storage::disk('local')->path($relativeDir);
        File::ensureDirectoryExists($absoluteDir);

        $item->forceFill([
            'status' => ScrapeBatchItem::STATUS_RUNNING,
            'started_at' => $item->started_at ?? now(),
            'finished_at' => null,
            'deferred_until' => null,
            'artifact_path' => $relativeDir,
            'error' => null,
        ])->save();

        $args = [
            '--university-slug',
            $this->universitySlug,
            '--artifact-dir',
            $absoluteDir,
        ];

        if ($this->force) {
            $args[] = '--force';
        }

        $result = $runner->run($args);

        $metaPath = $absoluteDir.DIRECTORY_SEPARATOR.'meta.json';
        $meta = is_file($metaPath)
            ? (json_decode((string) file_get_contents($metaPath), true) ?: [])
            : [];

        if (($meta['error_code'] ?? null) === 'groq_tpd') {
            $retryAfter = max(60, (int) ($meta['retry_after'] ?? 900));
            $secondsLeft = $batch->deadline_at !== null
                ? max(60, (int) now()->diffInSeconds($batch->deadline_at, false))
                : $retryAfter;
            $releaseIn = min($retryAfter, $secondsLeft);

            $error = is_string($meta['error'] ?? null) && $meta['error'] !== ''
                ? $meta['error']
                : 'Groq daily token quota exhausted';

            $item->forceFill([
                'status' => ScrapeBatchItem::STATUS_DEFERRED,
                'error' => $error,
                'deferred_until' => now()->addSeconds($releaseIn),
                'finished_at' => null,
            ])->save();

            $this->release($releaseIn);

            return;
        }

        $error = null;
        if (! $result['successful']) {
            $error = trim($result['error_output'] !== '' ? $result['error_output'] : $result['output']);
            if ($error === '') {
                $error = 'Scraper exited with code '.$result['exit_code'];
            }
            if (isset($meta['error']) && is_string($meta['error']) && $meta['error'] !== '') {
                $error = $meta['error'];
            }
        } elseif (isset($meta['error']) && is_string($meta['error']) && $meta['error'] !== '') {
            $error = $meta['error'];
        }

        $pages = $meta['pages'] ?? [];
        if (! is_array($pages)) {
            $pages = [];
        }

        $eventsAfter = AdmissionEvent::query()
            ->where('university_id', $university->id)
            ->count();

        $succeeded = $error === null;

        $item->forceFill([
            'status' => $succeeded ? ScrapeBatchItem::STATUS_SUCCEEDED : ScrapeBatchItem::STATUS_FAILED,
            'error' => $error,
            'pages_json' => $pages,
            'events_created' => max(0, $eventsAfter - $eventsBefore),
            'finished_at' => now(),
            'deferred_until' => null,
        ])->save();

        if ($succeeded) {
            $university->recordScrapeSuccess();
        } else {
            $university->recordScrapeFailure($error);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $item = ScrapeBatchItem::query()->find($this->scrapeBatchItemId);
        $university = University::query()->find($this->universityId);

        if ($item === null) {
            return;
        }

        if (in_array($item->status, [ScrapeBatchItem::STATUS_SUCCEEDED, ScrapeBatchItem::STATUS_FAILED], true)) {
            return;
        }

        $message = $exception?->getMessage() ?: 'Scrape batch deadline exceeded';

        $item->forceFill([
            'status' => ScrapeBatchItem::STATUS_FAILED,
            'error' => $message,
            'finished_at' => now(),
            'deferred_until' => null,
        ])->save();

        $university?->recordScrapeFailure($message);
    }
}
