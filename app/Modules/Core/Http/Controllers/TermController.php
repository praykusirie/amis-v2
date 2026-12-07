<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\StoreTermAction;
use App\Modules\Core\Actions\UpdateTermAction;
use App\Modules\Core\Http\Requests\StoreTermRequest;
use App\Modules\Core\Http\Requests\UpdateTermRequest;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Term;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;

class TermController extends Controller
{
    use AuthorizesRequests;

    public function store(StoreTermRequest $request, AcademicYear $academicYear, StoreTermAction $action): RedirectResponse
    {
        try {
            $term = $action->execute(
                array_merge($request->validated(), ['academic_year_id' => $academicYear->id]),
                $request->user()
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['term' => $e->getMessage()]);
        }

        return to_route('academic-years.show', $term->academic_year_id);
    }

    public function update(UpdateTermRequest $request, AcademicYear $academicYear, Term $term, UpdateTermAction $action): RedirectResponse
    {
        try {
            $action->execute($term, $request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['term' => $e->getMessage()]);
        }

        return to_route('academic-years.show', $academicYear);
    }
}
