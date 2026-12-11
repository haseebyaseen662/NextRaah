<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class PythonScraperRunner
{
    /**
     * @param  list<string>  $extraArgs
     * @return array{exit_code: int, output: string, error_output: string, successful: bool}
     */
    public function run(array $extraArgs = [], ?int $timeout = null): array
    {
        $binary = $this->pythonBinary();

        if ($binary === null) {
            return [
                'exit_code' => 127,
                'output' => '',
                'error_output' => 'No Python interpreter found (tried: python, py -3, python3).',
                'successful' => false,
            ];
        }

        $command = [...$binary, '-u', 'run.py', ...$extraArgs];
        $process = new Process($command, base_path('scraper'));
        $process->setTimeout($timeout);
        $process->run();

        return [
            'exit_code' => $process->getExitCode() ?? 1,
            'output' => $process->getOutput(),
            'error_output' => $process->getErrorOutput(),
            'successful' => $process->isSuccessful(),
        ];
    }

    /**
     * @return list<string>|null
     */
    public function pythonBinary(): ?array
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
