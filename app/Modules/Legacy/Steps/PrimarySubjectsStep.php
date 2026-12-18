<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Services\TeachingSetup;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ProbeFormat;
use App\Modules\Legacy\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * [13b B1, PRIMARY:src/01_Core.js COL.SUBJECTS] The primary Subjects tab. The seven report subjects and Music, Art and PE are seeded
 * (AssessmentSchemeSeeder) and are only matched by name here ("ICT" means Computing); nothing is created.
 * Competency rows (Skill-3, Skill-4) are not subjects [USER 2026-12-19]. Any other (Track, SubjectType) pair is held.
 */
class PrimarySubjectsStep
{
    private const ALIAS = ['ict' => 'computing'];

    private const CPA_NAMES = ['music', 'art', 'pe'];

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $sheet = $c->sheet ?? throw new LegacyRefused('FILE_MISSING');
        $setup = new TeachingSetup;
        $map = new IdMap('primary');
        $primary = $setup->sectionIds['primary'] ?? throw new LegacyRefused('SECTION_PRIMARY_MISSING');
        $known = $map->all('subject');

        $pairs = [];
        $matched = 0;
        $skipped = 0;
        $seen = [];
        $put = [];
        $category = [];
        $stop = null;
        foreach ($sheet->rows('Subjects') as $row) {
            $id = 'subjects-row:'.$row['_row'];
            $track = trim($row['Track'] ?? '');
            $type = trim($row['SubjectType'] ?? '');
            $pairKey = ProbeFormat::token($track, true).' '.ProbeFormat::token($type, true);
            $pairs[$pairKey] = ($pairs[$pairKey] ?? 0) + 1;
            if (strcasecmp($type, 'Competency') === 0) {
                $skipped++;
                $r->count('subjects', 'SKIP_COMPETENCY', 1, $id);
                $r->count('competency_by_track', (string) preg_replace('/[^A-Za-z0-9_-]/', '_', mb_substr($track, 0, 20)) ?: 'none');

                continue;
            }
            $name = TeachingSetup::key($row['SubjectName'] ?? '');
            $name = self::ALIAS[$name] ?? $name;
            $isCpaName = in_array($name, self::CPA_NAMES, true);
            $wanted = match (true) {
                strcasecmp($track, 'Numeric') === 0 && strcasecmp($type, 'Academic') === 0 => 'Academic',
                strcasecmp($track, 'Numeric') === 0 && strcasecmp($type, 'CPA') === 0 => 'CPA',
                default => null,
            };
            if ($isCpaName && $wanted !== 'CPA') {
                $stop = 'CPA_NAME_WRONG_TYPE'; // a numeric subject with a CPA name would hand its teachers CPA rights
                $r->count('subjects', 'CPA_NAME_WRONG_TYPE', 1, $id);

                continue;
            }
            if ($wanted === null) {
                $r->count('subjects', 'HOLD_UNKNOWN_PAIR', 1, $id);

                continue;
            }
            $subject = $name === '' ? null : $setup->subject($primary, $name);
            if ($subject === null) {
                $r->count('subjects', 'SUBJECT_NOT_SEEDED', 1, $id);
                $r->count('not_seeded_shape', 'shape_'.preg_replace('/[^a-z_-]/', '', Text::shape($name, 20)));

                continue;
            }
            if (($subject['subject_type'] ?? null) !== $wanted) {
                if ($wanted === 'CPA' || $isCpaName) {
                    $stop = 'CPA_TYPE_MISMATCH';
                }
                $r->count('subjects', 'SUBJECT_TYPE_MISMATCH', 1, $id);

                continue;
            }
            if (isset($seen[$name])) {
                $r->count('subjects', 'SUBJECT_DUPLICATE_ROW', 1, $id);

                continue;
            }
            $seen[$name] = true;
            $matched++;
            $r->count('subjects', 'SUBJECT_MATCHED', 1, $id);
            if (! in_array(strtoupper(trim($row['IsActive'] ?? '')), ['TRUE', '1', 'YES'], true)) {
                $r->count('subjects', 'SUBJECT_INACTIVE_IN_SHEET', 1, $id);
            }
            $sum = IdMap::checksum([$subject['id']]);
            if (($known[$name]['checksum'] ?? null) !== $sum) {
                $put[] = ['legacy_id' => $name, 'new_id' => $subject['id'], 'checksum' => $sum];
            }
            $cat = Text::clean($row['Category'] ?? '');
            if ($cat !== '' && $subject['category'] === null) {
                $category[$subject['id']] = mb_substr($cat, 0, 255);
                $r->count('subjects', 'CATEGORY_WILL_BE_SET', 1, $id);
            }
        }
        ksort($pairs);
        foreach ($pairs as $k => $n) {
            $r->line("pair Track,SubjectType {$k} rows {$n}");
        }
        $r->line("primary subjects matched {$matched} skipped {$skipped} (compare with your expected counts)");
        $r->line('expected after apply: nothing is created; '.count($category).' category value(s) set where the subject had none; '.count($put).' map row(s)');
        if ($stop !== null) {
            throw new LegacyRefused($stop);
        }
        if (! $c->apply) {
            return;
        }
        if ($category !== []) {
            DB::transaction(function () use ($c, $category): void {
                foreach ($category as $id => $cat) {
                    DB::table('subjects')->where('id', $id)->whereNull('category')->update(['category' => $cat, 'updated_at' => now()]);
                }
                AuditService::log($c->actor, 'legacy.subjects_category_set', 'subject', 'chunk', null, ['count' => count($category), 'subject_ids' => array_keys($category)]);
            });
        }
        $map->put('subject', $put);
    }
}
