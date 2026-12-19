<?php

namespace App\Modules\Reporting\Contracts;

use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportGroup;
use App\Modules\Reporting\Support\ReportSpec;
use App\Modules\Reporting\Support\Sort;
use Illuminate\Auth\Access\AuthorizationException;

/** A report is one of these plus a line in the registry. Everything else (paging, chips, columns, exports, audit) is the engine. */
interface ReportDefinition
{
    /** The URL slug, e.g. 'term-results'. */
    public function key(): string;

    public function group(): ReportGroup;

    public function title(): string;

    /** One plain sentence for the group page. */
    public function description(): string;

    /** The existing ability that guards this data (results.save, students.view, ...). */
    public function ability(): string;

    /** @return list<Filter> options are already limited to what the user may pick */
    public function filters(ReportContext $c): array;

    /**
     * @param  array<string, string>  $filters  the validated filters (results columns depend on the class)
     * @return list<Column>
     */
    public function columns(ReportContext $c, array $filters): array;

    public function defaultSort(): Sort;

    /** @return list<'csv'|'xlsx'|'pdf'> */
    public function formats(): array;

    /**
     * Scope check on the CHOSEN filters. A class outside the user's scope is a refusal, not an empty page.
     *
     * @param  array<string, string>  $filters
     *
     * @throws AuthorizationException
     */
    public function authorize(ReportContext $c, array $filters): void;

    public function source(ReportContext $c, ReportSpec $spec): ReportSource;
}
