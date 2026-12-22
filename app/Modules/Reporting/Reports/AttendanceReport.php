<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Attendance\Support\SchoolCalendar;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

/**
 * What the daily attendance reports share. Their scope is the register's, not the marks scope: class staff, heads, deputies, admins and
 * reception (who view every class) through AttendanceAccess. A subject teacher with no class of their own sees nothing here.
 */
abstract class AttendanceReport extends BaseReport
{
    public function group(): ReportGroup
    {
        return ReportGroup::Attendance;
    }

    public function ability(): string
    {
        return 'attendance.daily.view';
    }

    /** Files only: a register is not a printed document. */
    public function formats(): array
    {
        return ['csv', 'xlsx'];
    }

    public function authorize(ReportContext $c, array $filters): void
    {
        if (isset($filters['class_id']) && ! $this->access($c)->canView($this->classOf((int) $filters['class_id']))) {
            throw new AuthorizationException('That class is outside your access.');
        }
    }

    protected function access(ReportContext $c): AttendanceAccess
    {
        return $c->memo('attendance-access', fn () => new AttendanceAccess($c->user));
    }

    protected function classOf(int $id): SchoolClass
    {
        return SchoolClass::with('yearGroup.section')->findOrFail($id);
    }

    /** @return list<array{value: string, label: string}> only the classes this person may open */
    protected function classOptions(ReportContext $c): array
    {
        return $this->access($c)->classes()->map(fn (SchoolClass $k) => ['value' => (string) $k->id, 'label' => $k->display_name])->all();
    }

    protected function dateFilter(string $key, string $label, ?string $default, bool $required = true): Filter
    {
        return new Filter($key, $label, 'date', [], $default, $required);
    }

    /** @return list<Filter> the two ends of a range, in school time: the last seven days unless changed */
    protected function rangeFilters(): array
    {
        $today = SchoolCalendar::today();

        return [
            $this->dateFilter('from', 'From', Carbon::parse($today)->subDays(6)->toDateString()),
            $this->dateFilter('to', 'To', $today),
        ];
    }
}
