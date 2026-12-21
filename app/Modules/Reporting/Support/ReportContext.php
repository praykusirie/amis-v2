<?php

namespace App\Modules\Reporting\Support;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Reporting\Contracts\ReportDefinition;
use Closure;

/** Who is asking, plus per-request memory so columns() and source() build a dataset once. */
final class ReportContext
{
    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(public readonly User $user)
    {
        abort_unless($user->is_active, 403);
    }

    /** @param  list<string>  $schoolWideRoles */
    public function scope(?int $academicYearId, array $schoolWideRoles = []): ReportScope
    {
        return $this->memo('scope:'.($academicYearId ?? 'any').':'.implode(',', $schoolWideRoles), fn () => ReportScope::for($this->user, $academicYearId, $schoolWideRoles));
    }

    /** @return list<Filter> the report's filters, built once per request */
    public function filters(ReportDefinition $def): array
    {
        return $this->memo('filters:'.$def->key(), fn () => $def->filters($this));
    }

    public function currentYearId(): ?int
    {
        return $this->memo('current-year', fn () => AcademicYear::where('is_current', true)->value('id'));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public function memo(string $key, Closure $build): mixed
    {
        return $this->memo[$key] ??= $build();
    }
}
