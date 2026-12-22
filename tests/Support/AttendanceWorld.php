<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/** A fake school on Wednesday 2027-02-10, 09:00 Dar es Salaam, inside a Term that runs 2027-01-04 to 2027-04-02. Nothing here is real data. */
trait AttendanceWorld
{
    use MarksWorld;

    public const TODAY = '2027-02-10';

    protected Term $termRow;

    protected SchoolClass $y3;

    protected SchoolClass $y4;

    protected SchoolClass $y8;

    protected SchoolClass $y10;

    protected function attendanceSetUp(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 09:00:00', 'Africa/Dar_es_Salaam'));
        $this->worldSetUp();
        $this->termRow = Term::where('academic_year_id', $this->year->id)->firstOrFail();
        $this->termRow->update(['start_date' => '2027-01-04', 'end_date' => '2027-04-02']);
        [$this->y3, $this->y4, $this->y8, $this->y10] = [$this->classOf('Year 3'), $this->classOf('Year 4'), $this->classOf('Year 8'), $this->classOf('Year 10')];
    }

    /** @return array<string, mixed> one posted row */
    protected function rowFor(Student $student, string $status = 'present', ?string $note = null, int $version = 0): array
    {
        return ['student_id' => $student->id, 'status' => $status, 'note' => $note, 'version' => $version];
    }

    /** @param  list<array<string, mixed>>  $rows */
    protected function saveRegister(User $actor, SchoolClass $class, array $rows, string $date = self::TODAY, ?string $reason = null): TestResponse
    {
        return $this->actingAs($actor)->postJson('/attendance/register', ['class_id' => $class->id, 'date' => $date, 'rows' => $rows] + ($reason === null ? [] : ['reason' => $reason]));
    }

    protected function clearRegister(User $actor, SchoolClass $class, string $date = self::TODAY, ?Student $student = null): TestResponse
    {
        return $this->actingAs($actor)->postJson('/attendance/register/clear', ['class_id' => $class->id, 'date' => $date] + ($student ? ['student_id' => $student->id] : []));
    }

    protected function homeroomOf(SchoolClass $class, string $role = 'homeroom_teacher', string $section = 'primary'): User
    {
        $user = $this->makeUser($role, $section);
        $this->makeHomeroom($user, $class, $role === 'assistant_teacher' ? 'assistant' : 'homeroom');

        return $user;
    }
}
