<?php

namespace App\Console\Commands;

use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\CurrentLevelTerm;
use Illuminate\Console\Command;

class CreateTermLinksCommand extends Command
{
    protected $signature = 'assessment:create-term-links';

    protected $description = 'Create any missing scheme links for the current terms (safe to re-run)';

    public function handle(ResolveTermScheme $service): int
    {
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
