<?php

namespace App\Console\Commands;

use App\Jobs\ScrapeUniversityJob;
use App\Models\ScrapeBatch;
use App\Models\ScrapeBatchItem;
use App\Services\BuildScrapeSnapshot;
use Illuminate\Console\Command;

class CatchUpDeferredScrapes extends Command
{
    protected $signature = 'scraper:catch-up';

    protected $description = 'Re-queue deferred scrape items for the current running batch before its deadline';

    public function handle(BuildScrapeSnapshot $snapshot): int
    {
        $batches = ScrapeBatch::query()
            ->where('status', ScrapeBatch::STATUS_RUNNING)
            ->orderByDesc('id')
            ->get();

        if ($batches->isEmpty()) {
            $this->info('No running scrape batches.');

            return self::SUCCESS;
        }

        $dispatched = 0;
        $expired = 0;

        foreach ($batches as $batch) {
            if ($batch->isPastDeadline()) {
                $this->expireBatch($batch, $snapshot);
                $expired++;

                continue;
            }

            $items = ScrapeBatchItem::query()
                ->where('scrape_batch_id', $batch->id)
                ->where('status', ScrapeBatchItem::STATUS_DEFERRED)
                ->where(function ($query): void {
                    $query->whereNull('deferred_until')
                        ->orWhere('deferred_until', '<=', now());
                })
                ->with('university:id,slug')
                ->get();

            foreach ($items as $item) {
                if ($item->university === null) {
                    continue;
                }

                $item->forceFill([
                    'status' => ScrapeBatchItem::STATUS_PENDING,
                    'error' => null,
                ])->save();

                ScrapeUniversityJob::dispatch(
                    $batch->id,
                    $item->id,
                    $item->university_id,
                    $item->university->slug,
                );

                $dispatched++;
            }
        }

        $this->info("Catch-up: dispatched {$dispatched} deferred item(s); expired {$expired} batch(es).");

        return self::SUCCESS;
    }

    private function expireBatch(ScrapeBatch $batch, BuildScrapeSnapshot $snapshot): void
    {
        $batch->load('items');

        foreach ($batch->items as $item) {
            if (in_array($item->status, [
                ScrapeBatchItem::STATUS_SUCCEEDED,
                ScrapeBatchItem::STATUS_FAILED,
            ], true)) {
                continue;
            }

            $item->forceFill([
                'status' => ScrapeBatchItem::STATUS_FAILED,
                'error' => $item->error ?: 'Scrape batch deadline exceeded',
                'finished_at' => now(),
                'deferred_until' => null,
            ])->save();
        }

        $batch->load('items');

        $succeeded = $batch->items->where('status', ScrapeBatchItem::STATUS_SUCCEEDED)->count();
        $failed = $batch->items->where('status', ScrapeBatchItem::STATUS_FAILED)->count();

        $batch->forceFill([
            'succeeded_items' => $succeeded,
            'failed_items' => $failed,
            'status' => $failed > 0 && $succeeded === 0
                ? ScrapeBatch::STATUS_FAILED
                : ScrapeBatch::STATUS_COMPLETED,
            'finished_at' => now(),
        ])->save();

        $snapshot->store($batch);
    }
}
