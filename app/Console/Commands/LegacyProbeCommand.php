<?php

namespace App\Console\Commands;

use App\Modules\Legacy\Services\ClassMapper;
use App\Modules\Legacy\Services\PrimaryProbe;
use App\Modules\Legacy\Services\V1Probe;
use App\Modules\Legacy\Support\LegacyReader;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\SafeError;
use App\Modules\Legacy\Support\TargetGuard;
use App\Modules\Legacy\Support\XlsxTabs;
use Illuminate\Console\Command;
use Throwable;

/**
 * Read-only counts that the 13b mapping is built on. Writes nothing: no row, no audit event, no file.
 * Output is counts, labels from small sets, shapes and legacy ids, never a name, email, phone or mark.
 */
class LegacyProbeCommand extends Command
{
    protected $signature = 'legacy:probe
        {--source= : v1 or primary}
        {--file= : path to the primary workbook (.xlsx), for --source=primary}
        {--confirm-target= : the exact target database name}';

    protected $description = 'Read-only probe of the v1 or primary teaching data (counts only)';

    public function handle(): int
    {
        $db = TargetGuard::connectedDatabase();
        $source = (string) $this->option('source');
        $this->line("TARGET {$db}   MODE read-only   SOURCE {$source}");

        try {
            TargetGuard::check($this->option('confirm-target'), $db);
            $lines = match ($source) {
                'v1' => (new V1Probe)->run(new LegacyReader),
                'primary' => $this->primary(),
                default => throw new LegacyRefused('SOURCE_MISSING_OR_UNKNOWN'),
            };
        } catch (LegacyRefused $e) {
            $this->error("REFUSED {$e->reason}");

            return self::FAILURE;
        } catch (Throwable $e) {
            // Never print the message: a database error can hold the value that failed.
            $this->error(SafeError::describe($e));

            return self::FAILURE;
        }
        foreach ($lines as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function primary(): array
    {
        $path = (string) $this->option('file');
        if ($path === '') {
            throw new LegacyRefused('FILE_MISSING');
        }

        return (new PrimaryProbe)->run(new XlsxTabs($path), new ClassMapper);
    }
}
