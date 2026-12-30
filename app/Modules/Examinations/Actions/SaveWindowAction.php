<?php

namespace App\Modules\Examinations\Actions;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Opens, edits and closes a window. The section is fixed once opened and the term is the current term of its level, never typed. */
class SaveWindowAction
{
    /** @param  array{section_id?: int|string, title: string, opens_at: string, closes_at: string, status?: ?string}  $data */
    public function execute(User $actor, array $data, ?ExaminationWindow $window = null): ExaminationWindow
    {
        $section = $window === null ? Section::findOrFail($data['section_id'] ?? 0) : null;
        Gate::forUser($actor)->authorize($window === null ? 'create' : 'update', $window ?? [ExaminationWindow::class, $section]);

        $values = [
            'title' => trim($data['title']),
            'opens_at' => Carbon::parse($data['opens_at'], ExaminationWindow::TZ)->utc(),
            'closes_at' => Carbon::parse($data['closes_at'], ExaminationWindow::TZ)->utc(),
            'status' => $data['status'] ?? $window->status ?? 'open',
            'updated_by' => $actor->id,
        ];

        return DB::transaction(function () use ($actor, $window, $section, $values): ExaminationWindow {
            if ($window === null) {
                $term = $this->currentTerm($section);
                $window = ExaminationWindow::create($values + [
                    'section_id' => $section->id, 'term_id' => $term->id, 'academic_year_id' => $term->academic_year_id, 'created_by' => $actor->id,
                ]);
            } else {
                $window->update($values);
            }
            $this->audit($actor, $window, 'examinations.window_saved');

            return $window;
        });
    }

    public function close(User $actor, ExaminationWindow $window): void
    {
        Gate::forUser($actor)->authorize('update', $window);

        DB::transaction(function () use ($actor, $window): void {
            $window->update(['status' => 'closed', 'updated_by' => $actor->id]);
            $this->audit($actor, $window, 'examinations.window_closed');
        });
    }

    private function audit(User $actor, ExaminationWindow $window, string $action): void
    {
        AuditService::log($actor, $action, 'examination_window', $window->id, null, [
            'section_id' => $window->section_id, 'term_id' => $window->term_id, 'status' => $window->status,
            'opens_at' => $window->opens_at->toIso8601String(), 'closes_at' => $window->closes_at->toIso8601String(),
        ]);
    }

    private function currentTerm(Section $section): Term
    {
        $level = EntryKinds::level($section->code);
        $termId = CurrentLevelTerm::find($level)?->levelTerm?->term_id;

        return ($termId ? Term::find($termId) : null) ?? throw new ExamException("No term is open for {$level} classes yet. Ask an administrator to set the current term.", 'section_id');
    }
}
