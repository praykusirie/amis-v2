<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\LegacyReader;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\Reporter;
use App\Modules\Legacy\Support\SafeError;
use App\Modules\Legacy\Support\TargetGuard;
use App\Modules\Legacy\Support\XlsxTabs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * [13b B8] Activates imported staff accounts that were active in the SOURCE. Dry run by default.
 * It sets no password and sends no mail. An account that was inactive in the source, or that someone deactivated in v2
 * after the import, is never activated. Output is counts, reason codes and v2 user ids.
 */
class LegacyActivateStaffCommand extends Command
{
    protected $signature = 'legacy:activate-staff
        {--only= : v1 or primary}
        {--ids= : only these v2 user ids, comma list (required with --apply)}
        {--file= : the primary workbook, for --only=primary}
        {--actor= : email of the active super_admin in the target}
        {--confirm-target= : the exact target database name}
        {--apply : write (default is a dry run)}
        {--chunk=200 : accounts per transaction}';

    protected $description = 'Activate imported staff accounts that were active in the source (dry run by default; sets no password, sends no mail)';

    public function handle(): int
    {
        $db = TargetGuard::connectedDatabase();
        $apply = (bool) $this->option('apply');
        $only = (string) $this->option('only');
        $this->line("TARGET {$db}   MODE ".($apply ? 'APPLY' : 'dry-run')."   SOURCE {$only}");
        $report = new Reporter("activate-staff:{$only}");
        try {
            TargetGuard::check($this->option('confirm-target'), $db);
            if (! in_array($only, ['v1', 'primary'], true)) {
                throw new LegacyRefused('ONLY_MISSING_OR_UNKNOWN');
            }
            $email = strtolower(trim((string) $this->option('actor')));
            $actor = $email !== '' ? User::where('email', $email)->first() : null;
            if ($actor === null || ! $actor->is_active || ! $actor->hasRole('super_admin')) {
                throw new LegacyRefused('ACTOR_NOT_ALLOWED');
            }
            config(['mail.default' => 'array']);
            app()->instance('audit.actor_label', 'legacy import');
            $this->activate($report, $actor, $only, $apply);
        } catch (LegacyRefused $e) {
            $this->error("REFUSED {$e->reason}");

            return self::FAILURE;
        } catch (Throwable $e) {
            // Never print the message: a database error can hold the value that failed.
            $this->error(SafeError::describe($e));

            return self::FAILURE;
        }
        foreach ($report->render() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }

    private function activate(Reporter $r, User $actor, string $only, bool $apply): void
    {
        $active = $only === 'v1' ? $this->v1Active() : $this->primaryActive();
        $wanted = array_values(array_filter(array_map(fn ($i) => strtolower(trim($i)), explode(',', (string) $this->option('ids')))));
        if ($apply && $wanted === []) {
            throw new LegacyRefused('IDS_REQUIRED_FOR_APPLY');
        }
        $users = User::whereIn('id', array_values(array_unique(array_map(fn ($p) => $p['new_id'], $active))))->get()->keyBy('id');
        $deactivated = DB::table('audit_events')->where('action', 'staff.deactivated')->where('entity_type', User::class)->pluck('entity_id')->flip();

        $todo = [];
        foreach ($active as $legacy => $p) {
            if ($wanted !== [] && ! in_array((string) $p['new_id'], $wanted, true)) {
                continue;
            }
            $user = $users->get($p['new_id']);
            $id = "user:{$p['new_id']}";
            if ($user === null) {
                $r->count('activate', 'USER_MISSING', 1, $id);
            } elseif ($user->is_active) {
                $r->count('activate', 'ALREADY_ACTIVE', 1, $id);
            } elseif (! $p['active']) {
                $r->count('activate', 'SOURCE_INACTIVE', 1, $id);
            } elseif ($deactivated->has((string) $user->id)) {
                $r->count('activate', 'DEACTIVATED_IN_V2', 1, $id);
            } else {
                $r->count('activate', 'ACTIVATE', 1, $id);
                $todo[$user->id] = $user->id;
            }
        }
        $r->line('expected after apply: '.count($todo).' account(s) activated, passwords untouched, no mail');
        if (! $apply) {
            return;
        }
        foreach (array_chunk(array_values($todo), max(1, (int) $this->option('chunk'))) as $chunk) {
            DB::transaction(function () use ($actor, $chunk): void {
                // Only accounts still inactive: a second run, or a person, may have got there first.
                $done = DB::table('users')->whereIn('id', $chunk)->where('is_active', false)->update(['is_active' => true, 'updated_at' => now()]);
                if ($done > 0) {
                    AuditService::log($actor, 'legacy.staff_activated', User::class, 'chunk', ['is_active' => false], ['is_active' => true, 'count' => $done, 'user_ids' => $chunk]);
                }
            });
        }
    }

    /** @return array<string, array{new_id: int, active: bool}> v1 keeper legacy id => v2 user and the source flag */
    private function v1Active(): array
    {
        $map = (new IdMap('v1'))->all('user');
        $flags = (new LegacyReader)->all('users', ['id', 'is_active'])->mapWithKeys(fn ($u) => [(string) $u->id => (bool) $u->is_active])->all();
        $byUser = [];
        foreach ($map as $legacy => $m) {
            $byUser[$m['new_id']][(string) $legacy] = $m['checksum'];
        }
        $out = [];
        foreach ($byUser as $newId => $group) {
            // A merged duplicate carries the checksum of "merged into <keeper>": the keeper is the one that no other id points at.
            $keeper = null;
            foreach ($group as $legacy => $sum) {
                $merged = false;
                foreach (array_keys($group) as $other) {
                    $merged = $merged || ($other !== (string) $legacy && $sum === IdMap::checksum(['merged_into' => (int) $other]));
                }
                $keeper = $merged ? $keeper : (string) $legacy;
            }
            if ($keeper !== null) {
                $out[$keeper] = ['new_id' => (int) $newId, 'active' => $flags[$keeper] ?? false];
            }
        }

        return $out;
    }

    /** @return array<string, array{new_id: int, active: bool}> staff email => v2 user and the source flag */
    private function primaryActive(): array
    {
        $path = (string) $this->option('file');
        if ($path === '') {
            throw new LegacyRefused('FILE_MISSING');
        }
        $flags = [];
        foreach ((new XlsxTabs($path))->rows('Staff') as $row) {
            $flags[strtolower(trim($row['SchoolEmail'] ?? ''))] = in_array(strtoupper(trim($row['Active'] ?? '')), ['TRUE', '1', 'YES'], true);
        }
        $out = [];
        foreach ((new IdMap('primary'))->all('user') as $email => $m) {
            $out[strtolower((string) $email)] = ['new_id' => $m['new_id'], 'active' => $flags[strtolower((string) $email)] ?? false];
        }

        return $out;
    }
}
