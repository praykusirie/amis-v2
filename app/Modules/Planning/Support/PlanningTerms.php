<?php

namespace App\Modules\Planning\Support;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Term;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The terms of the current academic year, and which one a request means. A `term` value that is not one of them is a 404, never a guess. */
final class PlanningTerms
{
    /** @return array{year: AcademicYear, terms: Collection<int, Term>} */
    public static function current(): array
    {
        $year = AcademicYear::where('is_current', true)->first() ?? abort(404);

        return ['year' => $year, 'terms' => Term::where('academic_year_id', $year->id)->orderBy('sort_order')->get()];
    }

    /** @param  Collection<int, Term>  $terms */
    public static function pick(Request $request, Collection $terms): Term
    {
        $asked = $request->query('term');
        if ($asked !== null) {
            abort_unless(is_string($asked) && ctype_digit($asked), 404);

            return $terms->firstWhere('id', (int) $asked) ?? abort(404);
        }
        $today = now('Africa/Dar_es_Salaam')->toDateString();

        return $terms->first(fn (Term $t) => $t->start_date->toDateString() <= $today && $t->end_date->toDateString() >= $today)
            ?? $terms->last(fn (Term $t) => $t->start_date->toDateString() <= $today)
            ?? $terms->first() ?? abort(404);
    }
}
