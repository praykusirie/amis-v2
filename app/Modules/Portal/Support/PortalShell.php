<?php

namespace App\Modules\Portal\Support;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Actions\ListCurrentTermLabelsAction;
use App\Modules\Core\Support\SchoolProfile;
use App\Modules\Identity\Support\OwnChildren;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** What the portal frame may share with the browser. A parent-only account gets its own children's data only, never staff menu data. */
final class PortalShell
{
    /**
     * The current term text for the levels of the selected child (or, on a page with no child, of the guardian's own children).
     *
     * @return list<array{level: string, label: string}>
     */
    public static function terms(Request $request, User $user): array
    {
        $own = OwnChildren::forUser($user);
        $id = $request->route('id');
        $ids = is_string($id) && $own->find($id) !== null ? [(int) $id] : $own->ids();
        if ($ids === []) {
            return [];
        }

        $levels = DB::table('student_enrollments as e')
            ->join('classes as c', 'c.id', '=', 'e.class_id')->join('year_groups as y', 'y.id', '=', 'c.year_group_id')->join('sections as s', 's.id', '=', 'y.section_id')
            ->whereIn('e.student_id', $ids)->where('e.status', 'active')->distinct()->pluck('s.code')
            ->map(fn (string $code) => EntryKinds::level($code))->unique()->all();

        return array_values(array_filter(app(ListCurrentTermLabelsAction::class)->execute(), fn (array $t) => in_array($t['level'], $levels, true)));
    }

    /** The school name for the portal header (the name only). */
    public static function schoolName(): string
    {
        return SchoolProfile::all()['name'] ?: config('app.name');
    }
}
