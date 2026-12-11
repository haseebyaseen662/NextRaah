<?php

use App\Jobs\DispatchScrapeBatchJob;
use App\Jobs\SendDreamUniversityRemindersJob;
use Illuminate\Support\Facades\Schedule;

/*
| Production ops (no Horizon at launch):
|   1) Scheduler — php artisan schedule:work  (or cron: * * * * * php artisan schedule:run)
|   2) Queue     — php artisan queue:work --tries=3 --timeout=900
| Scrapes run at 07:00 and 19:00 in APP_TIMEZONE (default Asia/Karachi).
*/

Schedule::job(new SendDreamUniversityRemindersJob)->dailyAt('08:00');

Schedule::job(new DispatchScrapeBatchJob)
    ->dailyAt('07:00')
    ->withoutOverlapping();

Schedule::job(new DispatchScrapeBatchJob)
    ->dailyAt('19:00')
    ->withoutOverlapping();

// Finite catch-up for Groq TPD deferrals while a batch is still within deadline.
Schedule::command('scraper:catch-up')
    ->everyFiveMinutes()
    ->withoutOverlapping();
