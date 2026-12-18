<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use WebtopUs\Admin\Diagnostics\CheckResult;
use WebtopUs\Admin\Diagnostics\Doctor;
use WebtopUs\Admin\Diagnostics\Finding;
use WebtopUs\Admin\Diagnostics\Severity;

/**
 * Check the admin's set-up in this application and explain what is wrong.
 */
class DoctorCommand extends Command
{
    /** @var string */
    protected $signature = 'admin:doctor
                            {--json : Print the results as JSON}
                            {--strict : Fail on warnings too}';

    /** @var string */
    protected $description = "Check the admin's set-up and explain any problems";

    public function handle(Doctor $doctor): int
    {
        $results = $doctor->run();
        $findings = array_merge(...array_map(fn (CheckResult $result): array => $result->findings, $results));
        $errors = count(array_filter($findings, fn (Finding $finding): bool => $finding->severity === Severity::Error));
        $warnings = count($findings) - $errors;
        $failed = $errors > 0 || ($this->option('strict') && $warnings > 0);

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'passed' => ! $failed,
                'errors' => $errors,
                'warnings' => $warnings,
                'checks' => array_map(fn (CheckResult $result): array => $result->toArray(), $results),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $this->showResults($results);

        if ($findings === []) {
            $this->components->info('No problems found.');
        } elseif ($errors > 0) {
            $this->components->error("{$errors} error(s) and {$warnings} warning(s). Errors break part of the admin, so fix them first.");
        } else {
            $this->components->warn("{$warnings} warning(s). The admin works, but check each one.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  list<CheckResult>  $results
     */
    private function showResults(array $results): void
    {
        $section = null;

        foreach ($results as $result) {
            if ($result->section !== $section) {
                $section = $result->section;
                $this->newLine();
                $this->line("  <fg=green;options=bold>{$section}</>");
            }

            $status = match (true) {
                $result->passed() => '<fg=green>OK</>',
                $result->hasErrors() => '<fg=red;options=bold>ERROR</>',
                default => '<fg=yellow;options=bold>WARNING</>',
            };

            $this->components->twoColumnDetail($result->label, $status);

            foreach ($result->findings as $finding) {
                $colour = $finding->severity === Severity::Error ? 'red' : 'yellow';
                $this->line("    <fg={$colour}>•</> {$finding->message}");

                if ($finding->hint !== null) {
                    $this->line("      <fg=gray>{$finding->hint}</>");
                }
            }
        }

        $this->newLine();
    }
}
