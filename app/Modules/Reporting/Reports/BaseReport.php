<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Core\Models\Term;
use App\Modules\Reporting\Contracts\ReportDefinition;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\FilterOptions;
use App\Modules\Reporting\Support\ReportContext;
use Illuminate\Auth\Access\AuthorizationException;

/** The few things every report shares: export formats, the year and term filters, and the class-in-scope refusal. */
abstract class BaseReport implements ReportDefinition
{
    public function formats(): array
    {
        return ['csv', 'xlsx', 'pdf'];
    }

    protected function yearFilter(ReportContext $c): Filter
    {
        $current = $c->currentYearId();

        return new Filter('year', 'Academic year', 'select', FilterOptions::years(), $current === null ? null : (string) $current);
    }

    protected function termFilter(ReportContext $c, bool $required = true): Filter
    {
        $year = $c->currentYearId();

        return new Filter('term_id', 'Term', 'select', FilterOptions::terms(), FilterOptions::defaultTermId($year), $required);
    }

    protected function searchFilter(string $label = 'Search'): Filter
    {
        return new Filter('search', $label, 'text');
    }

    /** @param  array<string, string>  $filters */
    protected function refuseClassOutsideScope(ReportContext $c, array $filters, ?int $yearId): void
    {
        if (isset($filters['class_id']) && ! $c->scope($yearId)->allowsClass((int) $filters['class_id'])) {
            throw new AuthorizationException('That class is outside your access.');
        }
    }

    /**
     * The academic year of the chosen term, falling back to the year filter.
     *
     * @param  array<string, string>  $filters
     */
    protected function yearOf(array $filters): ?int
    {
        if (isset($filters['term_id'])) {
            return Term::whereKey((int) $filters['term_id'])->value('academic_year_id');
        }

        return isset($filters['year']) ? (int) $filters['year'] : null;
    }
}
