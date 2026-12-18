<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\ClassMapper;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\Text;

/** [V1:schema academic_stages, classes] v1 classes to v2 classes. Sections and year groups come from the seeders. */
class V1StructureStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $map = new IdMap('v1');
        $mapper = new ClassMapper;
        $stages = $c->reader->all('academic_stages')->pluck('stage_key', 'id');
        $known = $map->all('class');
        $put = [];

        foreach ($c->reader->all('classes') as $row) {
            $name = Text::clean($row->class_name);
            $class = $mapper->resolve($name);

            if ($class === null && $mapper->creatable($name)) {
                $r->count('classes', 'CLASS_CREATE', 1, "class:{$row->id}");
                if ($c->apply) {
                    $class = $mapper->create($name, $c->actor);
                }
            } elseif ($class === null) {
                $r->count('classes', 'CLASS_UNMAPPED', 1, "class:{$row->id}");

                continue;
            }
            if ($class === null) {
                continue; // dry run, to be created
            }
            $class->loadMissing('yearGroup.section');
            if (($stages[$row->stage_id] ?? null) !== $class->yearGroup->section->code) {
                $r->count('classes', 'CLASS_STAGE_MISMATCH', 1, "class:{$row->id}");
            }
            $sum = IdMap::checksum(['class' => $class->id]);
            if (($known[(string) $row->id]['checksum'] ?? null) === $sum) {
                $r->count('classes', 'CLASS_UNCHANGED');
            } else {
                $r->count('classes', 'CLASS_MAPPED');
                $put[] = ['legacy_id' => $row->id, 'new_id' => $class->id, 'checksum' => $sum];
            }
        }
        if ($c->apply) {
            $map->put('class', $put);
        }
    }
}
