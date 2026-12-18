<?php

namespace App\Modules\Legacy\Steps;

use App\Models\User;
use App\Modules\Legacy\Services\StaffWriter;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\Text;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * [PRIMARY:01_Core.js COL.STAFF, staffflagsmigration.js] The Staff tab. Flags become roles:
 * IsHomeroom or HomeroomClass -> homeroom_teacher, AssistantClass -> assistant_teacher,
 * IsCPA or a Staff_Subjects row -> subject_teacher [PLAN]. IsAdmin goes to the review file [USER Q7].
 */
class PrimaryStaffStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $sheet = $c->sheet ?? throw new LegacyRefused('FILE_MISSING');
        $map = new IdMap('primary');
        $teaching = collect($sheet->rows('Staff_Subjects'))->pluck('TeacherEmail')->map(fn ($e) => strtolower(trim($e)))->filter()->flip();
        $existingNames = DB::table('users')->pluck('name', 'email')->mapWithKeys(fn ($n, $e) => [strtolower($e) => Text::personKey($n)])->all();

        $people = [];
        $rows = [];
        foreach ($sheet->rows('Staff') as $row) {
            $email = strtolower(trim($row['SchoolEmail'] ?? ''));
            $id = 'staff-row:'.$row['_row'];
            $name = Text::clean($row['FullName'] ?? '');
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') {
                $r->count('staff', 'STAFF_NO_EMAIL_OR_NAME', 1, $id);

                continue;
            }
            $roles = [];
            if ($this->yes($row['IsHomeroom'] ?? '') || trim($row['HomeroomClass'] ?? '') !== '') {
                $roles[] = 'homeroom_teacher';
            }
            if (trim($row['AssistantClass'] ?? '') !== '') {
                $roles[] = 'assistant_teacher';
            }
            if ($this->yes($row['IsCPA'] ?? '') || $teaching->has($email)) {
                $roles[] = 'subject_teacher';
            }
            if (isset($people[$email])) {
                $r->count('staff', 'STAFF_DUPLICATE_EMAIL', 1, $id);

                continue;
            }
            $people[$email] = ['id' => $id, 'name' => $name, 'email' => $email, 'roles' => $roles, 'admin' => $this->yes($row['IsAdmin'] ?? ''), 'active' => $this->yes($row['Active'] ?? '')];
            if ($people[$email]['admin']) {
                $rows[] = ['kind' => 'PRIMARY_ISADMIN', 'key' => $id, 'legacy_id' => $id, 'name' => $name, 'email' => $email, 'proposal' => 'choose admin|head_of_primary|skip', 'flags' => '', 'decision' => ''];
            }
            $other = array_search(Text::personKey($name), $existingNames, true);
            if ($other !== false && $other !== $email) {
                $rows[] = ['kind' => 'PERSON_MATCH', 'key' => $id, 'legacy_id' => $id, 'name' => $name, 'email' => $email.' | '.$other, 'proposal' => 'info: same name, different email', 'flags' => '', 'decision' => ''];
            }
        }

        $parts = array_map(fn ($x) => $x['kind'].'|'.$x['key'].'|'.$x['proposal'], $rows);
        sort($parts);
        $hash = sha1(implode("\n", $parts));
        foreach ($rows as $x) {
            $r->count('review', $x['kind']);
        }
        $decisions = [];
        $needs = collect($rows)->contains(fn ($x) => $x['kind'] === 'PRIMARY_ISADMIN');
        if (! $c->apply) {
            if ($c->reviewDir !== null) {
                ReviewFile::write(ReviewFile::dir($c->reviewDir), 'primary-staff-review.csv', $hash, $rows, ['kind', 'key', 'legacy_id', 'name', 'email', 'proposal', 'flags', 'decision']);
                $r->line('review file written: primary-staff-review.csv');
            }
        } elseif ($needs) {
            if ($c->signOff === null) {
                throw new LegacyRefused('SIGNOFF_REQUIRED');
            }
            $file = ReviewFile::read($c->signOff);
            if (! hash_equals($hash, $file['hash'])) {
                throw new LegacyRefused('SIGNOFF_STALE');
            }
            foreach ($file['rows'] as $x) {
                $decisions[$x['kind'].'|'.$x['key']] = strtolower(trim($x['decision']));
            }
        }

        $this->write($c, $map, $people, $decisions);
    }

    /**
     * @param  array<int|string, mixed>  $people
     * @param  array<int|string, mixed>  $decisions
     */
    private function write(ImportContext $c, IdMap $map, array $people, array $decisions): void
    {
        $r = $c->report;
        $writer = new StaffWriter;
        $known = $map->all('user');
        foreach ($people as $email => $p) {
            $roles = $p['roles'];
            $sections = [];
            if ($p['admin']) {
                $pick = $decisions["PRIMARY_ISADMIN|{$p['id']}"] ?? '';
                if (in_array($pick, ['admin', 'head_of_primary'], true)) {
                    array_unshift($roles, $pick);
                    $sections = $pick === 'head_of_primary' ? ['early_years', 'primary'] : [];
                } else {
                    $r->count('staff', 'ISADMIN_NOT_SIGNED', 1, $p['id']);
                }
            }
            $sum = IdMap::checksum([$p['name'], $roles, $p['active']]);
            if (isset($known[$email])) {
                $r->count('staff', $known[$email]['checksum'] === $sum ? 'STAFF_UNCHANGED' : 'CHANGED_AT_SOURCE', 1, $p['id']);

                continue;
            }
            $existing = User::where('email', $email)->first();
            if ($roles === []) {
                $r->count('staff', 'NO_ROLE', 1, $p['id']);
            }
            $r->count('staff', $existing ? 'STAFF_EXISTS_ADD_ROLES' : 'STAFF_CREATE', 1, $p['id']);
            if (! $existing && $p['active'] && ! $c->activate) {
                $r->count('staff', 'CREATED_INACTIVE_UNTIL_ACTIVATED', 1, $p['id']);
            }
            if (! $c->apply) {
                continue;
            }
            try {
                if ($existing) {
                    $writer->addRoles($c->actor, $existing, $roles);
                    $user = $existing;
                } else {
                    $user = $writer->create($c->actor, $p['name'], $email, $p['active'] && $c->activate, $roles, $sections);
                }
            } catch (Throwable) {
                $r->count('staff', 'STAFF_ERROR', 1, $p['id']);

                continue;
            }
            $map->put('user', [['legacy_id' => $email, 'new_id' => $user->id, 'checksum' => $sum]]);
        }
    }

    private function yes(string $v): bool
    {
        return in_array(strtoupper(trim($v)), ['TRUE', '1', 'YES'], true);
    }
}
