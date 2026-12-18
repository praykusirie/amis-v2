<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Services\GuardianMatcher;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * Guardians from any source, matched with the GuardianMatcher rules (normalised phone OR email), loaded once.
 * A shared email or phone links the same guardian to a sibling, never a second guardian.
 * Phone and email matching two different guardians is ambiguous: nothing is linked.
 */
class GuardianImporter
{
    /** @param  list<array{key: string, student_id: int, name: string, phone: ?string, whatsapp: ?string, email: ?string, relation: ?string, is_primary: bool, address: ?string, id: string}>  $cands */
    public function run(ImportContext $c, IdMap $map, array $cands): void
    {
        $r = $c->report;
        $known = $map->all('guardian_link');
        $byPhone = [];
        $byEmail = [];
        foreach (DB::table('guardians')->get(['id', 'phone_e164', 'email']) as $g) {
            if ($g->phone_e164) {
                $byPhone[$g->phone_e164] = (int) $g->id;
            }
            if ($g->email) {
                $byEmail[$g->email] = (int) $g->id;
            }
        }
        $linked = [];
        $new = [];
        $links = [];
        foreach ($cands as $cand) {
            if (isset($known[$cand['key']])) {
                $r->count('guardians', 'GUARDIAN_UNCHANGED');

                continue;
            }
            $name = Text::clean($cand['name']);
            $phone = $cand['phone'] !== null ? trim($cand['phone']) : '';
            $email = GuardianMatcher::normaliseEmail((string) $cand['email']);
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $r->count('guardians', 'GUARDIAN_BAD_EMAIL');
                $email = '';
            }
            if ($name === '' && $phone === '' && $email === '') {
                $r->count('guardians', 'GUARDIAN_EMPTY');

                continue;
            }
            $e164 = $phone !== '' ? self::firstUsable($phone) : '';
            if ($phone !== '' && $e164 === '') {
                // Only the shape is reported (d digit, a letter, _ space, x anything else), never the number. The raw value is still kept for display.
                $r->count('phone_shapes', self::shape($phone));
            }
            $hits = array_values(array_unique(array_filter([$byPhone[$e164] ?? null, $byEmail[$email] ?? null], fn ($v) => $v !== null)));
            if (count($hits) > 1) {
                $r->count('guardians', 'GUARDIAN_AMBIGUOUS', 1, $cand['id']);

                continue;
            }
            if ($hits === []) {
                $ref = -(count($new) + 1); // a negative id stands for a guardian created in this run
                $new[-$ref] = ['full_name' => $name !== '' ? $name : 'Unknown', 'phone' => $phone !== '' ? mb_substr($phone, 0, 30) : null, 'phone_e164' => $e164 ?: null, 'whatsapp' => $cand['whatsapp'] ?: null,
                    'email' => $email ?: null, 'address' => $cand['address'] ?: null, 'is_primary' => $cand['is_primary']];
                $e164 !== '' && $byPhone[$e164] = $ref;
                $email !== '' && $byEmail[$email] = $ref;
                $r->count('guardians', 'GUARDIAN_NEW');
            } else {
                $ref = $hits[0];
                $r->count('guardians', 'GUARDIAN_MATCHED');
            }
            if (isset($linked["{$cand['student_id']}:{$ref}"])) {
                $r->count('guardians', 'SAME_CONTACT_TWO_PARENTS', 1, $cand['id']);
                // [13b L4] Still recorded in the map (no second link), or the next run would look at it again and write again.
                $links[] = $cand + ['ref' => $ref, 'same' => true];

                continue;
            }
            $linked["{$cand['student_id']}:{$ref}"] = true;
            $links[] = $cand + ['ref' => $ref, 'same' => false];
        }
        if (! $c->apply) {
            return;
        }
        $resolved = [];
        foreach (array_chunk($links, max(1, $c->chunk)) as $chunk) {
            DB::transaction(function () use ($c, $map, $chunk, &$resolved, $new): void {
                $now = now();
                $fresh = [];
                foreach ($chunk as $l) {
                    if ($l['ref'] < 0 && ! isset($resolved[$l['ref']]) && ! isset($fresh[$l['ref']])) {
                        $fresh[$l['ref']] = $new[-$l['ref']];
                    }
                }
                if ($fresh !== []) {
                    $refs = array_keys($fresh);
                    DB::table('guardians')->insert(array_map(fn ($g) => $g + [
                        'preferred_channel' => 'sms', 'receive_reports' => true, 'created_by' => $c->actor->id, 'created_at' => $now, 'updated_at' => $now,
                    ], array_values($fresh)));
                    $first = (int) DB::getPdo()->lastInsertId();
                    $rows = DB::table('guardians')->where('id', '>=', $first)->orderBy('id')->limit(count($refs))->get(['id', 'full_name', 'phone_e164', 'email']);
                    foreach ($refs as $i => $ref) {
                        $row = $rows[$i] ?? null;
                        $want = $fresh[$ref];
                        if ($row === null || $row->full_name !== $want['full_name'] || $row->phone_e164 !== $want['phone_e164'] || $row->email !== $want['email']) {
                            throw new LegacyRefused('GUARDIAN_ID_RESOLVE');
                        }
                        $resolved[$ref] = (int) $row->id;
                    }
                }
                $pivots = [];
                $put = [];
                foreach ($chunk as $l) {
                    $gid = $l['ref'] < 0 ? $resolved[$l['ref']] : $l['ref'];
                    if (! $l['same']) {
                        $pivots[] = ['guardian_id' => $gid, 'student_id' => $l['student_id'], 'relation' => $l['relation'] ?: 'Parent/Guardian', 'is_primary' => $l['is_primary'], 'receive_reports' => true];
                    }
                    $put[] = ['legacy_id' => $l['key'], 'new_id' => $gid, 'checksum' => IdMap::checksum([$gid, $l['student_id']])];
                }
                $linkedNow = $pivots === [] ? 0 : DB::table('guardian_student')->insertOrIgnore($pivots);
                $map->put('guardian_link', $put);
                // A run that adds nothing (it only records what an older run left unrecorded) writes no audit row.
                if ($fresh !== [] || $linkedNow > 0) {
                    AuditService::log($c->actor, 'legacy.guardians_imported', 'guardian', 'chunk', null, ['links' => $linkedNow, 'new_guardians' => count($fresh)]);
                }
            });
        }
    }

    /** One field may hold several numbers ("0712.. / 0713..", "a and b"): the first one that normalises wins. '' if none does. */
    private static function firstUsable(string $phone): string
    {
        foreach (preg_split('/[\/,;&\r\n]|\b(?:and|or)\b/iu', $phone) ?: [] as $part) {
            $e164 = GuardianMatcher::normalisePhone($part);
            if (preg_match('/^\+\d{8,15}$/', $e164)) {
                return $e164;
            }
        }

        return '';
    }

    /** d digit, a letter, _ space, - dash, x anything else; cut at 30. */
    private static function shape(string $phone): string
    {
        return mb_substr((string) preg_replace_callback('/./us', fn ($m) => match (true) {
            ctype_digit($m[0]) => 'd',
            preg_match('/^\p{L}$/u', $m[0]) === 1 => 'a',
            $m[0] === ' ' => '_',
            $m[0] === '-' => '-',
            default => 'x',
        }, $phone), 0, 30);
    }
}
