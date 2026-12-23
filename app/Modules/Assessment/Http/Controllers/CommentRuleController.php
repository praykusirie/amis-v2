<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\StoreCommentRuleAction;
use App\Modules\Assessment\Http\Requests\SaveCommentRuleRequest;
use App\Modules\Assessment\Http\Requests\UpdateCommentRuleRequest;
use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Services\CommentRuleRenderer;
use App\Modules\Assessment\Support\VisibleSections;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The comment rules screen: one rule per grade of a grade scale. Rules are switched off, never deleted. */
class CommentRuleController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CommentRule::class);
        $sections = VisibleSections::for($request->user());

        $scales = GradeScale::with(['bands' => fn ($q) => $q->orderByDesc('min_score')])
            ->whereIn('section_id', $sections->pluck('id'))
            ->orderBy('section_id')->orderBy('name')->orderByDesc('version')->get();
        $rules = CommentRule::whereIn('grade_scale_id', $scales->pluck('id'))->get()->groupBy('grade_scale_id');

        return Inertia::render('assessment/comment-rules/index', [
            'scales' => $scales->map(fn (GradeScale $s) => [
                'id' => $s->id, 'name' => $s->name, 'version' => $s->version,
                'section' => $sections->firstWhere('id', $s->section_id)?->name,
                'grades' => $s->bands->map(function ($band) use ($rules, $s) {
                    $rule = $rules->get($s->id, collect())->firstWhere('grade_label', $band->label);

                    return [
                        'label' => $band->label, 'descriptor' => $band->descriptor,
                        'rule' => $rule === null ? null : ['id' => $rule->id, 'template_text' => $rule->template_text, 'is_active' => $rule->is_active],
                    ];
                })->values()->all(),
            ])->values()->all(),
            'tokens' => CommentRuleRenderer::TOKENS,
        ]);
    }

    public function store(SaveCommentRuleRequest $request, StoreCommentRuleAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return back()->with('message', 'Comment rule saved.');
    }

    public function update(UpdateCommentRuleRequest $request, CommentRule $rule, StoreCommentRuleAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user(), $rule);

        return back()->with('message', $request->boolean('is_active') ? 'Comment rule saved.' : 'Comment rule switched off.');
    }
}
