<?php

namespace Tests\Feature\Legacy;

use App\Modules\Legacy\Support\SafeError;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/** A failed legacy command prints the SQLSTATE, driver number and names, never SQL, bindings or values. */
class SafeErrorTest extends TeachingTestCase
{
    private const SECRET = 'secret-value-48151623';

    private function lineOf(callable $run): string
    {
        try {
            $run();
        } catch (QueryException $e) {
            return SafeError::describe($e);
        }
        self::fail('expected a database error');
    }

    private function assertClean(string $line): void
    {
        foreach ([self::SECRET, '987654321', 'insert', 'select', 'values', 'SQL:', 'Connection:'] as $bad) {
            $this->assertStringNotContainsString($bad, $line);
        }
        $this->assertMatchesRegularExpression('/^ERROR \w*Exception SQLSTATE=/', $line);
    }

    public function test_a_foreign_key_failure_prints_state_number_and_names_only(): void
    {
        $line = $this->lineOf(fn () => DB::table('class_staff')->insert(['class_id' => 987654321, 'user_id' => $this->actor->id, 'role' => 'homeroom']));

        $this->assertClean($line);
        $this->assertStringContainsString('SQLSTATE=23000 DRIVER=1452', $line);
        $this->assertStringContainsString('class_staff', $line);
        $this->assertMatchesRegularExpression('/names=.*class_id/', $line);
    }

    public function test_a_missing_table_and_a_missing_column_print_their_names(): void
    {
        $table = $this->lineOf(fn () => DB::table('no_such_table_xyz')->where('a', self::SECRET)->get());
        $column = $this->lineOf(fn () => DB::table('users')->where('no_such_column_xyz', self::SECRET)->get());

        $this->assertClean($table);
        $this->assertClean($column);
        $this->assertStringContainsString('SQLSTATE=42S02 DRIVER=1146', $table);
        $this->assertStringContainsString('no_such_table_xyz', $table);
        $this->assertStringContainsString('SQLSTATE=42S22 DRIVER=1054', $column);
        $this->assertStringContainsString('no_such_column_xyz', $column);
    }

    public function test_a_duplicate_value_is_never_printed(): void
    {
        DB::table('users')->insert(['name' => 'a', 'email' => self::SECRET.'@x.test', 'password' => 'x']);
        $line = $this->lineOf(fn () => DB::table('users')->insert(['name' => 'a', 'email' => self::SECRET.'@x.test', 'password' => 'x']));

        $this->assertClean($line);
        $this->assertStringContainsString('DRIVER=1062', $line);
    }

    public function test_a_step_that_fails_prints_only_the_safe_line(): void
    {
        $this->assignments([[3, 1, 1, null]]);
        $this->teachingFoundation();
        LegacyFixture::schemaChanged();
        DB::connection('legacy')->getSchemaBuilder()->drop('teacher_assignments');

        [$code, $out] = $this->v1('assignments');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('ERROR QueryException SQLSTATE=42S02 DRIVER=1146 names=', $out);
        $this->assertStringContainsString('teacher_assignments', $out);
        $this->assertClean(collect(explode("\n", $out))->first(fn ($l) => str_starts_with($l, 'ERROR')));
    }

    public function test_a_plain_exception_still_prints_only_its_class(): void
    {
        $this->assertSame('ERROR RuntimeException', SafeError::describe(new \RuntimeException(self::SECRET)));
    }

    public function test_a_map_that_points_at_a_deleted_row_stops_before_any_write_with_a_counted_reason(): void
    {
        $this->assignments([[3, 1, 1, null], [3, 3, 1, null]]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);
        $this->v1('assignments');
        $sign = ['--sign-off' => $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes', 'ALIAS' => 'no'])];
        DB::table('subjects')->orderBy('id')->limit(1)->delete();

        [$code, $out] = $this->v1('assignments', true, $sign);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED MAP_POINTS_AT_MISSING_ROW subjects 1', $out);
        $this->assertSame(0, DB::table('teacher_assignments')->count());
    }

    public function test_a_dry_run_of_every_teaching_step_writes_nothing_even_with_a_stale_map(): void
    {
        $this->assignments([[3, 1, 1, null]]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);
        DB::table('subjects')->delete();
        $before = $this->full();
        $audits = DB::table('audit_events')->count();

        foreach (['subjects', 'assignments', 'homeroom', 'optional', 'sections', 'termlinks'] as $step) {
            $this->v1($step);
        }

        $this->assertSame($before, $this->full());
        $this->assertSame($audits, DB::table('audit_events')->count());
    }
}
