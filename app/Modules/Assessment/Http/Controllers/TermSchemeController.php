<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\LinkSchemeAction;
use App\Modules\Assessment\Actions\StoreSchemeDefaultAction;
use App\Modules\Assessment\Http\Requests\LinkSchemeRequest;
use App\Modules\Assessment\Http\Requests\StoreSchemeDefaultRequest;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\VisibleSections;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class TermSchemeController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', LevelTermScheme::class);
        $sections = VisibleSections::for($request->user());
        $yearGroups = YearGroup::with('section')->whereIn('section_id', $sections->pluck('id'))->where('is_active', true)
            ->orderBy('section_id')->orderBy('sort_order')->get();

        // The term in force per level. No pickers, no history.
        $terms = CurrentLevelTerm::with('levelTerm.term.academicYear')->get()->keyBy('level');
        $defaults = YearGroupSchemeDefault::whereIn('year_group_id', $yearGroups->pluck('id'))->get()
            ->keyBy(fn (YearGroupSchemeDefault $d) => "{$d->year_group_id}:{$d->entry_kind}");
        $links = LevelTermScheme::whereIn('level_term_id', $terms->pluck('level_term_id'))
            ->whereIn('year_group_id', $yearGroups->pluck('id'))->get()
            ->keyBy(fn (LevelTermScheme $l) => "{$l->year_group_id}:{$l->entry_kind}");
        $schemes = AssessmentScheme::with(['versions' => fn ($q) => $q->orderByDesc('version')])
            ->whereIn('section_id', $sections->pluck('id'))->orderBy('name')->get();
        $names = [];
        foreach ($schemes as $scheme) {
            foreach ($scheme->versions as $version) {
                $names[$version->id] = "{$scheme->name}, version {$version->version}";
            }
        }

        $rows = [];
        foreach ($yearGroups as $group) {
            foreach (EntryKinds::for($group->section->code) as $kind) {
                $key = "{$group->id}:{$kind}";
                $term = $terms->get(EntryKinds::level($group->section->code))?->levelTerm;
                $link = $links->get($key);
                $default = $defaults->get($key);
                $latest = $default ? $schemes->find($default->assessment_scheme_id)?->versions->first() : null;
                $state = match (true) {
                    $link !== null => $link->locked_at !== null ? 'locked' : 'open',
                    $term === null => 'no_term',
                    $latest === null => 'no_default',
                    default => 'unpinned',
                };
                $versionId = $link !== null ? $link->scheme_version_id : $latest?->id;

                $rows[] = [
                    'year_group_id' => $group->id,
                    'year_group' => $group->name,
                    'section_id' => $group->section_id,
                    'kind' => $kind,
                    'level_term_id' => $term?->id,
                    'term' => $term ? "{$term->term->name} {$term->term->academicYear->year_label}" : null,
                    'state' => $state,
                    'can_change' => $term !== null && $term->status === 'open' && $state !== 'locked',
                    'scheme' => $versionId ? ($names[$versionId] ?? null) : null,
                    'scheme_version_id' => $versionId,
                    'default_scheme_id' => $default?->assessment_scheme_id,
                ];
            }
        }

        return Inertia::render('assessment/term-schemes/index', [
            'rows' => $rows,
            'schemes' => $schemes,
            'note' => $this->lastAutomaticChange($yearGroups->pluck('id'), $terms->pluck('level_term_id')),
        ]);
    }

    public function store(LinkSchemeRequest $request, LinkSchemeAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return back()->with('message', 'Scheme set for the term.');
    }

    public function storeDefault(StoreSchemeDefaultRequest $request, StoreSchemeDefaultAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return back()->with('message', 'Default scheme saved. It applies to links made from now on.');
    }

    /**
     * What the system last did to links in the sections shown: the links it created for the
     * current terms (both levels together), or the latest move to a new scheme version.
     *
     * @param  Collection<int, mixed>  $yearGroupIds
     * @param  Collection<int, mixed>  $currentTermIds
     * @return array{action: string, count: int, at: string|null}|null
     */
    private function lastAutomaticChange(Collection $yearGroupIds, Collection $currentTermIds): ?array
    {
        $visible = function (AuditEvent $event) use ($yearGroupIds): int {
            /** @var list<array{year_group_id: int}> $links */
            $links = $event->after_json['links'] ?? [];

            return count(array_filter($links, fn (array $link) => $yearGroupIds->contains($link['year_group_id'])));
        };
        $created = AuditEvent::where('action', 'assessment.term_links_created')
            ->whereIn('entity_id', $currentTermIds->map(fn ($id) => (string) $id))->orderByDesc('id')->get()
            ->filter(fn (AuditEvent $e) => $visible($e) > 0);
        // shortcut: the last 50 moves; page further back if one section's move is ever buried deeper.
        $moved = AuditEvent::where('action', 'assessment.term_links_moved')->orderByDesc('id')->limit(50)->get()
            ->first(fn (AuditEvent $e) => $visible($e) > 0);

        $latest = $created->first();
        if ($moved !== null && ($latest === null || $moved->id > $latest->id)) {
            return ['action' => 'moved', 'count' => $visible($moved), 'at' => $moved->created_at?->toIso8601String()];
        }

        return $latest === null ? null : [
            'action' => 'created',
            'count' => (int) $created->sum($visible),
            'at' => $latest->created_at?->toIso8601String(),
        ];
    }
}
