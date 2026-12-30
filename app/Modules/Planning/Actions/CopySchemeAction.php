<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Exceptions\SchemeException;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Copies the TEXT of an earlier term's scheme (same class and subject) into the chosen term as draft rows. Never the status, approvals, notes or dates.
 * An existing blank draft row of the same week and day is filled; anything the teacher already wrote or submitted is left alone.
 */
class CopySchemeAction
{
    /** @return int rows written */
    public function execute(SchoolClass $class, Subject $subject, Term $from, Term $to, User $actor): int
    {
        Gate::forUser($actor)->authorize('writePair', [SchemeRow::class, $class, $subject, $to]);
        if ($from->id === $to->id) {
            throw new SchemeException('Choose a different term to copy from.');
        }

        return DB::transaction(function () use ($class, $subject, $from, $to, $actor): int {
            $existing = SchemeRow::where(['term_id' => $to->id, 'class_id' => $class->id, 'subject_id' => $subject->id])->lockForUpdate()->get()->keyBy(fn ($r) => "{$r->week_no}:{$r->day_no}");
            $written = 0;
            foreach (SchemeRow::where(['term_id' => $from->id, 'class_id' => $class->id, 'subject_id' => $subject->id])->orderBy('week_no')->orderBy('day_no')->get() as $source) {
                $text = $source->only(SchemeRow::TEXT_FIELDS);
                $target = $existing["{$source->week_no}:{$source->day_no}"] ?? null;
                if ($target === null) {
                    SchemeRow::create($text + [
                        'academic_year_id' => $to->academic_year_id, 'term_id' => $to->id, 'class_id' => $class->id, 'subject_id' => $subject->id,
                        'week_no' => $source->week_no, 'day_no' => $source->day_no, 'status' => 'draft', 'owner_id' => $actor->id, 'created_by' => $actor->id, 'version' => 1,
                    ]);
                    $written++;
                } elseif ($target->status === 'draft' && ($target->topic === null || $target->topic === '') && $target->row_type === 'teaching') {
                    $target->forceFill($text + ['updated_by' => $actor->id, 'version' => $target->version + 1])->save();
                    $written++;
                }
            }
            AuditService::log($actor, 'scheme.copied', 'class', $class->id, null, ['subject_id' => $subject->id, 'from_term_id' => $from->id, 'to_term_id' => $to->id, 'rows' => $written]);

            return $written;
        });
    }
}
