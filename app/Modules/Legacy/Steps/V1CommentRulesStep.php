<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Services\CommentRuleRenderer;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Support\BandRange;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use Illuminate\Support\Facades\DB;

/**
 * [V1:schema comment_rules, academic_stages] v1 comment rules to v2 comment_rules, keyed by (grade scale, grade label).
 * A stage is a section; its scale is the one grade scale its schemes use. Every source row gets one code, and only IMPORT rows
 * (and RANGE_DIFFERS rows a person signs "import") are written. Held rows are typed in by an administrator on the comment rules
 * screen. The review file and all output hold ids and codes only, never the template text.
 */
class V1CommentRulesStep
{
    private const ENTITY = 'comment_rule';

    private const FILE = 'comment-rules-v1-review.csv';

    /** Stages v1 had rules for. Primary had none in v1, so its wording is typed on the screen. */
    private const STAGES = ['lower_secondary', 'igcse', 'a_level'];

    /** Held for good: a signed "import" on these is refused. */
    private const NEVER = ['STAGE_NO_SCALE', 'SCALE_VERSION_AMBIGUOUS', 'TEMPLATE_INVALID', 'TEMPLATE_TOKENS', 'LABEL_NOT_IN_SCALE', 'DUPLICATE_SCALE_LABEL'];

    private const TEMPLATE_MAX = 500;

    /** @var array<string, array{0: ?GradeScale, 1: ?string}> */
    private array $scales = [];

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        if (! $c->reader->has('comment_rules')) {
            throw new LegacyRefused('NO_COMMENT_RULES_TABLE_IN_V1');
        }
        $map = new IdMap('v1');
        $stages = $c->reader->all('academic_stages')->pluck('stage_key', 'id');
        $rows = $c->reader->all('comment_rules', ['id', 'stage_id', 'min_score', 'max_score', 'grade_label', 'template_text', 'is_active']);
        $r->count('source', 'ROWS', $rows->count());

        $plan = [];
        $byId = [];
        $slots = [];
        foreach ($rows as $row) {
            $stage = (string) ($stages[$row->stage_id] ?? 'unknown');
            $stageName = preg_match('/^[a-z_]{1,30}$/', $stage) === 1 ? $stage : 'unknown';
            [$code, $scale, $text] = $this->classify($row, $stage, $slots);
            $r->count("stage:{$stageName}", $code, 1, $code === 'IMPORT' ? null : "rule:{$row->id}");
            $plan[] = ReviewFlow::row($code, "rule-{$row->id}", $code === 'IMPORT' ? 'import' : 'hold', (string) $row->id, '', '', "stage={$stageName}");
            $byId[(string) $row->id] = ['row' => $row, 'code' => $code, 'scale' => $scale, 'text' => $text];
        }

        $decisions = ReviewFlow::run($c, self::FILE, $plan);
        $r->line('held rows are never written; an administrator types their wording on the comment rules screen');
        if (! $c->apply) {
            $r->line('expected after apply: +'.$this->writable($byId, $map).' rule(s) at most (the signed file decides)');

            return;
        }
        if ($plan === []) {
            return;
        }
        $this->checkDecisions($decisions, $plan);

        $write = [];
        foreach ($byId as $id => $item) {
            $decision = $decisions["{$item['code']}|rule-{$id}"] ?? '';
            if ($decision !== 'import' || ! in_array($item['code'], ['IMPORT', 'RANGE_DIFFERS'], true)) {
                if (in_array($item['code'], ['IMPORT', 'RANGE_DIFFERS'], true)) {
                    $r->count('apply', 'SKIPPED_BY_SIGN_OFF', 1, "rule:{$id}");
                }

                continue;
            }
            $sum = IdMap::checksum([$item['scale']->id, $item['row']->grade_label, $item['text'], (bool) $item['row']->is_active]);
            $known = $map->all(self::ENTITY)[$id] ?? null;
            if ($known !== null) {
                $r->count('apply', $known['checksum'] === $sum ? 'ALREADY_IMPORTED' : 'CHANGED_AT_SOURCE', 1, "rule:{$id}");

                continue;
            }
            if (CommentRule::where(['grade_scale_id' => $item['scale']->id, 'grade_label' => $item['row']->grade_label])->exists()) {
                $r->count('apply', 'V2_RULE_EXISTS', 1, "rule:{$id}");

                continue;
            }
            $write[$id] = $item + ['sum' => $sum];
        }

        foreach (array_chunk($write, max(1, $c->chunk), true) as $chunk) {
            DB::transaction(function () use ($c, $map, $chunk, $r): void {
                $put = [];
                foreach ($chunk as $id => $item) {
                    $rule = CommentRule::create([
                        'grade_scale_id' => $item['scale']->id, 'grade_label' => (string) $item['row']->grade_label, 'template_text' => $item['text'],
                        'is_active' => (bool) $item['row']->is_active, 'created_by' => $c->actor->id, 'updated_by' => $c->actor->id,
                    ]);
                    $put[] = ['legacy_id' => $id, 'new_id' => $rule->id, 'checksum' => $item['sum']];
                    $r->count('apply', 'IMPORTED', 1, "rule:{$id}");
                    if (! $item['row']->is_active) {
                        $r->count('apply', 'INACTIVE_IMPORTED');
                    }
                }
                $map->put(self::ENTITY, $put);
                // Counts and v1 ids only: the template text is school wording but is still kept out of every log.
                AuditService::log($c->actor, 'legacy.comment_rules_imported', 'comment_rule', 'chunk', null, ['count' => count($put), 'legacy_ids' => array_column($put, 'legacy_id'), 'source' => 'v1']);
            });
        }
    }

    /**
     * One code per source row, from the source and the v2 scales only (never from what an earlier apply wrote), so a signed file stays valid.
     *
     * @param  array<string, true>  $slots  (scale id|label) already taken by a lower v1 id
     * @return array{0: string, 1: ?GradeScale, 2: string}
     */
    private function classify(object $row, string $stage, array &$slots): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $row->template_text));
        [$scale, $why] = in_array($stage, self::STAGES, true) ? $this->scaleFor($stage) : [null, 'STAGE_NO_SCALE'];
        if ($scale === null) {
            return [$why ?? 'STAGE_NO_SCALE', null, $text];
        }
        $label = trim((string) $row->grade_label);
        $bands = $scale->bands->sortBy('min_score')->values();
        $at = $bands->search(fn ($b) => $b->label === $label);
        if ($at === false) {
            return ['LABEL_NOT_IN_SCALE', $scale, $text];
        }
        $slot = "{$scale->id}|{$label}";
        if (isset($slots[$slot])) {
            return ['DUPLICATE_SCALE_LABEL', $scale, $text];
        }
        $slots[$slot] = true;
        if ($text === '' || mb_strlen($text) > self::TEMPLATE_MAX) {
            return ['TEMPLATE_INVALID', $scale, $text];
        }
        if ($this->badTemplate($text)) {
            return ['TEMPLATE_TOKENS', $scale, $text];
        }
        $next = $bands->get($at + 1)?->min_score;
        $same = BandRange::matches($row->min_score, $row->max_score, $bands[$at]->min_score, $next);

        return [$same ? 'IMPORT' : 'RANGE_DIFFERS', $scale, $text];
    }

    /** < or >, a placeholder that is not {name}, {subject} or {grade}, a stray brace, or a control character. */
    private function badTemplate(string $text): bool
    {
        if (preg_match('/[<>]/', $text) === 1 || CommentRuleRenderer::unknownTokens($text) !== []) {
            return true;
        }
        $bare = str_replace(array_map(fn ($t) => '{'.$t.'}', CommentRuleRenderer::TOKENS), '', $text);

        return preg_match('/[{}\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $bare) === 1;
    }

    /** @return array{0: ?GradeScale, 1: ?string} the one grade scale the stage's schemes use, or the reason there is not one */
    private function scaleFor(string $stage): array
    {
        if (isset($this->scales[$stage])) {
            return $this->scales[$stage];
        }
        $section = Section::where('code', $stage)->first();
        $ids = $section === null ? collect() : SchemeVersion::whereNotNull('grade_scale_id')
            ->whereHas('scheme', fn ($q) => $q->where('section_id', $section->id))->distinct()->pluck('grade_scale_id');

        return $this->scales[$stage] = match (true) {
            $ids->isEmpty() => [null, 'STAGE_NO_SCALE'],
            $ids->count() > 1 => [null, 'SCALE_VERSION_AMBIGUOUS'],
            default => [GradeScale::with('bands')->find($ids->first()), null],
        };
    }

    /**
     * Held kinds take no "import"; IMPORT and RANGE_DIFFERS rows each need an explicit import or skip.
     *
     * @param  array<string, string>  $decisions
     * @param  list<array<string, string>>  $plan
     */
    private function checkDecisions(array $decisions, array $plan): void
    {
        $bad = [];
        foreach ($plan as $p) {
            $d = $decisions["{$p['kind']}|{$p['key']}"] ?? '';
            if (in_array($p['kind'], self::NEVER, true) && $d !== '' && $d !== 'skip') {
                $bad[] = $p['kind'].':'.$p['key'];
            }
        }
        if ($bad !== []) {
            throw new LegacyRefused('SIGNOFF_NOT_ALLOWED '.count($bad).' held row(s) can never be imported, even if signed; leave the decision blank or write skip, then an administrator types the wording on the comment rules screen ['.implode(', ', array_slice($bad, 0, 40)).']');
        }
        foreach (['IMPORT', 'RANGE_DIFFERS'] as $kind) {
            ReviewFile::requireDecisions($decisions, $plan, $kind, ['import', 'skip']);
        }
    }

    /** @param  array<string, array{row: object, code: string, scale: ?GradeScale, text: string}>  $byId */
    private function writable(array $byId, IdMap $map): int
    {
        $mapped = $map->all(self::ENTITY);

        return count(array_filter($byId, fn ($i, $id) => $i['code'] === 'IMPORT' && ! isset($mapped[(string) $id])
            && ! CommentRule::where(['grade_scale_id' => $i['scale']->id, 'grade_label' => trim((string) $i['row']->grade_label)])->exists(), ARRAY_FILTER_USE_BOTH));
    }
}
