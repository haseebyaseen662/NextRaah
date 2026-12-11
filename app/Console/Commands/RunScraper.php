<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class RunScraper extends Command
{
    protected $signature = 'scraper:run
        {--dry-run : Print content hashes without calling Groq or the ingest API}
        {--force : Re-extract even when the page content is unchanged}
        {--slug= : Limit the run to a single university slug (e.g. nust)}';

    protected $description = 'Run the Python admission scraper against official university websites';

    public function handle(): int
    {
        $binary = $this->pythonBinary();

        if ($binary === null) {
            $this->error('No Python interpreter found (tried: python, py -3, python3).');

            return self::FAILURE;
        }

        $command = [...$binary, '-u', 'run.py'];  # -u: stream output so scheduler logs are live

        if ($this->option('dry-run')) {
            $command[] = '--dry-run';
        }

        if ($this->option('force')) {
            $command[] = '--force';
        }

        if ($this->option('slug') !== null && $this->option('slug') !== '') {
            $command[] = '--university-slug';
            $command[] = (string) $this->option('slug');
        }

        $this->line('Running: '.implode(' ', $command).' in scraper/');

        // Progress lines are written to scraper/scraper.log by the scraper itself:
        // output streamed through pipes is unreliable once Chromium launches.
        $logPath = base_path('scraper'.DIRECTORY_SEPARATOR.'scraper.log');
        $logStart = is_file($logPath) ? (int) filesize($logPath) : 0;

        $process = new Process($command, base_path('scraper'));
        $process->setTimeout(null);
        $process->run();

        $tail = $this->logTail($logPath, $logStart);

        foreach ($tail as $line) {
            $this->line($line);
        }

        if (! $process->isSuccessful()) {
            $this->error('Scraper failed with exit code '.$process->getExitCode().'.');

            // The scraper logs every progress line to stderr as well as to
            // scraper.log (where each line gains a timestamp), so only surface
            // output the tail above missed — e.g. a Python traceback.
            $seen = [];

            foreach ($tail as $line) {
                $seen[preg_replace('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} /', '', $line)] = true;
            }

            $extra = array_filter(
                array_map('trim', array_merge(
                    explode("\n", $process->getErrorOutput()),
                    explode("\n", $process->getOutput()),
                )),
                fn (string $line) => $line !== '' && ! isset($seen[$line]),
            );

            foreach ($extra as $line) {
                $this->error($line);
            }

            return self::FAILURE;
        }

        $this->info('Scraper finished successfully.');

        return self::SUCCESS;
    }

    /**
     * Lines appended to the scraper log since the given byte offset.
     *
     * @return list<string>
     */
    private function logTail(string $path, int $from): array
    {
        if (! is_file($path)) {
            return [];
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        fseek($handle, $from);
        $chunk = stream_get_contents($handle);
        fclose($handle);

        return array_values(array_filter(array_map('trim', explode("\n", (string) $chunk))));
    }

    /**
     * Locate a usable Python interpreter on PATH.
     *
     * @return list<string>|null
     */
    private function pythonBinary(): ?array
    {
        foreach ([['python'], ['py', '-3'], ['python3']] as $candidate) {
            $probe = new Process($candidate, base_path('scraper'));
            $probe->setTimeout(10);
            $probe->run();

            if ($probe->isSuccessful()) {
                return $candidate;
            }
        }

        return null;
    }
}
