<?php

namespace App\Http\Controllers;

use App\Models\ScrapeBatch;
use App\Services\BuildDashboardPayload;
use App\Services\BuildScrapeSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardRefreshController extends Controller
{
    public function __invoke(
        Request $request,
        BuildDashboardPayload $payload,
        BuildScrapeSnapshot $snapshots,
    ): JsonResponse {
        $cached = $snapshots->get();
        $fromCache = $cached !== null;
        $snapshot = $cached ?? $snapshots->store();

        $snapshotById = collect($snapshot['universities'] ?? [])->keyBy('id');
        $data = $payload->forUser($request->user(), $snapshotById);

        $nextScheduledAt = $snapshot['next_scheduled_at']
            ?? $snapshots->nextScheduledAt()->toIso8601String();

        $scrapeRunning = ScrapeBatch::query()
            ->where('status', ScrapeBatch::STATUS_RUNNING)
            ->exists();

        return response()->json([
            'source' => $fromCache ? 'cache' : 'database',
            'generated_at' => $snapshot['generated_at'] ?? now()->toIso8601String(),
            'next_scheduled_at' => $nextScheduledAt,
            'summary' => $data['summary'],
            'universities' => $data['universities'],
            'upcoming' => $data['upcoming'],
            'today' => $data['today'],
            'scrape_running' => $scrapeRunning,
            'message' => 'Results updated.',
        ]);
    }
}
