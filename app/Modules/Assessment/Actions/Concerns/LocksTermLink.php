<?php

namespace App\Modules\Assessment\Actions\Concerns;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Core\Services\AuditService;
use Illuminate\Validation\ValidationException;

/** What the mark and rating writers share: fixing the term's scheme on the first stored cell, and refusing with a field. */
trait LocksTermLink
{
    /** The first stored cell fixes the term's scheme for the year group. A builder update skips the model's refusal to touch a locked link; this is the one allowed change. */
    protected function lockLink(LevelTermScheme $link, User $actor): void
    {
        if (LevelTermScheme::whereKey($link->id)->whereNull('locked_at')->update(['locked_at' => now()]) === 1) {
            AuditService::log($actor, 'assessment.term_link_locked', LevelTermScheme::class, $link->id, ['locked_at' => null], $link->auditRow() + ['locked_at' => now()->toIso8601String()]);
        }
    }

    protected function refuse(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
