<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Scrape batch wall-clock deadline
    |--------------------------------------------------------------------------
    |
    | A running batch stops retrying deferred (Groq TPD) items after this many
    | hours from started_at. Catch-up and job retryUntil both honour it.
    |
    */
    'batch_max_hours' => (int) env('SCRAPE_BATCH_MAX_HOURS', 6),

    /*
    |--------------------------------------------------------------------------
    | Per-university stagger when dispatching a batch
    |--------------------------------------------------------------------------
    */
    'job_stagger_seconds' => (int) env('SCRAPE_JOB_STAGGER_SECONDS', 10),

];
