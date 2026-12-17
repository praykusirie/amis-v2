<?php

namespace App\Console\Commands;

use App\Modules\Assessment\Services\CreateMissingSchemeDefaults;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\CurrentLevelTerm;
use Illuminate\Console\Command;

class CreateTermLinksCommand extends Command
{
    protected $signature = 'assessment:create-term-links';

    protected $description = 'Create any missing scheme defaults, then links for the current terms (safe to re-run)';

    public function handle(CreateMissingSchemeDefaults $defaults, ResolveTermScheme $service): int
    {
        $made = $defaults->execute((string) $this->getName());
        $this->info("{$made['created']} default(s) created.");
        foreach ($made['skipped'] as $scheme) {
            $this->warn("No '{$scheme}' scheme: its defaults were skipped.");
        }

        foreach (CurrentLevelTerm::with('levelTerm')->get() as $pointer) {
            $result = $service->createForTerm($pointer->levelTerm, (string) $this->getName());
            $this->info("{$pointer->level}: {$result['created']} link(s) created.");
            foreach (['missing' => 'No default scheme', 'marked' => 'Has marks but no link'] as $key => $why) {
                if ($result[$key] !== []) {
                    $this->warn("{$why}: ".implode(', ', $result[$key]));
                }
            }
        }

        return self::SUCCESS;
    }
}
