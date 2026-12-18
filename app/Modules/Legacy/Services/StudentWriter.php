<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use Illuminate\Support\Facades\DB;

/** Writes students and their current-year enrolment in batches. Query count is per chunk, not per row. */
class StudentWriter
{
    public static function currentYear(): AcademicYear
    {
        return AcademicYear::where('is_current', true)->first() ?? throw new LegacyRefused('NO_CURRENT_YEAR');
    }

    /** @param  list<array<string, mixed>>  $items  legacy_id, checksum, admission, first, last, dob, gender, house, class_id */
    public function writeAll(ImportContext $c, IdMap $map, string $source, array $items, AcademicYear $year): void
    {
        foreach (array_chunk($items, max(1, $c->chunk)) as $chunk) {
            DB::transaction(function () use ($c, $map, $source, $chunk, $year): void {
                $now = now();
                DB::table('students')->insert(array_map(fn ($i) => [
                    'admission_number' => $i['admission'], 'first_name' => $i['first'], 'last_name' => $i['last'],
                    'date_of_birth' => $i['dob'], 'gender' => $i['gender'], 'nationality' => $i['nationality'] ?? '', 'house' => $i['house'],
                    'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
                $ids = DB::table('students')->whereIn('admission_number', array_column($chunk, 'admission'))->pluck('id', 'admission_number')
                    ->mapWithKeys(fn ($id, $adm) => [mb_strtolower($adm) => $id]);
                $enrol = [];
                $put = [];
                foreach ($chunk as $i) {
                    $id = $ids[mb_strtolower($i['admission'])] ?? throw new LegacyRefused('STUDENT_ID_RESOLVE');
                    $enrol[] = ['student_id' => $id, 'academic_year_id' => $year->id, 'class_id' => $i['class_id'], 'status' => 'active',
                        'starts_on' => $year->start_date->toDateString(), 'created_at' => $now, 'updated_at' => $now];
                    $put[] = ['legacy_id' => $i['legacy_id'], 'new_id' => $id, 'checksum' => $i['checksum']];
                }
                DB::table('student_enrollments')->insert($enrol);
                $map->put('student', $put);
                AuditService::log($c->actor, 'legacy.students_imported', 'student', "chunk:{$source}", null, [
                    'source' => $source, 'count' => count($chunk), 'legacy_ids' => array_column($chunk, 'legacy_id'),
                ]);
            });
        }
    }
}
