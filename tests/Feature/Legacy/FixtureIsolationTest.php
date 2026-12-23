<?php

namespace Tests\Feature\Legacy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyFixture;

/**
 * The fake v1 schema is built once per process and emptied for every test. These tests prove the next test starts clean:
 * the first writes a marker row into EVERY lg_ table, the second (which depends on it, so it runs after it) finds none.
 */
class FixtureIsolationTest extends LegacyImportTestCase
{
    private const MARK_INT = 987654;

    private const MARK_TEXT = 'ISO-M';

    public function test_a_test_may_dirty_every_table(): void
    {
        foreach (LegacyFixture::TABLES as $table) {
            $row = [];
            foreach (Schema::connection('legacy')->getColumns($table) as $col) {
                $type = strtolower((string) $col['type_name']);
                $row[$col['name']] = match (true) {
                    str_contains($type, 'int') => self::MARK_INT,
                    str_contains($type, 'decimal') => 1,
                    $type === 'date' => '2001-01-01',
                    $type === 'datetime' => '2001-01-01 00:00:00',
                    default => self::MARK_TEXT,
                };
            }
            LegacyFixture::insert($table, $row);
            $this->assertGreaterThan(0, DB::connection('legacy')->table($table)->count(), $table);
        }
    }

    /** @depends test_a_test_may_dirty_every_table */
    public function test_the_next_test_sees_clean_tables(): void
    {
        foreach (LegacyFixture::TABLES as $table) {
            foreach (DB::connection('legacy')->table($table)->get() as $row) {
                foreach ((array) $row as $value) {
                    $this->assertNotSame(self::MARK_INT, $value === null ? null : (is_numeric($value) ? (int) $value : $value), "{$table} kept a marker");
                    $this->assertNotSame(self::MARK_TEXT, $value, "{$table} kept a marker");
                }
            }
        }
        // Only the base fixture is there: 9 named students plus 30 fillers, and the tables no base row touches are empty.
        $this->assertSame(39, DB::connection('legacy')->table('students')->count());
        foreach (['assessment_scores', 'report_attendance', 'report_comments', 'examination_submissions', 'teacher_assignments', 'subjects'] as $table) {
            $this->assertSame(0, DB::connection('legacy')->table($table)->count(), $table);
        }
    }

    public function test_a_test_that_drops_a_table_gets_the_full_schema_back_next_time(): void
    {
        LegacyFixture::schemaChanged();
        Schema::connection('legacy')->drop('classes');
        DB::connection('legacy')->statement('DROP TABLE lg_subjects');
        DB::connection('legacy')->statement('CREATE TABLE lg_subjects (id int)');
        $this->assertFalse(Schema::connection('legacy')->hasColumn('subjects', 'subject_code'));
    }

    /** @depends test_a_test_that_drops_a_table_gets_the_full_schema_back_next_time */
    public function test_the_schema_is_rebuilt_after_a_change(): void
    {
        $this->assertTrue(Schema::connection('legacy')->hasTable('classes'));
        $this->assertTrue(Schema::connection('legacy')->hasColumn('subjects', 'subject_code'));
        $this->assertSame(4, DB::connection('legacy')->table('classes')->count());
    }
}
