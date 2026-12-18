<?php

namespace App\Modules\Legacy\Steps;

use App\Models\User;
use App\Modules\Identity\Actions\GrantPermissionAction;
use App\Modules\Legacy\Services\StaffWriter;
use App\Modules\Legacy\Services\V1Permissions;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\Text;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * [V1:schema users, user_permissions, homeroom_assignments] Staff accounts, the duplicate-account merge review
 * [V1:tools/unify_staff_accounts.php] and the permission review [PLAN Phase 13].
 */
class V1StaffStep
{
    /** [DESIGN §5] v1 role to v2 role. super_admin is never automatic. */
    private const ROLE = [
        'head_of_secondary' => 'head_of_secondary', 'deputy_lower_secondary' => 'deputy_lower_secondary',
        'deputy_upper_secondary' => 'deputy_upper_secondary', 'subject_teacher' => 'subject_teacher',
        'form_teacher' => 'homeroom_teacher', 'homeroom_teacher' => 'homeroom_teacher',
        'admission_officer' => 'admission_officer', 'accountant' => 'accountant',
    ];

    /** [V1:includes/school_access.php:96-116] */
    private const SECTIONS = [
        'head_of_secondary' => ['lower_secondary', 'igcse', 'a_level'],
        'deputy_lower_secondary' => ['lower_secondary'],
        'deputy_upper_secondary' => ['igcse', 'a_level'],
    ];

    private const FRONT_OFFICE_WATCH = ['students.delete', 'manage_student_sis_data', 'stream_transfer.manage'];

    private const COLUMNS = ['id', 'full_name', 'email', 'role', 'is_active', 'can_download', 'can_access_sms_center', 'can_view_all_sms_audit'];

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $map = new IdMap('v1');
        $people = $this->people($c);
        $homerooms = $c->reader->all('homeroom_assignments', ['teacher_id', 'class_id'], 'teacher_id')->countBy('teacher_id');
        $pairs = $this->pairs($people, $homerooms);
        $rows = $this->reviewRows($c, $people, $pairs);
        $hash = $this->planHash($rows);

        $decisions = [];
        $needsSignOff = collect($rows)->contains(fn ($row) => in_array($row['kind'], ['MERGE', 'SUPER_ADMIN', 'PERM'], true));
        foreach ($rows as $row) {
            $r->count('review', $row['kind']);
        }
        if (! $c->apply) {
            if ($c->reviewDir !== null) {
                ReviewFile::write(ReviewFile::dir($c->reviewDir), 'staff-review.csv', $hash, $rows, ['kind', 'key', 'legacy_id', 'name', 'email', 'proposal', 'flags', 'decision']);
                $r->line('review file written: staff-review.csv (fill the decision column, then run --apply --sign-off=<file>)');
            }
        } elseif ($needsSignOff) {
            $decisions = $this->signOff($c, $hash, $rows);
        }

        $drops = [];
        foreach ($pairs as $p) {
            if (($decisions["MERGE|{$p['key']}"] ?? 'no') === 'yes') {
                $drops[$p['drop']] = $p['keep'];
            }
        }
        foreach ($decisions as $k => $d) {
            if (str_starts_with($k, 'MERGE_MANUAL|') && $d === 'yes') {
                [$keep, $drop] = array_map('intval', explode(':', substr($k, 13)));
                if ($keep === $drop || isset($drops[$keep]) || in_array($drop, $drops, true)) {
                    $c->report->count('staff', 'SIGNOFF_MANUAL_MERGE_REFUSED', 1, "user:{$drop}");

                    continue;
                }
                if (isset($people[$keep], $people[$drop])) {
                    $drops[$drop] = $keep;
                }
            }
        }

        $this->create($c, $map, $people, $drops, $decisions);
        if ($c->apply) {
            $this->grants($c, $map, $rows, $decisions);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function people(ImportContext $c): array
    {
        $stored = $c->reader->all('user_permissions', ['user_id', 'perm'], 'user_id')->groupBy('user_id')->map(fn ($g) => $g->pluck('perm')->all());
        $out = [];
        foreach ($c->reader->all('users', self::COLUMNS) as $u) {
            $out[(int) $u->id] = [
                'id' => (int) $u->id, 'name' => Text::clean($u->full_name), 'email' => strtolower(trim((string) $u->email)),
                'v1role' => (string) $u->role, 'active' => (bool) $u->is_active, 'stored' => $stored->get($u->id, []),
                'flags' => ['can_download' => $u->can_download, 'can_access_sms_center' => $u->can_access_sms_center, 'can_view_all_sms_audit' => $u->can_view_all_sms_audit],
            ];
        }

        return $out;
    }

    /**
     * [V1:tools/unify_staff_accounts.php:89-143] same surname, one form_teacher, one subject_teacher, active only.
     * keeper = the form_teacher with the most homeroom classes, then the lowest id.
     * STRONG when the names match once the honorific is gone; otherwise WEAK (a person must decide).
     *
     * @param  array<int, array<string, mixed>>  $people
     * @return list<array{key: string, keep: int, drop: int, strength: string}>
     */
    private function pairs(array $people, mixed $homerooms): array
    {
        $groups = [];
        foreach ($people as $p) {
            if ($p['active'] && in_array($p['v1role'], ['subject_teacher', 'form_teacher'], true) && Text::surname($p['name']) !== '') {
                $groups[Text::surname($p['name'])][] = $p;
            }
        }
        $out = [];
        foreach ($groups as $group) {
            $formers = array_values(array_filter($group, fn ($p) => $p['v1role'] === 'form_teacher'));
            $teachers = array_values(array_filter($group, fn ($p) => $p['v1role'] === 'subject_teacher'));
            if ($formers === [] || $teachers === []) {
                continue;
            }
            usort($formers, fn ($a, $b) => [$homerooms->get($b['id'], 0), $a['id']] <=> [$homerooms->get($a['id'], 0), $b['id']]);
            $keeper = $formers[0];
            foreach ($teachers as $t) {
                $out[] = [
                    'key' => "{$keeper['id']}:{$t['id']}", 'keep' => $keeper['id'], 'drop' => $t['id'],
                    'strength' => Text::personKey($keeper['name']) === Text::personKey($t['name']) ? 'STRONG' : 'WEAK',
                ];
            }
        }

        return $out;
    }

    /**
     * @param  array<int|string, mixed>  $people
     * @param  array<int|string, mixed>  $pairs
     * @return list<array<string, string>>
     */
    private function reviewRows(ImportContext $c, array $people, array $pairs): array
    {
        $rows = [];
        foreach ($pairs as $p) {
            $rows[] = ['kind' => 'MERGE', 'key' => $p['key'], 'legacy_id' => (string) $p['keep'], 'name' => $people[$p['keep']]['name'].' | '.$people[$p['drop']]['name'],
                'email' => $people[$p['keep']]['email'].' | '.$people[$p['drop']]['email'], 'proposal' => $p['strength'], 'flags' => '', 'decision' => ''];
        }
        $catalog = V1Permissions::catalog();
        $pinned = config('permissions_catalog.pinned');
        $v2 = [];
        foreach ($people as $p) {
            if ($p['v1role'] === 'super_admin') {
                $rows[] = ['kind' => 'SUPER_ADMIN', 'key' => (string) $p['id'], 'legacy_id' => (string) $p['id'], 'name' => $p['name'], 'email' => $p['email'], 'proposal' => 'choose super_admin|admin|skip', 'flags' => '', 'decision' => ''];

                continue;
            }
            $role = self::ROLE[$p['v1role']] ?? null;
            if ($role === null) {
                $c->report->count('staff', 'STAFF_ROLE_UNKNOWN', 1, "user:{$p['id']}");

                continue;
            }
            $v2[$role] ??= Role::findByName($role)->permissions->pluck('name')->all();
            $exceeds = array_diff(array_intersect(V1Permissions::effective($p['v1role'], $p['stored'], $p['flags']), $catalog), $v2[$role]);
            foreach (V1Permissions::effective($p['v1role'], $p['stored'], $p['flags']) as $perm) {
                if (! in_array($perm, $catalog, true)) {
                    $c->report->count('permissions', 'PERM_UNKNOWN_KEY');
                }
            }
            foreach ($exceeds as $perm) {
                $flags = [];
                if (in_array($perm, $pinned, true)) {
                    $flags[] = 'PINNED_REFUSED';
                }
                if (str_starts_with($p['v1role'], 'deputy') && $perm === 'trash.purge') {
                    $flags[] = 'DEPUTY_HOLDS_TRASH_PURGE';
                }
                if (in_array($p['v1role'], ['admission_officer', 'accountant'], true) && in_array($perm, self::FRONT_OFFICE_WATCH, true)) {
                    $flags[] = 'FRONT_OFFICE_HOLDS_'.strtoupper(str_replace('.', '_', $perm));
                }
                if (in_array($perm, config('permissions_catalog.sensitive'), true)) {
                    $flags[] = 'SENSITIVE';
                }
                $rows[] = ['kind' => 'PERM', 'key' => "{$p['id']}:{$perm}", 'legacy_id' => (string) $p['id'], 'name' => $p['name'], 'email' => $p['email'],
                    'proposal' => in_array('PINNED_REFUSED', $flags, true) ? 'refuse' : 'grant '.$perm, 'flags' => implode('|', $flags), 'decision' => ''];
            }
        }
        if ($c->reader->has('examination_submissions')) {
            $reviewers = $c->reader->connection()->table('examination_submissions')->whereNotNull('reviewed_by')->distinct()->pluck('reviewed_by')->all();
            foreach ($people as $p) {
                if (in_array($p['id'], $reviewers, true) && in_array($p['v1role'], ['head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'], true)) {
                    $rows[] = ['kind' => 'EXAM_REVIEWER_CANDIDATE', 'key' => (string) $p['id'], 'legacy_id' => (string) $p['id'], 'name' => $p['name'], 'email' => $p['email'], 'proposal' => 'info only, not applied in 13a', 'flags' => '', 'decision' => ''];
                }
            }
        }

        return $rows;
    }

    /**
     * The hash covers what the dry run proposed, never what a person typed.
     *
     * @param  array<int|string, mixed>  $rows
     */
    private function planHash(array $rows): string
    {
        $parts = array_map(fn ($r) => $r['kind'].'|'.$r['key'].'|'.$r['proposal'], $rows);
        sort($parts);

        return sha1(implode("\n", $parts));
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @return array<string, string> "KIND|key" => lowercase decision
     */
    private function signOff(ImportContext $c, string $hash, array $rows): array
    {
        if ($c->signOff === null) {
            throw new LegacyRefused('SIGNOFF_REQUIRED');
        }
        $file = ReviewFile::read($c->signOff);
        if (! hash_equals($hash, $file['hash'])) {
            throw new LegacyRefused('SIGNOFF_STALE');
        }
        $out = [];
        foreach ($file['rows'] as $row) {
            $out[$row['kind'].'|'.$row['key']] = strtolower(trim($row['decision']));
        }
        foreach ($rows as $row) {
            if ($row['kind'] === 'MERGE' && ! in_array($out["MERGE|{$row['key']}"] ?? '', ['yes', 'no'], true)) {
                throw new LegacyRefused('SIGNOFF_INCOMPLETE');
            }
        }

        return $out;
    }

    /**
     * @param  array<int|string, mixed>  $people
     * @param  array<int|string, mixed>  $drops
     * @param  array<int|string, mixed>  $decisions
     */
    private function create(ImportContext $c, IdMap $map, array $people, array $drops, array $decisions): void
    {
        $r = $c->report;
        $writer = new StaffWriter;
        $known = $map->all('user');
        $taken = DB::table('users')->pluck('id', 'email')->mapWithKeys(fn ($id, $e) => [strtolower($e) => $id])->all();
        $merged = array_flip(array_values($drops));

        foreach ($people as $p) {
            $id = "user:{$p['id']}";
            if (isset($drops[$p['id']])) {
                $r->count('staff', 'STAFF_MERGED', 1, $id);

                continue;
            }
            if ($p['v1role'] === 'super_admin') {
                $pick = $decisions["SUPER_ADMIN|{$p['id']}"] ?? '';
                if (! in_array($pick, ['super_admin', 'admin'], true)) {
                    $r->count('staff', 'SUPER_ADMIN_NOT_SIGNED', 1, $id);

                    continue;
                }
                $roles = [$pick];
            } elseif (isset(self::ROLE[$p['v1role']])) {
                $roles = [self::ROLE[$p['v1role']]];
                if (isset($merged[$p['id']])) {
                    $roles[] = 'subject_teacher'; // [USER Q6] a merged pair is homeroom + subject teacher
                }
            } else {
                continue;
            }
            if ($p['email'] === '' || ! filter_var($p['email'], FILTER_VALIDATE_EMAIL) || $p['name'] === '') {
                $r->count('staff', 'STAFF_NO_EMAIL_OR_NAME', 1, $id);

                continue;
            }
            $sum = IdMap::checksum([$p['email'], $p['name'], $roles, $p['active']]);
            if (isset($known[(string) $p['id']])) {
                $r->count('staff', $known[(string) $p['id']]['checksum'] === $sum ? 'STAFF_UNCHANGED' : 'CHANGED_AT_SOURCE', 1, $id);

                continue;
            }
            if (isset($taken[$p['email']])) {
                $r->count('staff', 'EMAIL_CLASH', 1, $id);

                continue;
            }
            $r->count('staff', 'STAFF_CREATE', 1, $id);
            if ($p['active'] && ! $c->activate) {
                $r->count('staff', 'CREATED_INACTIVE_UNTIL_ACTIVATED', 1, $id);
            }
            if (! $c->apply) {
                continue;
            }
            try {
                $user = $writer->create($c->actor, $p['name'], $p['email'], $p['active'] && $c->activate, $roles, self::SECTIONS[$p['v1role']] ?? []);
            } catch (Throwable $e) {
                $r->count('staff', 'STAFF_ERROR', 1, $id);

                continue;
            }
            $taken[$p['email']] = $user->id;
            $put = [['legacy_id' => $p['id'], 'new_id' => $user->id, 'checksum' => $sum]];
            foreach ($drops as $drop => $keep) {
                if ($keep === $p['id']) {
                    $put[] = ['legacy_id' => $drop, 'new_id' => $user->id, 'checksum' => IdMap::checksum(['merged_into' => $p['id']])];
                }
            }
            $map->put('user', $put);
        }
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @param  array<int|string, mixed>  $decisions
     */
    private function grants(ImportContext $c, IdMap $map, array $rows, array $decisions): void
    {
        $r = $c->report;
        foreach ($rows as $row) {
            if ($row['kind'] !== 'PERM') {
                continue;
            }
            $id = "user:{$row['legacy_id']}";
            [, $perm] = explode(':', $row['key'], 2);
            if (($decisions["PERM|{$row['key']}"] ?? '') !== 'yes') {
                $r->count('permissions', 'PERM_NOT_SIGNED');

                continue;
            }
            $newId = $map->newId('user', $row['legacy_id']);
            $user = $newId ? User::find($newId) : null;
            if ($user === null) {
                $r->count('permissions', 'PERM_NO_USER', 1, $id);

                continue;
            }
            if (in_array($perm, config('permissions_catalog.pinned'), true) && ! $user->hasRole('super_admin')) {
                $r->count('permissions', 'PERM_REFUSED_PINNED', 1, $id);

                continue;
            }
            if ($user->hasPermissionTo($perm)) {
                $r->count('permissions', 'PERM_ALREADY');

                continue;
            }
            try {
                (new GrantPermissionAction)->execute($c->actor, $user, $perm, 'legacy import: signed-off v1 grant');
                $r->count('permissions', 'PERM_GRANTED');
            } catch (Throwable) {
                $r->count('permissions', 'PERM_REFUSED', 1, $id);
            }
        }
    }
}
