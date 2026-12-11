<?php

namespace App\Jobs;

use App\Models\ScrapeBatch;
use App\Models\ScrapeBatchItem;
use App\Models\University;
use App\Services\BuildScrapeSnapshot;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Throwable;

class DispatchScrapeBatchJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function __construct(
        public string $trigger = ScrapeBatch::TRIGGER_SCHEDULED,
        public bool $force = false,
    ) {}

    public function uniqueId(): string
    {
        return 'dispatch-scrape-batch';
    }

    public function handle(): void
    {
        $universities = University::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'slug']);

        if ($universities->isEmpty()) {
            return;
        }

        $maxHours = max(1, (int) config('scrape.batch_max_hours', 6));
        $stagger = max(0, (int) config('scrape.job_stagger_seconds', 10));

        $batch = ScrapeBatch::query()->create([
            'status' => ScrapeBatch::STATUS_RUNNING,
            'trigger' => $this->trigger,
            'total_items' => $universities->count(),
            'succeeded_items' => 0,
            'failed_items' => 0,
            'started_at' => now(),
            'deadline_at' => now()->addHours($maxHours),
        ]);

        $jobs = [];
        $force = $this->force;

        foreach ($universities->values() as $index => $university) {
            $item = ScrapeBatchItem::query()->create([
                'scrape_batch_id' => $batch->id,
                'university_id' => $university->id,
                'status' => ScrapeBatchItem::STATUS_PENDING,
            ]);

            $job = new ScrapeUniversityJob(
                $batch->id,
                $item->id,
                $university->id,
                $university->slug,
                $force,
            );

            if ($stagger > 0 && $index > 0) {
                $job->delay(now()->addSeconds($index * $stagger));
            }

            $jobs[] = $job;
        }

        $batchId = $batch->id;

        Bus::batch($jobs)
            ->name('scrape-batch-'.$batchId)
            ->allowFailures()
            ->finally(function (Batch $busBatch) use ($batchId): void {
                $scrapeBatch = ScrapeBatch::query()->with('items')->find($batchId);

                if ($scrapeBatch === null) {
                    return;
                }

                // Any still-deferred items past (or at) deadline count as failed.
                foreach ($scrapeBatch->items->where('status', ScrapeBatchItem::STATUS_DEFERRED) as $item) {
                    $item->forceFill([
                        'status' => ScrapeBatchItem::STATUS_FAILED,
                        'error' => $item->error ?: 'Scrape batch deadline exceeded while deferred',
                        'finished_at' => now(),
                        'deferred_until' => null,
                    ])->save();
                }

                $scrapeBatch->load('items');

                $succeeded = $scrapeBatch->items
                    ->where('status', ScrapeBatchItem::STATUS_SUCCEEDED)
                    ->count();
                $failed = $scrapeBatch->items
                    ->where('status', ScrapeBatchItem::STATUS_FAILED)
                    ->count();

                $scrapeBatch->forceFill([
                    'succeeded_items' => $succeeded,
                    'failed_items' => $failed,
                    'status' => $failed > 0 && $succeeded === 0
                        ? ScrapeBatch::STATUS_FAILED
                        : ScrapeBatch::STATUS_COMPLETED,
                    'finished_at' => now(),
                ])->save();

                app(BuildScrapeSnapshot::class)->store($scrapeBatch);
            })
            ->catch(function (Batch $busBatch, Throwable $exception) use ($batchId): void {
                report($exception);

                $scrapeBatch = ScrapeBatch::query()->find($batchId);
                if ($scrapeBatch === null) {
                    return;
                }

                $scrapeBatch->forceFill([
                    'status' => ScrapeBatch::STATUS_FAILED,
                    'finished_at' => now(),
                ])->save();
            })
            ->dispatch();
    }
}
