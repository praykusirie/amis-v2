<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyReader;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\Reporter;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\SafeError;
use App\Modules\Legacy\Support\TargetGuard;
use App\Modules\Legacy\Support\XlsxTabs;
use Illuminate\Console\Command;
use Throwable;

/**
 * Shared flow of legacy:import-v1 and legacy:import-primary: print the target, guard, find the actor,
 * run the chosen steps in order. Dry run unless --apply. Output is counts, reason codes and legacy ids only.
 */
abstract class LegacyImportCommand extends Command
{
    /** @return array<string, class-string> step name => step class, in dependency order */
    abstract protected function steps(): array;

    abstract protected function source(): string;

    protected function sheet(): ?XlsxTabs
    {
        return null;
    }

    public function handle(): int
    {
        $db = TargetGuard::connectedDatabase();
        $apply = (bool) $this->option('apply');
        $this->line("TARGET {$db}   MODE ".($apply ? 'APPLY' : 'dry-run').'   SOURCE '.$this->source());

        try {
            TargetGuard::check($this->option('confirm-target'), $db);
            $wanted = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('step')))));
            $unknown = array_diff($wanted, array_keys($this->steps()));
            if ($wanted === [] || $unknown !== []) {
                throw new LegacyRefused('STEP_MISSING_OR_UNKNOWN');
            }
            $actor = $this->actor();
            // Belt and braces: nothing this command does may send mail.
            config(['mail.default' => 'array']);
            app()->instance('audit.actor_label', 'legacy import');
            $sheet = $this->sheet();
        } catch (LegacyRefused $e) {
            $this->error("REFUSED {$e->reason}");

            return self::FAILURE;
        }

        $status = self::SUCCESS;
        foreach (array_keys($this->steps()) as $name) {
            if (! in_array($name, $wanted, true)) {
                continue;
            }
            $report = new Reporter("{$this->source()}:{$name}");
            $ctx = new ImportContext($actor, $apply, new LegacyReader, $report, max(1, (int) $this->option('chunk')),
                $this->option('review-dir') ?: null, $this->option('sign-off') ?: null, $sheet, (bool) $this->option('activate'), $this->source());
            try {
                (new ($this->steps()[$name]))->run($ctx);
            } catch (LegacyRefused $e) {
                $report->line("REFUSED {$e->reason}");
                $status = self::FAILURE;
            } catch (Throwable $e) {
                // Never print or log the message: a database error can hold the value that failed.
                $report->line(SafeError::describe($e));
                $status = self::FAILURE;
            }
            foreach ($report->render() as $line) {
                $this->line($line);
            }
            $this->summary($ctx, $name, $report, $apply);
            if ($status === self::FAILURE) {
                break;
            }
        }

        return $status;
    }

    private function actor(): User
    {
        $email = strtolower(trim((string) $this->option('actor')));
        $user = $email !== '' ? User::where('email', $email)->first() : null;
        if ($user === null || ! $user->is_active || ! $user->hasRole('super_admin')) {
            throw new LegacyRefused('ACTOR_NOT_ALLOWED');
        }

        return $user;
    }

    private function summary(ImportContext $ctx, string $step, Reporter $report, bool $apply): void
    {
        if ($ctx->reviewDir === null) {
            return;
        }
        try {
            $dir = ReviewFile::dir($ctx->reviewDir);
            file_put_contents($dir.DIRECTORY_SEPARATOR."summary-{$this->source()}-{$step}-".($apply ? 'apply' : 'dry').'.txt', implode("\n", $report->render())."\n");
        } catch (LegacyRefused $e) {
            $this->error("REFUSED {$e->reason}");
        }
    }
}
