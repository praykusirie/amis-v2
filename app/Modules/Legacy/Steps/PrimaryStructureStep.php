<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Term;
use App\Modules\Legacy\Services\ClassMapper;
use App\Modules\Legacy\Services\CurrentTermWriter;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\XlsxTabs;
use Illuminate\Support\Facades\DB;

/**
 * [PRIMARY:01_Core.js COL.CLASSES, COL.CONFIG] The Classes tab and Config (year and current term).
 * A class's Track is only checked against the seeded scheme defaults: a mismatch is reported, never changed.
 */
class PrimaryStructureStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $sheet = $c->sheet ?? throw new LegacyRefused('FILE_MISSING');
        $sheet->reportHeaders($r, array_keys(XlsxTabs::EXPECTED));
        $this->classes($c, $sheet);
        $this->config($c, $sheet);
    }

    private function classes(ImportContext $c, XlsxTabs $sheet): void
    {
        $r = $c->report;
        $mapper = new ClassMapper;
        $map = new IdMap('primary');
        $known = $map->all('class');
        $put = [];
        foreach ($sheet->rows('Classes') as $row) {
            $id = 'class-row:'.$row['_row'];
            $class = $mapper->resolve($row['ClassName'] ?? '');
            if ($class === null) {
                $r->count('classes', 'CLASS_UNMAPPED', 1, $id);

                continue;
            }
            $class->loadMissing('yearGroup.section');
            $expected = ClassMapper::expectedTrack($class);
            if ($expected !== null && strcasecmp($expected, $row['Track'] ?? '') !== 0) {
                $r->count('classes', 'TRACK_MISMATCH', 1, $id);
            }
            if (in_array(strtoupper($row['Active'] ?? ''), ['FALSE', '0', 'NO'], true)) {
                $r->count('classes', 'CLASS_INACTIVE_IN_SHEET');
            }
            $sum = IdMap::checksum(['class' => $class->id]);
            $key = ClassMapper::key($row['ClassName']);
            if (($known[$key]['checksum'] ?? null) === $sum) {
                $r->count('classes', 'CLASS_UNCHANGED');
            } else {
                $r->count('classes', 'CLASS_MAPPED');
                $put[] = ['legacy_id' => $key, 'new_id' => $class->id, 'checksum' => $sum];
            }
        }
        $r->line('classes in sheet: '.count($sheet->rows('Classes')));
        if ($c->apply) {
            $map->put('class', $put);
        }
    }

    private function config(ImportContext $c, XlsxTabs $sheet): void
    {
        $r = $c->report;
        $cfg = [];
        foreach ($sheet->rows('Config') as $row) {
            $cfg[trim($row['Key'] ?? '')] = trim($row['Value'] ?? '');
        }
        if (! preg_match('/(\d{4})\D+(\d{2,4})/', $cfg['AcademicYear'] ?? '', $y) || ! preg_match('/(\d+)/', $cfg['CurrentTerm'] ?? '', $t)) {
            $r->count('current', 'CONFIG_UNREADABLE');

            return;
        }
        $end = strlen($y[2]) === 2 ? substr($y[1], 0, 2).$y[2] : $y[2];
        $label = "{$y[1]}-{$end}";
        $term = "Term {$t[1]}";
        $r->line("primary config: year {$label}, current term {$term}".($c->apply ? '' : ' (would set)'));

        $year = AcademicYear::where('year_label', $label)->first();
        if ($year === null) {
            $r->count('current', 'YEAR_NOT_FOUND');

            return;
        }
        $termRow = Term::where('academic_year_id', $year->id)->where('name', $term)->first();
        $lt = $termRow ? LevelTerm::where('term_id', $termRow->id)->where('level', 'primary')->first() : null;
        if ($lt === null) {
            $r->count('current', 'TERM_NOT_FOUND');

            return;
        }
        if ($lt->status !== 'open') {
            $r->count('current', 'TERM_NOT_OPEN');

            return;
        }
        $currentYear = AcademicYear::where('is_current', true)->first();
        if ($currentYear !== null && $currentYear->id !== $year->id) {
            $r->count('current', 'PRIMARY_YEAR_NOT_CURRENT');

            return;
        }
        if (! $c->apply) {
            return;
        }
        $changed = DB::transaction(function () use ($c, $year, $lt, $termRow): bool {
            $changed = (new CurrentTermWriter)->set('primary', $year, $lt, $c->actor);
            // Earlier terms of the current year are over: closed and locked, never reopened by the import.
            $earlier = LevelTerm::where('level', 'primary')->where('status', 'open')
                ->whereHas('term', fn ($q) => $q->where('academic_year_id', $year->id)->where('sort_order', '<', $termRow->sort_order))
                ->update(['status' => 'closed', 'is_locked' => true, 'allow_edit' => false, 'unlock_until' => null]);
            if ($earlier > 0) {
                $c->report->count('current', 'PRIMARY_EARLIER_TERMS_CLOSED', $earlier);
            }

            return $changed;
        });
        $r->count('current', $changed ? 'CURRENT_SET' : 'CURRENT_UNCHANGED');
    }
}
